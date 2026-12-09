<?php

declare(strict_types=1);

namespace App\Services\Image;

use App\Exceptions\BusinessException;
use GdImage;
use Illuminate\Http\UploadedFile;

class ImageCompressionService
{
    public const MAX_BYTES = 500_000;

    public const TARGET_BYTES = 430_000;

    public const INITIAL_MAX_DIMENSION = 1600;

    /** @var list<int> */
    private const DIMENSION_STEPS = [1600, 1280, 1024, 800, 640, 480];

    private const MAX_QUALITY = 85;

    private const MIN_QUALITY = 60;

    /**
     * Compress and resize an uploaded image so it stays within MAX_BYTES
     * while preserving visual quality as much as possible.
     *
     * @return array{contents: string, extension: string, mime: string, size: int, width: int, height: int}
     */
    public function compress(UploadedFile $file): array
    {
        $realPath = $file->getRealPath();
        if ($realPath === false || ! is_file($realPath)) {
            throw new BusinessException('File gambar tidak dapat dibaca.');
        }

        $info = @getimagesize($realPath);
        if ($info === false) {
            throw new BusinessException('File bukan gambar yang valid.');
        }

        [$origWidth, $origHeight] = $info;
        $origMime = (string) ($info['mime'] ?? '');
        $rawBytes = @file_get_contents($realPath);

        if ($rawBytes === false) {
            throw new BusinessException('Gagal membaca isi file gambar.');
        }

        $rawSize = strlen($rawBytes);

        // Fast-path: already an optimized WebP/JPEG within size and dimension limits
        if (
            $rawSize <= self::MAX_BYTES
            && max($origWidth, $origHeight) <= self::INITIAL_MAX_DIMENSION
            && in_array($origMime, ['image/webp', 'image/jpeg'], true)
        ) {
            return [
                'contents' => $rawBytes,
                'extension' => $origMime === 'image/webp' ? 'webp' : 'jpg',
                'mime' => $origMime,
                'size' => $rawSize,
                'width' => $origWidth,
                'height' => $origHeight,
            ];
        }

        if (! extension_loaded('gd')) {
            if ($rawSize <= self::MAX_BYTES) {
                $fallbackExt = $this->extensionForMime($origMime);
                if ($fallbackExt !== null) {
                    return [
                        'contents' => $rawBytes,
                        'extension' => $fallbackExt,
                        'mime' => $origMime,
                        'size' => $rawSize,
                        'width' => $origWidth,
                        'height' => $origHeight,
                    ];
                }
            }

            throw new BusinessException('Ekstensi GD tidak tersedia di server untuk mengompres gambar.');
        }

        $source = @imagecreatefromstring($rawBytes);
        if (! $source instanceof GdImage) {
            throw new BusinessException('Format gambar tidak didukung untuk diproses.');
        }

        try {
            if ($origMime === 'image/jpeg') {
                $source = $this->applyJpegExifOrientation($source, $realPath);
            }

            if (! imageistruecolor($source)) {
                imagepalettetotruecolor($source);
            }

            $srcWidth = imagesx($source);
            $srcHeight = imagesy($source);
            $useWebp = function_exists('imagewebp');
            $targetMime = $useWebp ? 'image/webp' : 'image/jpeg';
            $targetExt = $useWebp ? 'webp' : 'jpg';

            $encoded = $this->encodeWithinBudget($source, $srcWidth, $srcHeight, $useWebp);

            // Fast-path no-bloat check for already-valid WebP/JPEG
            if (
                $rawSize <= self::MAX_BYTES
                && max($origWidth, $origHeight) <= self::INITIAL_MAX_DIMENSION
                && in_array($origMime, ['image/webp', 'image/jpeg'], true)
                && $encoded['size'] >= $rawSize
            ) {
                return [
                    'contents' => $rawBytes,
                    'extension' => $origMime === 'image/webp' ? 'webp' : 'jpg',
                    'mime' => $origMime,
                    'size' => $rawSize,
                    'width' => $origWidth,
                    'height' => $origHeight,
                ];
            }

            return [
                'contents' => $encoded['contents'],
                'extension' => $targetExt,
                'mime' => $targetMime,
                'size' => $encoded['size'],
                'width' => $encoded['width'],
                'height' => $encoded['height'],
            ];
        } finally {
            imagedestroy($source);
        }
    }

    /**
     * @return array{contents: string, size: int, width: int, height: int}
     */
    private function encodeWithinBudget(GdImage $source, int $srcWidth, int $srcHeight, bool $useWebp): array
    {
        $maxOriginalDim = max($srcWidth, $srcHeight);

        foreach (self::DIMENSION_STEPS as $stepMaxDim) {
            // Skip steps larger than the image's natural size unless it's the very first cap
            if ($stepMaxDim > $maxOriginalDim && $stepMaxDim !== self::INITIAL_MAX_DIMENSION) {
                continue;
            }

            [$targetW, $targetH] = $this->fitDimensions($srcWidth, $srcHeight, $stepMaxDim);
            $resized = $this->resample($source, $srcWidth, $srcHeight, $targetW, $targetH, $useWebp);

            try {
                // Try high quality first
                $highBytes = $this->encodeGd($resized, self::MAX_QUALITY, $useWebp);
                $highSize = strlen($highBytes);
                if ($highSize <= self::TARGET_BYTES) {
                    return [
                        'contents' => $highBytes,
                        'size' => $highSize,
                        'width' => $targetW,
                        'height' => $targetH,
                    ];
                }

                // Check minimum acceptable quality before binary-searching
                $lowBytes = $this->encodeGd($resized, self::MIN_QUALITY, $useWebp);
                $lowSize = strlen($lowBytes);

                if ($lowSize > self::MAX_BYTES) {
                    // Stepping down dimensions preserves crispness better than sub-60 blocky artifacts
                    continue;
                }

                // Binary search between MIN_QUALITY and MAX_QUALITY
                $bestBytes = $highSize <= self::MAX_BYTES ? $highBytes : $lowBytes;
                $bestSize = $highSize <= self::MAX_BYTES ? $highSize : $lowSize;

                $low = self::MIN_QUALITY;
                $high = self::MAX_QUALITY - 1;

                while ($low <= $high) {
                    $mid = intdiv($low + $high, 2);
                    $candidate = $this->encodeGd($resized, $mid, $useWebp);
                    $candidateSize = strlen($candidate);

                    if ($candidateSize <= self::TARGET_BYTES) {
                        $bestBytes = $candidate;
                        $bestSize = $candidateSize;
                        $low = $mid + 1;
                    } else {
                        if ($candidateSize <= self::MAX_BYTES && $bestSize > self::MAX_BYTES) {
                            $bestBytes = $candidate;
                            $bestSize = $candidateSize;
                        }
                        $high = $mid - 1;
                    }
                }

                return [
                    'contents' => $bestBytes,
                    'size' => $bestSize,
                    'width' => $targetW,
                    'height' => $targetH,
                ];
            } finally {
                imagedestroy($resized);
            }
        }

        // Last-resort fallback for extreme noisy images: smaller dimensions and lower quality
        foreach ([480, 320] as $fallbackDim) {
            [$targetW, $targetH] = $this->fitDimensions($srcWidth, $srcHeight, $fallbackDim);
            $resized = $this->resample($source, $srcWidth, $srcHeight, $targetW, $targetH, $useWebp);

            try {
                for ($q = 55; $q >= 30; $q -= 5) {
                    $bytes = $this->encodeGd($resized, $q, $useWebp);
                    $size = strlen($bytes);
                    if ($size <= self::MAX_BYTES) {
                        return [
                            'contents' => $bytes,
                            'size' => $size,
                            'width' => $targetW,
                            'height' => $targetH,
                        ];
                    }
                }
            } finally {
                imagedestroy($resized);
            }
        }

        throw new BusinessException('Ukuran gambar terlalu kompleks untuk dikompres di bawah 500 KB.');
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function fitDimensions(int $width, int $height, int $maxDimension): array
    {
        $longest = max($width, $height);
        if ($longest <= $maxDimension) {
            return [$width, $height];
        }

        $scale = $maxDimension / $longest;

        return [
            max(1, (int) round($width * $scale)),
            max(1, (int) round($height * $scale)),
        ];
    }

    private function resample(
        GdImage $source,
        int $srcWidth,
        int $srcHeight,
        int $targetWidth,
        int $targetHeight,
        bool $preserveAlpha,
    ): GdImage {
        $canvas = imagecreatetruecolor($targetWidth, $targetHeight);
        if (! $canvas instanceof GdImage) {
            throw new BusinessException('Gagal membuat kanvas gambar.');
        }

        if ($preserveAlpha) {
            imagealphablending($canvas, false);
            imagesavealpha($canvas, true);
            $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
            imagefilledrectangle($canvas, 0, 0, $targetWidth, $targetHeight, $transparent);
        } else {
            $white = imagecolorallocate($canvas, 255, 255, 255);
            imagefilledrectangle($canvas, 0, 0, $targetWidth, $targetHeight, $white);
        }

        imagecopyresampled(
            $canvas,
            $source,
            0,
            0,
            0,
            0,
            $targetWidth,
            $targetHeight,
            $srcWidth,
            $srcHeight,
        );

        return $canvas;
    }

    private function encodeGd(GdImage $image, int $quality, bool $useWebp): string
    {
        ob_start();
        try {
            $ok = $useWebp ? imagewebp($image, null, $quality) : imagejpeg($image, null, $quality);
            $data = ob_get_clean();
        } catch (\Throwable $e) {
            if (ob_get_level() > 0) {
                ob_end_clean();
            }
            throw $e;
        }

        if (! $ok || $data === false) {
            throw new BusinessException('Gagal mengompres gambar.');
        }

        return $data;
    }

    private function applyJpegExifOrientation(GdImage $image, string $path): GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }

        $exif = @exif_read_data($path);
        $orientation = is_array($exif) ? ($exif['Orientation'] ?? null) : null;

        $angle = match ($orientation) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => null,
        };

        if ($angle === null) {
            return $image;
        }

        $rotated = @imagerotate($image, $angle, 0);
        if ($rotated instanceof GdImage) {
            imagedestroy($image);

            return $rotated;
        }

        return $image;
    }

    private function extensionForMime(string $mime): ?string
    {
        return match ($mime) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/gif' => 'gif',
            default => null,
        };
    }
}

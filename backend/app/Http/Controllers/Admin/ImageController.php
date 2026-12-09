<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Services\Image\ImageCompressionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ImageController
{
    public function __construct(
        private readonly ImageCompressionService $compressor,
    ) {}

    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'image' => ['required', 'file', 'image', 'mimes:jpeg,jpg,png,webp,gif', 'max:20480'],
        ]);

        $compressed = $this->compressor->compress($request->file('image'));

        $filename = Str::uuid().'.'.$compressed['extension'];
        $path = 'products/'.$filename;

        Storage::disk('public')->put($path, $compressed['contents']);

        $appUrl = rtrim((string) config('app.url'), '/');
        $appHost = parse_url($appUrl, PHP_URL_HOST) ?: '';
        $baseUrl = ($appUrl !== '' && ! in_array($appHost, ['localhost', '127.0.0.1'], true))
            ? $appUrl
            : $request->getSchemeAndHttpHost();

        return response()->json([
            'url' => $baseUrl.'/storage/products/'.$filename,
            'path' => $path,
            'size' => $compressed['size'],
            'mime' => $compressed['mime'],
            'width' => $compressed['width'],
            'height' => $compressed['height'],
        ], 201);
    }

    public function show(string $filename): BinaryFileResponse
    {
        if ($filename === '' || basename($filename) !== $filename) {
            abort(404);
        }

        $relativePath = 'products/'.$filename;
        $disk = Storage::disk('public');

        if (! $disk->exists($relativePath)) {
            abort(404);
        }

        return response()->file($disk->path($relativePath));
    }
}

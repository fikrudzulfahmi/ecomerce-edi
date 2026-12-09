<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ProductImageController
{
    public function __invoke(string $filename): BinaryFileResponse
    {
        if ($filename === '' || basename($filename) !== $filename) {
            abort(404);
        }

        $relativePath = 'products/'.$filename;
        $disk = Storage::disk('public');

        if (! $disk->exists($relativePath)) {
            abort(404);
        }

        return response()->file($disk->path($relativePath), [
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }
}

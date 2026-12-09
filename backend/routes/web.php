<?php

declare(strict_types=1);

use App\Http\Controllers\HealthController;
use App\Http\Controllers\ProductImageController;
use Illuminate\Support\Facades\Route;

Route::get('/', HealthController::class);
Route::get('/storage/products/{filename}', ProductImageController::class)
    ->where('filename', '[A-Za-z0-9._-]+');

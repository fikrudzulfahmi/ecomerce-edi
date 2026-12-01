<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Komerce Payment (Komerce Payments / RajaOngkir Payment API)
    |--------------------------------------------------------------------------
    | Sandbox : https://api-sandbox.collaborator.komerce.id/user
    | Produksi: https://api.collaborator.komerce.id/user
    |
    | API key diambil dari Dashboard Collaborator → Developer. Key yang sama
    | juga dipakai untuk Komerce Shipping (RajaOngkir).
    */
    'base_url' => env('KOMERCE_BASE_URL', 'https://api-sandbox.collaborator.komerce.id/user'),
    'api_key' => env('KOMERCE_API_KEY'),

    // Kosongkan untuk memakai {APP_URL}/api/v1/webhooks/komerce.
    'callback_url' => env('KOMERCE_CALLBACK_URL'),

    // Secret HMAC-SHA256 yang kita tentukan sendiri. Dikirim ke Komerce saat
    // create payment (callback_api_key) dan dipakai untuk memverifikasi header
    // X-Callback-Api-Key pada callback yang masuk.
    'callback_api_key' => env('KOMERCE_CALLBACK_API_KEY'),

    // Masa berlaku transaksi (detik). Komerce mensyaratkan minimal 3600.
    'expiry_seconds' => (int) env('KOMERCE_EXPIRY_SECONDS', 7200),

    // Channel default bila pembeli tidak memilih (QRIS atau kode bank).
    'default_channel' => env('KOMERCE_DEFAULT_CHANNEL', 'QRIS'),

    // Minimal nominal per channel (mengikuti dokumentasi Komerce).
    'min_amount_va' => 10000,
    'min_amount_qris' => 1000,
];

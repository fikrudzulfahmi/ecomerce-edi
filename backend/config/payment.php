<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Payment Driver (fallback order lama)
    |--------------------------------------------------------------------------
    | Dipakai hanya untuk order yang belum punya nilai `payment_gateway`.
    | mock   = simulasi lokal/tes (tanpa panggilan gateway)
    | komerce = gateway utama (VA bank + QRIS)
    | ipaymu = gateway lama, nonaktif secara default
    */
    'driver' => env('PAYMENT_DRIVER', 'komerce'),

    /*
    |--------------------------------------------------------------------------
    | Gateway yang ditawarkan di checkout
    |--------------------------------------------------------------------------
    | Nonaktifkan sebuah gateway untuk menyembunyikannya dari pilihan pembeli.
    | Kode gateway tetap dipertahankan agar order lama masih bisa direkonsiliasi.
    */
    'gateways' => [
        'komerce' => (bool) env('PAYMENT_ENABLE_KOMERCE', true),
        'ipaymu' => (bool) env('PAYMENT_ENABLE_IPAYMU', false),
    ],

    // Urutan prioritas saat pembeli tidak memilih gateway.
    'priority' => ['komerce', 'ipaymu'],
];

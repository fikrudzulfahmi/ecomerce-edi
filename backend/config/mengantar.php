<?php

declare(strict_types=1);

$sandbox = env('MENGANTAR_MODE', 'production') === 'sandbox';

return [
    // production | sandbox. Sandbox memakai akun, key, dan webhook terpisah
    // sehingga uji coba tidak menyentuh saldo maupun resi nyata.
    'mode' => $sandbox ? 'sandbox' : 'production',
    'sandbox' => $sandbox,

    'base_url' => $sandbox
        ? env('MENGANTAR_SANDBOX_BASE_URL', 'https://sandbox.mengantar.com')
        : env('MENGANTAR_BASE_URL', 'https://api-public.mengantar.com'),

    'api_key' => $sandbox
        ? env('MENGANTAR_SANDBOX_API_KEY')
        : env('MENGANTAR_API_KEY'),

    'webhook_secret' => $sandbox
        ? env('MENGANTAR_SANDBOX_WEBHOOK_SECRET')
        : env('MENGANTAR_WEBHOOK_SECRET'),

    // Secret jalur sandbox selalu tersedia agar endpoint
    // /webhooks/mengantar-sandbox bisa diuji walau mode produksi.
    'sandbox_webhook_secret' => env('MENGANTAR_SANDBOX_WEBHOOK_SECRET'),

    // Path webhook dipakai di dashboard Mengantar; sengaja berbeda per mode
    // supaya kiriman sandbox tidak pernah dianggap update resi nyata.
    'webhook_path' => $sandbox
        ? 'api/v1/webhooks/mengantar-sandbox'
        : 'api/v1/webhooks/mengantar',

    // Override opsional. Jika kosong, provider mengambil dari /address & /time.
    'origin_id' => env('MENGANTAR_ORIGIN_ID'),
    'pickup_address_id' => env('MENGANTAR_PICKUP_ADDRESS_ID'),
    'pickup_time_id' => env('MENGANTAR_PICKUP_TIME_ID'),

    'couriers' => array_values(array_filter(array_map(
        'trim',
        explode(',', env('MENGANTAR_COURIERS', 'JNE,SiCepat,Sap,JT,anteraja,lion,pos,spx,iDexpress')),
    ))),
];

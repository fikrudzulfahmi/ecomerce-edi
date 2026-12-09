<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Payment\IpaymuClient;
use App\Services\Payment\KomerceClient;
use App\Services\Shipping\CourierCatalog;
use Illuminate\Http\JsonResponse;

/**
 * Diagnostik publik status payment gateway.
 *
 * Hanya menampilkan boolean & host — tidak pernah memuat VA, API key,
 * atau nilai rahasia lain, sehingga aman dipanggil tanpa autentikasi.
 */
class PaymentStatusController
{
    public function __construct(
        private readonly IpaymuClient $ipaymu,
        private readonly KomerceClient $komerce,
    ) {}

    public function __invoke(): JsonResponse
    {
        $baseUrl = (string) config('ipaymu.base_url');
        $host = parse_url($baseUrl, PHP_URL_HOST) ?: '';

        return response()->json([
            'data' => [
                'driver' => (string) config('payment.driver'),
                'notify_url' => config('ipaymu.notify_url') ?: url('/api/v1/webhooks/ipaymu'),
                'frontend_url' => (string) (config('app.frontend_url') ?: config('app.url')),
                'ipaymu' => [
                    'enabled' => (bool) (config('payment.gateways')['ipaymu'] ?? false),
                    'configured' => $this->ipaymu->isConfigured(),
                    'mode' => str_contains($host, 'sandbox') ? 'sandbox' : 'production',
                ],
                'komerce' => [
                    'enabled' => (bool) (config('payment.gateways')['komerce'] ?? false),
                    'configured' => $this->komerce->isConfigured(),
                ],
                'shipping' => [
                    'provider' => 'mengantar',
                    'mode' => (string) config('mengantar.mode', 'production'),
                    'configured' => filled(config('mengantar.api_key')),
                    'base_url' => (string) config('mengantar.base_url'),
                    'webhook_url' => url('/'.ltrim((string) config('mengantar.webhook_path'), '/')),
                    'webhook_configured' => filled(config('mengantar.webhook_secret')),
                    'courier_count' => count(CourierCatalog::enabledCodes()),
                ],
            ],
        ]);
    }
}

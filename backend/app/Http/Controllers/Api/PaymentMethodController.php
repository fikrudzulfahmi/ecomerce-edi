<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Services\Payment\KomerceClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Daftar metode pembayaran Komerce untuk halaman checkout.
 * Publik — tidak memuat kredensial apa pun.
 */
class PaymentMethodController
{
    public function __construct(private readonly KomerceClient $komerce) {}

    public function __invoke(): JsonResponse
    {
        $methods = [];
        $available = $this->komerce->isConfigured();

        if ($available) {
            try {
                $methods = array_values(array_map(
                    static fn (array $row): array => [
                        'payment_type' => (string) ($row['payment_type'] ?? ''),
                        'display_name' => (string) ($row['display_name'] ?? ''),
                        'code' => (string) ($row['bank_code'] ?? '') !== ''
                            ? (string) $row['bank_code']
                            : 'QRIS',
                        'logo_url' => (string) ($row['logo_url'] ?? ''),
                        'min_amount' => (int) ($row['min_amount'] ?? 0),
                        'max_amount' => (int) ($row['max_amount'] ?? 0),
                    ],
                    $this->komerce->methods(),
                ));
            } catch (Throwable $e) {
                Log::warning('Gagal mengambil metode pembayaran Komerce', ['error' => $e->getMessage()]);
                $available = false;
            }
        }

        // QRIS didahulukan karena paling sering dipakai.
        usort($methods, static fn (array $a, array $b): int => [$a['payment_type'] !== 'qris', $a['display_name']]
            <=> [$b['payment_type'] !== 'qris', $b['display_name']]);

        return response()->json([
            'data' => $methods,
            'gateways' => [
                'komerce' => [
                    'enabled' => $available,
                    'label' => 'Komerce (VA Bank & QRIS)',
                ],
                'ipaymu' => [
                    'enabled' => (bool) (config('payment.gateways')['ipaymu'] ?? false),
                    'label' => 'iPayMu (VA / QRIS / e-Wallet)',
                ],
            ],
        ]);
    }
}

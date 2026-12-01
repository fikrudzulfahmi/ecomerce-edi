<?php

declare(strict_types=1);

namespace App\Services\Payment;

use App\Models\Order;
use RuntimeException;

/**
 * Memilih gateway pembayaran per order.
 *
 * Order baru menyimpan pilihan pembeli di `orders.payment_gateway`
 * (ipaymu | komerce). Order lama tanpa nilai memakai PAYMENT_DRIVER.
 */
class GatewayPaymentProvider implements PaymentProviderInterface
{
    public function __construct(
        private readonly IpaymuPaymentProvider $ipaymu,
        private readonly KomercePaymentProvider $komerce,
        private readonly MockPaymentProvider $mock,
    ) {}

    public function createTransaction(Order $order): PaymentResult
    {
        return $this->resolve($order->payment_gateway)->createTransaction($order);
    }

    private function resolve(?string $gateway): PaymentProviderInterface
    {
        $name = strtolower((string) ($gateway ?: config('payment.driver')));

        // Bila driver mock, langsung pakai mock (untuk test lokal)
        if ($name === 'mock') {
            return $this->mock;
        }

        $gateways = (array) config('payment.gateways', []);

        // Bila gateway tidak aktif, fallback ke aktif pertama
        if (! isset($gateways[$name]) || ! $gateways[$name]) {
            foreach ($gateways as $n => $active) {
                if ($active && $n !== 'mock') {
                    $name = $n;
                    break;
                }
            }
        }

        return match ($name) {
            'komerce' => $this->komerce,
            'ipaymu' => $this->ipaymu,
            'mock' => $this->mock,
            default => throw new RuntimeException('Gateway pembayaran tidak dikenal: '.$name),
        };
    }
}

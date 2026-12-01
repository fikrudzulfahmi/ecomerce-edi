<?php

declare(strict_types=1);

namespace App\Services\Payment;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Services\Order\OrderService;

/**
 * Rekonsiliasi status pembayaran Komerce (tombol "Cek Status Pembayaran").
 */
class KomercePaymentService
{
    public function __construct(
        private readonly KomerceClient $client,
        private readonly OrderService $orders,
    ) {}

    public function sync(Order $order): void
    {
        if ($order->status !== OrderStatus::PendingPayment) {
            return;
        }

        $payment = $order->payment;

        if (! $payment || $payment->provider !== 'komerce') {
            return;
        }

        $paymentId = (string) ($payment->raw_payload['payment_id'] ?? $payment->external_ref ?? '');

        if ($paymentId === '') {
            return;
        }

        $data = $this->client->paymentStatus($paymentId);
        $status = strtoupper((string) ($data['status'] ?? ''));

        if ($status === 'PAID') {
            $this->orders->markPaid($order, [
                'trx_id' => (string) ($data['payment_id'] ?? $paymentId),
                'paid_at_external' => (string) ($data['paid_at'] ?? ''),
                'checked' => $data,
            ]);

            return;
        }

        if (in_array($status, ['EXPIRED', 'CANCELLED', 'CANCELED', 'FAILED'], true)) {
            $payment->update(['status' => strtolower($status) === 'cancelled' ? 'cancelled' : strtolower($status)]);
        }
    }
}

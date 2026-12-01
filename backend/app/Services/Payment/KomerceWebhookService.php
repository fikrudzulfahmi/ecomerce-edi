<?php

declare(strict_types=1);

namespace App\Services\Payment;

use App\Enums\OrderStatus;
use App\Exceptions\WebhookRejectedException;
use App\Models\Order;
use App\Models\Payment;
use App\Models\WebhookLog;
use App\Services\Order\OrderService;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Callback Komerce: signature HMAC-SHA256 dari RAW BODY dengan callback_api_key,
 * dikirim di header `X-Callback-Api-Key`.
 */
class KomerceWebhookService
{
    private const PAID_STATUSES = ['paid', 'settlement', 'success', 'succeeded', 'capture'];

    public function __construct(
        private readonly OrderService $orders,
        private readonly KomerceClient $client,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function handle(string $rawBody, array $payload, string $signature): void
    {
        $valid = $this->signatureValid($rawBody, $signature);

        $log = WebhookLog::create([
            'provider' => 'komerce',
            'payload' => $payload,
            'signature_valid' => $valid,
        ]);

        if (! $valid) {
            throw new WebhookRejectedException('Signature Komerce tidak valid.');
        }

        $order = $this->findOrder($payload);

        if (! $order) {
            Log::warning('Callback Komerce: order tidak ditemukan', [
                'order_id' => $payload['order_id'] ?? null,
                'payment_id' => $payload['payment_id'] ?? null,
            ]);
            $log->update(['processed_at' => now()]);

            return;
        }

        $status = strtolower((string) (
            $payload['status'] ?? $payload['payment_status'] ?? $payload['transaction_status'] ?? ''
        ));

        if (! in_array($status, self::PAID_STATUSES, true)) {
            $this->handleNonPaidStatus($order, $status);
            $log->update(['processed_at' => now()]);

            return;
        }

        if ($order->status !== OrderStatus::PendingPayment) {
            $log->update(['processed_at' => now()]);

            return;
        }

        $amount = (int) ($payload['amount'] ?? $payload['paid_amount'] ?? $payload['total'] ?? 0);

        if ($amount > 0 && $amount < (int) $order->total) {
            Log::warning('Callback Komerce: nominal kurang dari total order', [
                'order' => $order->code,
                'expected' => $order->total,
                'received' => $amount,
            ]);
            $log->update(['processed_at' => now()]);

            return;
        }

        $paymentId = (string) ($payload['payment_id'] ?? $order->payment?->external_ref ?? '');

        if (! $this->confirmedByApi($paymentId)) {
            $log->update(['processed_at' => now()]);

            return;
        }

        $this->orders->markPaid($order, [
            'trx_id' => $paymentId,
            'paid_at_external' => (string) ($payload['paid_at'] ?? ''),
            'callback' => $payload,
        ]);

        $log->update(['processed_at' => now()]);
    }

    private function signatureValid(string $rawBody, string $signature): bool
    {
        $secret = (string) config('komerce.callback_api_key');

        if ($secret === '') {
            // Selaras dengan KomercePaymentProvider: fallback turunan APP_KEY.
            $secret = hash('sha256', (string) config('app.key'));
        }

        if ($secret === '' || $signature === '' || $rawBody === '') {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $rawBody, $secret), $signature);
    }

    /**
     * Verifikasi otoritatif ke API. Bila API tidak bisa dihubungi, callback yang
     * sudah lolos signature + cek nominal tetap diproses.
     */
    private function confirmedByApi(string $paymentId): bool
    {
        if ($paymentId === '') {
            return true;
        }

        try {
            $data = $this->client->paymentStatus($paymentId);
        } catch (Throwable $e) {
            Log::warning('Cek status Komerce gagal, memakai callback bertanda tangan', [
                'payment_id' => $paymentId,
                'error' => $e->getMessage(),
            ]);

            return true;
        }

        return strtoupper((string) ($data['status'] ?? '')) === 'PAID';
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function findOrder(array $payload): ?Order
    {
        $orderId = (string) ($payload['order_id'] ?? $payload['external_id'] ?? '');

        if ($orderId !== '') {
            $order = Order::where('code', $orderId)->with('payment')->first();

            if ($order) {
                return $order;
            }
        }

        $paymentId = (string) ($payload['payment_id'] ?? '');

        if ($paymentId === '') {
            return null;
        }

        $payment = Payment::where('provider', 'komerce')
            ->where('external_ref', $paymentId)
            ->first();

        return $payment?->order?->load('payment');
    }

    private function handleNonPaidStatus(Order $order, string $status): void
    {
        if (! $order->payment || ! in_array($status, ['expired', 'cancelled', 'canceled', 'failed'], true)) {
            return;
        }

        $order->payment->update([
            'status' => $status === 'cancelled' ? 'cancelled' : $status,
        ]);
    }
}

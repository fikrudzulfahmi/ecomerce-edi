<?php

declare(strict_types=1);

namespace App\Services\Payment;

use App\Exceptions\BusinessException;
use App\Models\Order;
use App\Models\Payment;

/**
 * Provider Komerce Payment: Virtual Account (bank transfer) dan QRIS.
 *
 * Channel dipilih pembeli saat checkout dan disimpan di
 * `orders.payment_channel` (kode bank seperti BCA/BNI/MANDIRI atau "QRIS").
 */
class KomercePaymentProvider implements PaymentProviderInterface
{
    public function __construct(private readonly KomerceClient $client) {}

    public function createTransaction(Order $order): PaymentResult
    {
        $order->loadMissing(['items', 'user']);

        $channel = strtoupper((string) ($order->payment_channel ?: config('komerce.default_channel', 'QRIS')));
        $isQris = $channel === 'QRIS';
        $amount = (int) $order->total;

        $minimum = $isQris
            ? (int) config('komerce.min_amount_qris', 1000)
            : (int) config('komerce.min_amount_va', 10000);

        if ($amount < $minimum) {
            throw new BusinessException(
                'Nominal pembayaran minimal Rp '.number_format($minimum, 0, ',', '.')
                .' untuk metode '.($isQris ? 'QRIS' : 'Virtual Account').'.',
            );
        }

        $payload = [
            'order_id' => $order->code,
            'payment_type' => $isQris ? 'qris' : 'bank_transfer',
            'amount' => $amount,
            'customer' => [
                'name' => $this->customerName($order),
                'email' => (string) ($order->user?->email ?? ''),
                'phone' => $this->customerPhone($order),
            ],
            'items' => $this->buildItems($order),
            'expiry_duration' => max(3600, (int) config('komerce.expiry_seconds', 7200)),
        ];

        if (! $isQris) {
            $payload['channel_code'] = $channel;
        }

        $callbackUrl = $this->callbackUrl();
        $callbackKey = $this->callbackKey();

        if ($callbackUrl !== '' && $callbackKey !== '') {
            $payload['callback_url'] = $callbackUrl;
            $payload['callback_api_key'] = $callbackKey;
        }

        $data = $this->client->createPayment($payload);

        $paymentId = (string) ($data['payment_id'] ?? '');
        $paymentUrl = (string) ($data['payment_url'] ?? '');

        $payment = Payment::updateOrCreate(
            ['order_id' => $order->id],
            [
                'provider' => 'komerce',
                'status' => 'pending',
                'external_ref' => $paymentId,
                'paid_at' => null,
                'raw_payload' => [
                    'url' => $paymentUrl,
                    'payment_id' => $paymentId,
                    'va_number' => (string) ($data['va_number'] ?? ''),
                    'qr_string' => (string) ($data['qr_string'] ?? ''),
                    'channel' => $isQris ? 'QRIS' : (string) ($data['bank_name'] ?? $channel),
                    'via' => $isQris ? 'QRIS' : 'Virtual Account',
                    'request' => [
                        'order_id' => $order->code,
                        'payment_type' => $payload['payment_type'],
                        'channel_code' => $payload['channel_code'] ?? null,
                        'amount' => $amount,
                    ],
                    'response' => $data,
                ],
            ],
        );

        return new PaymentResult(
            payment: $payment,
            redirectUrl: $paymentUrl !== '' ? $paymentUrl : null,
        );
    }

    private function customerName(Order $order): string
    {
        $recipient = (string) ($order->address_snapshot['recipient'] ?? '');

        return $recipient !== '' ? $recipient : (string) ($order->user?->name ?? 'Pembeli');
    }

    private function customerPhone(Order $order): string
    {
        $phone = (string) ($order->address_snapshot['phone'] ?? $order->user?->phone ?? '');

        return $phone !== '' ? $phone : '080000000000';
    }

    /**
     * Komerce mewajibkan total item == amount. Diskon disebar proporsional ke
     * semua baris, karena harga negatif ditolak ("items[i].price is required").
     *
     * @return list<array{name: string, quantity: int, price: int}>
     */
    private function buildItems(Order $order): array
    {
        /** @var list<array{name: string, quantity: int, price: int}> $lines */
        $lines = [];

        foreach ($order->items as $item) {
            $lines[] = [
                'name' => mb_substr((string) $item->name_snapshot, 0, 100),
                'quantity' => max(1, (int) $item->qty),
                'price' => (int) $item->price_snapshot,
            ];
        }

        if ((int) $order->shipping_cost > 0) {
            $lines[] = ['name' => 'Ongkos kirim', 'quantity' => 1, 'price' => (int) $order->shipping_cost];
        }

        if ((int) ($order->handling_fee ?? 0) > 0) {
            $lines[] = ['name' => 'Biaya penanganan', 'quantity' => 1, 'price' => (int) $order->handling_fee];
        }

        if ($lines === []) {
            $lines[] = ['name' => 'Pesanan '.$order->code, 'quantity' => 1, 'price' => (int) $order->total];
        }

        $gross = array_sum(array_map(static fn (array $l): int => $l['quantity'] * $l['price'], $lines));
        $target = (int) $order->total;
        $discount = $gross - $target;

        if ($discount > 0 && $gross > 0) {
            foreach ($lines as $index => $line) {
                $share = (int) round($discount * ($line['quantity'] * $line['price']) / $gross);
                $newPrice = $line['price'] - intdiv($share, max(1, $line['quantity']));
                $lines[$index]['price'] = max(1, $newPrice);
            }
        }

        // Sisa pembulatan dibebankan ke baris terbesar agar total tetap pas.
        $sum = array_sum(array_map(static fn (array $l): int => $l['quantity'] * $l['price'], $lines));
        $diff = $target - $sum;

        if ($diff !== 0) {
            $maxIndex = 0;
            $maxValue = -1;

            foreach ($lines as $index => $line) {
                $value = $line['price'] * $line['quantity'];
                if ($value > $maxValue) {
                    $maxValue = $value;
                    $maxIndex = $index;
                }
            }

            $adjusted = $lines[$maxIndex]['price'] + intdiv($diff, max(1, $lines[$maxIndex]['quantity']));
            $lines[$maxIndex]['price'] = max(1, $adjusted);

            $sum = array_sum(array_map(static fn (array $l): int => $l['quantity'] * $l['price'], $lines));
            $lines[$maxIndex]['price'] += $target - $sum;
        }

        return $lines;
    }

    private function callbackUrl(): string
    {
        return (string) (config('komerce.callback_url')
            ?: rtrim((string) config('app.url'), '/').'/api/v1/webhooks/komerce');
    }

    /**
     * Secret HMAC callback. Bila KOMERCE_CALLBACK_API_KEY kosong, pakai turunan
     * APP_KEY supaya callback tetap terverifikasi tanpa konfigurasi tambahan.
     */
    private function callbackKey(): string
    {
        $key = (string) config('komerce.callback_api_key');

        return $key !== '' ? $key : hash('sha256', (string) config('app.key'));
    }
}

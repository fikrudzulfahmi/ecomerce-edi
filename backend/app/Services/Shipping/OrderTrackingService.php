<?php

declare(strict_types=1);

namespace App\Services\Shipping;

use App\Exceptions\BusinessException;
use App\Models\Order;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Ambil riwayat perjalanan paket dari Mengantar dan simpan ke shipments.tracking
 * agar pembeli bisa melihat posisi barang tanpa membuka dashboard kurir.
 */
class OrderTrackingService
{
    public function __construct(private readonly MengantarClient $client) {}

    /**
     * @return array{fetched_at: string, checkpoints: list<array<string, mixed>>, summary: ?string}
     */
    public function refresh(Order $order): array
    {
        $shipment = $order->shipment;

        if (! $shipment || ! $shipment->awb) {
            throw new BusinessException('Resi belum dibuat untuk pesanan ini.');
        }

        if ((string) config('mengantar.api_key', '') === '') {
            throw new BusinessException('Integrasi Mengantar belum dikonfigurasi.');
        }

        $raw = $this->client->getOrderByTracking($shipment->awb);
        $checkpoints = $this->normalize($raw);

        $tracking = [
            'fetched_at' => now()->toIso8601String(),
            'checkpoints' => $checkpoints,
            'summary' => $checkpoints[0]['description'] ?? null,
        ];

        $shipment->update(['tracking' => $tracking]);

        if ($checkpoints !== []) {
            $order->logEvent(
                'Posisi paket diperbarui',
                $checkpoints[0]['description'] ?? null,
                null,
                ['checkpoints' => count($checkpoints)],
            );
        }

        return $tracking;
    }

    /**
     * Mengantar mengirim riwayat pada beberapa nama field berbeda tergantung
     * versi API (history / trackings / logs). Normalisasi supaya frontend cukup
     * membaca satu bentuk.
     *
     * @param  array<string, mixed>  $raw
     * @return list<array{at: ?string, description: string, status: ?string}>
     */
    private function normalize(array $raw): array
    {
        $rows = [];

        foreach (['history', 'trackings', 'logs', 'tracking_history'] as $key) {
            if (isset($raw[$key]) && is_array($raw[$key])) {
                $rows = $raw[$key];
                break;
            }
        }

        $out = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $description = (string) ($row['description']
                ?? $row['note']
                ?? $row['status_detail']
                ?? $row['status']
                ?? $row['content']
                ?? '');

            if ($description === '') {
                continue;
            }

            $out[] = [
                'at' => $row['time'] ?? $row['date'] ?? $row['datetime'] ?? $row['created_at'] ?? null,
                'description' => $description,
                'status' => isset($row['status_category']) ? (string) $row['status_category']
                    : (isset($row['status']) ? (string) $row['status'] : null),
            ];
        }

        if ($out === [] && isset($raw['status'])) {
            try {
                $out[] = [
                    'at' => $raw['updated_at'] ?? null,
                    'description' => (string) ($raw['status_detail'] ?? $raw['status']),
                    'status' => (string) ($raw['status_category'] ?? $raw['status']),
                ];
            } catch (Throwable $e) {
                Log::debug('Gagal menormalkan status Mengantar', ['error' => $e->getMessage()]);
            }
        }

        return $out;
    }
}

<?php

declare(strict_types=1);

namespace App\Services\Shipping;

use App\Exceptions\BusinessException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Klien HTTP ke Mengantar Public API.
 * Endpoint: {BASE_URL}/api/public/{API_KEY}/...
 */
class MengantarClient
{
    private ?array $addressesCache = null;

    private ?array $timesCache = null;

    public function __construct(
        private readonly string $baseUrl,
        private readonly string $apiKey,
    ) {}

    public function searchAddress(string $keyword): array
    {
        return $this->get('address/search', ['keyword' => $keyword])['data'] ?? [];
    }

    public function estimateAll(string $originId, string $destinationId, float $weightKg, float $codAmount = 0): array
    {
        return $this->get('order/estimate', [
            'origin_id' => $originId,
            'destination_id' => $destinationId,
            'courier' => 'all',
            'weight' => $weightKg,
            'COD_AMOUNT' => $codAmount,
        ])['data'] ?? [];
    }

    public function getAddresses(): array
    {
        return $this->addressesCache ??= ($this->get('address')['data'] ?? []);
    }

    public function getTimes(): array
    {
        return $this->timesCache ??= ($this->get('time')['data'] ?? []);
    }

    public function createOrder(array $payload): array
    {
        return $this->post('order', $payload)['data'] ?? [];
    }

    /**
     * Daftarkan jadwal pickup baru. Mengantar mewajibkan date (mm-dd-yyyy)
     * dan time (9:00–18:00), minimal 90 menit dari sekarang.
     */
    public function createTime(string $addressId, string $date, string $time): array
    {
        $data = $this->post('time', [
            'address_id' => $addressId,
            'date' => $date,
            'time' => $time,
        ])['data'] ?? [];

        // Cache invalid: jadwal baru harus terbaca pada getTimes() berikutnya.
        $this->timesCache = null;

        return $data;
    }

    public function getOrderByTracking(string $trackingId): array
    {
        $data = $this->get('order', ['tracking_id' => $trackingId])['data'] ?? [];

        return $data[0] ?? [];
    }

    /**
     * Simpan alamat pickup baru (dipakai otomatis pada mode sandbox yang
     * belum punya alamat tersimpan).
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function createAddress(array $payload): array
    {
        $data = $this->post('address', $payload)['data'] ?? [];

        $this->addressesCache = null;

        return is_array($data) && isset($data[0]) ? $data[0] : $data;
    }

    /**
     * Ubah status order sandbox tanpa menunggu scan kurir.
     * Endpoint ini hanya ada di sandbox; production menjawab 404.
     *
     * @return array<string, mixed>
     */
    public function simulateStatus(string $orderId, string $status, ?string $courier = null): array
    {
        $payload = ['orderId' => $orderId, 'statusCategory' => $status];

        if ($courier) {
            $payload['courier'] = $courier;
        }

        return $this->post('order/simulation', $payload)['data'] ?? [];
    }

    private function get(string $path, array $query = []): array
    {
        $response = Http::baseUrl($this->baseUrl)
            ->timeout(20)
            ->get("/api/public/{$this->apiKey}/{$path}", $query);

        return $this->decode($response);
    }

    private function post(string $path, array $body = []): array
    {
        $response = Http::baseUrl($this->baseUrl)
            ->timeout(30)
            ->asJson()
            ->post("/api/public/{$this->apiKey}/{$path}", $body);

        return $this->decode($response);
    }

    private function decode(Response $response): array
    {
        $json = $response->json();

        if ($response->failed() || ($json['success'] ?? false) !== true) {
            $message = $json['message'] ?? "Mengantar API error (HTTP {$response->status()}).";

            throw new BusinessException($message);
        }

        return $json;
    }
}

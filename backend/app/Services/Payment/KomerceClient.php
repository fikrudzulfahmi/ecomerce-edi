<?php

declare(strict_types=1);

namespace App\Services\Payment;

use App\Exceptions\BusinessException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Klien Komerce Payment API (VA bank + QRIS).
 *
 * Semua endpoint memakai header `x-api-key` dan prefix `/api/v1/user`.
 */
class KomerceClient
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly string $apiKey,
    ) {}

    public function isConfigured(): bool
    {
        return $this->apiKey !== '';
    }

    /**
     * Daftar metode pembayaran (bank VA + QRIS) yang aktif untuk merchant.
     *
     * @return list<array<string, mixed>>
     */
    public function methods(bool $fresh = false): array
    {
        $key = 'komerce:payment-methods';

        if ($fresh) {
            Cache::forget($key);
        }

        return Cache::remember($key, now()->addHour(), function (): array {
            $data = $this->request('GET', '/api/v1/user/methods');

            return is_array($data) && array_is_list($data) ? $data : [];
        });
    }

    /**
     * Buat transaksi baru (VA atau QRIS).
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function createPayment(array $payload): array
    {
        return $this->request('POST', '/api/v1/user/payment/create', $payload);
    }

    /**
     * Status transaksi (otoritatif, dipakai untuk rekonsiliasi).
     *
     * @return array<string, mixed>
     */
    public function paymentStatus(string $paymentId): array
    {
        // payment_id berformat "KPAY-1234/KM/2026" → slash wajib di-encode.
        return $this->request('GET', '/api/v1/user/payment/status/'.rawurlencode($paymentId));
    }

    /**
     * Batalkan transaksi VA yang belum dibayar.
     *
     * @return array<string, mixed>
     */
    public function cancelPayment(string $paymentId): array
    {
        return $this->request('POST', '/api/v1/user/payment/cancel', [
            'payment_id' => $paymentId,
        ]);
    }

    /**
     * @param  array<string, mixed>|null  $payload
     * @return array<string, mixed>
     */
    private function request(string $method, string $path, ?array $payload = null): array
    {
        if (! $this->isConfigured()) {
            throw new BusinessException('Kredensial Komerce belum diatur.');
        }

        $client = Http::withHeaders([
            'Accept' => 'application/json',
            'x-api-key' => $this->apiKey,
        ])->timeout(25);

        $response = $method === 'GET'
            ? $client->get(rtrim($this->baseUrl, '/').$path)
            : $client->asJson()->post(rtrim($this->baseUrl, '/').$path, $payload ?? []);

        $body = $response->json();
        $meta = is_array($body) ? (array) ($body['meta'] ?? []) : [];

        if ($response->failed() || ! is_array($body) || (int) ($meta['code'] ?? 0) !== 200) {
            Log::warning('Komerce request gagal', [
                'path' => $path,
                'http_status' => $response->status(),
                'response' => $this->truncate($response->body()),
            ]);

            throw new BusinessException($this->errorMessage($meta, $response));
        }

        $data = $body['data'] ?? [];

        return is_array($data) ? $data : [];
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function errorMessage(array $meta, Response $response): string
    {
        $message = (string) ($meta['message'] ?? '');

        return $message !== ''
            ? 'Komerce: '.$message
            : 'Gagal menghubungi Komerce (HTTP '.$response->status().').';
    }

    private function truncate(string $text, int $limit = 500): string
    {
        return strlen($text) > $limit ? substr($text, 0, $limit).'…' : $text;
    }
}

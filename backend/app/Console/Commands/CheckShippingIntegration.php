<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Shipping\MengantarClient;
use App\Services\Shipping\MengantarProvider;
use Illuminate\Console\Command;

/**
 * Cek koneksi ke API Mengantar memakai kredensial yang sedang aktif.
 *
 * Dengan --write, hasilnya ditulis ke public/shipping-check.json agar bisa
 * diverifikasi tanpa akses SSH. API key selalu disamarkan di keluaran.
 */
class CheckShippingIntegration extends Command
{
    protected $signature = 'shipping:check {--write : tulis hasil ke public/shipping-check.json}';

    protected $description = 'Uji koneksi API Mengantar (alamat & jadwal pickup)';

    public function handle(MengantarClient $client): int
    {
        $key = (string) config('mengantar.api_key');

        $result = [
            'checked_at' => now()->toIso8601String(),
            'provider' => 'mengantar',
            'base_url' => (string) config('mengantar.base_url'),
            'key_configured' => $key !== '',
            'webhook_configured' => (string) config('mengantar.webhook_secret') !== '',
        ];

        if ($key === '') {
            $result += ['ok' => false, 'error' => 'MENGANTAR_API_KEY kosong.'];
        } else {
            try {
                $addresses = $client->getAddresses();
                $result['addresses'] = count($addresses);
                $result['pickup_times'] = count($client->getTimes());
                $result['ok'] = true;

                // Resi butuh time_id; kalau belum ada slot, uji pembuatannya.
                if ($result['pickup_times'] === 0) {
                    try {
                        $provider = app(MengantarProvider::class);
                        $method = new \ReflectionMethod($provider, 'pickupTimeId');
                        $method->setAccessible(true);
                        $result['pickup_time_created'] = $method->invoke($provider) !== '';
                    } catch (\Throwable $e) {
                        $result['pickup_time_created'] = false;
                        $result['pickup_time_error'] = str_replace($key, '<KEY>', $e->getMessage());
                    }
                }
            } catch (\Throwable $e) {
                $result['ok'] = false;
                $result['error'] = str_replace($key, '<KEY>', $e->getMessage());
            }
        }

        if ($this->option('write')) {
            $path = public_path('shipping-check.json');
            file_put_contents($path, json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        }

        $this->line(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        return $result['ok'] ? self::SUCCESS : self::FAILURE;
    }
}

<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

/**
 * Pasang/cek/hapus webhook bot Telegram.
 *
 *   php artisan telegram:webhook          # pasang webhook + secret
 *   php artisan telegram:webhook --info   # lihat status webhook
 *   php artisan telegram:webhook --delete # hapus webhook (kembali ke polling)
 */
class TelegramWebhookCommand extends Command
{
    protected $signature = 'telegram:webhook
        {--info : Tampilkan info webhook saat ini}
        {--delete : Hapus webhook}';

    protected $description = 'Kelola webhook bot Telegram';

    public function handle(): int
    {
        $token = (string) config('telegram.bot_token', '');

        if ($token === '') {
            $this->error('TELEGRAM_BOT_TOKEN belum diisi.');

            return self::FAILURE;
        }

        if ($this->option('info')) {
            return $this->showInfo();
        }

        if ($this->option('delete')) {
            return $this->delete($token);
        }

        return $this->set($token);
    }

    private function set(string $token): int
    {
        $url = rtrim((string) config('app.url'), '/').'/'.ltrim((string) config('telegram.webhook_path'), '/');
        $secret = (string) config('telegram.webhook_secret', '');

        $response = Http::post("https://api.telegram.org/bot{$token}/setWebhook", [
            'url' => $url,
            'secret_token' => $secret === '' ? null : $secret,
            'allowed_updates' => ['message', 'callback_query'],
        ]);

        $body = $response->json();

        if (! ($body['ok'] ?? false)) {
            $this->error('Gagal memasang webhook: '.json_encode($body));

            return self::FAILURE;
        }

        $this->info("Webhook terpasang: {$url}");

        return self::SUCCESS;
    }

    private function showInfo(): int
    {
        $token = (string) config('telegram.bot_token', '');
        $response = Http::get("https://api.telegram.org/bot{$token}/getWebhookInfo");
        $this->line(json_encode($response->json(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        return self::SUCCESS;
    }

    private function delete(string $token): int
    {
        $response = Http::post("https://api.telegram.org/bot{$token}/deleteWebhook");
        $body = $response->json();

        $this->info(($body['ok'] ?? false) ? 'Webhook dihapus.' : 'Gagal menghapus webhook.');

        return ($body['ok'] ?? false) ? self::SUCCESS : self::FAILURE;
    }
}

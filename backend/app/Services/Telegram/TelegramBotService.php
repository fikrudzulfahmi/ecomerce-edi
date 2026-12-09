<?php

declare(strict_types=1);

namespace App\Services\Telegram;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Klien tipis ke Telegram Bot API. Tanpa SDK: cukup kirim POST ke
 * https://api.telegram.org/bot{TOKEN}/{method}. Semua pesan keluar
 * pakai parse_mode HTML; teks di-escape dulu oleh pemanggil.
 */
class TelegramBotService
{
    public function botToken(): string
    {
        return TelegramConfig::botToken();
    }

    public function isConfigured(): bool
    {
        return TelegramConfig::isEnabled()
            && $this->botToken() !== ''
            && $this->adminChatIds() !== [];
    }

    /**
     * @return list<string>
     */
    public function adminChatIds(): array
    {
        return TelegramConfig::adminChatIds();
    }

    public function isAdminChat(string|int $chatId): bool
    {
        return in_array((string) $chatId, array_map('strval', $this->adminChatIds()), true);
    }

    /** Kirim pesan HTML ke satu chat. */
    public function sendMessage(string|int $chatId, string $html, ?array $replyMarkup = null): bool
    {
        return $this->sendMessageResult($chatId, $html, $replyMarkup)['ok'];
    }

    /**
     * Kirim pesan HTML dan kembalikan status + deskripsi error bila gagal.
     *
     * @return array{ok: bool, description?: string}
     */
    public function sendMessageResult(string|int $chatId, string $html, ?array $replyMarkup = null): array
    {
        return $this->postWithResult('sendMessage', [
            'chat_id' => $chatId,
            'text' => $html,
            'parse_mode' => 'HTML',
            'disable_web_page_preview' => true,
            ...($replyMarkup ? ['reply_markup' => $replyMarkup] : []),
        ]);
    }

    /** Kirim pesan ke semua admin. */
    public function notifyAdmins(string $html, ?array $replyMarkup = null): void
    {
        if (! $this->isConfigured()) {
            return;
        }

        foreach ($this->adminChatIds() as $chatId) {
            $this->sendMessage($chatId, $html, $replyMarkup);
        }
    }

    public function answerCallbackQuery(string $callbackId, string $text, bool $showAlert = false): bool
    {
        return $this->post('answerCallbackQuery', [
            'callback_query_id' => $callbackId,
            'text' => $text,
            'show_alert' => $showAlert,
        ]);
    }

    /** Ubah teks dan tombol pada pesan Telegram secara in-place. */
    public function editMessageText(string|int $chatId, int $messageId, string $html, ?array $replyMarkup = null): bool
    {
        return $this->post('editMessageText', [
            'chat_id' => $chatId,
            'message_id' => $messageId,
            'text' => $html,
            'parse_mode' => 'HTML',
            'disable_web_page_preview' => true,
            ...($replyMarkup ? ['reply_markup' => $replyMarkup] : []),
        ]);
    }

    /** Hapus tombol pada pesan setelah aksi selesai. */
    public function editMessageReplyMarkup(string|int $chatId, int $messageId, ?array $replyMarkup = null): bool
    {
        return $this->post('editMessageReplyMarkup', [
            'chat_id' => $chatId,
            'message_id' => $messageId,
            'reply_markup' => $replyMarkup ?? ['inline_keyboard' => []],
        ]);
    }

    /**
     * Ambil identitas bot saat ini via Telegram getMe.
     *
     * @return array<string, mixed>|null
     */
    public function getMe(?string $overrideToken = null): ?array
    {
        $token = $overrideToken ?? $this->botToken();
        if ($token === '') {
            return null;
        }

        try {
            $response = Http::timeout(10)->get("https://api.telegram.org/bot{$token}/getMe");
        } catch (\Throwable $e) {
            Log::warning('Telegram: gagal memanggil getMe.', ['error' => $e->getMessage()]);

            return null;
        }

        if ($response->failed()) {
            return null;
        }

        $body = $response->json();

        return ($body['ok'] ?? false) && is_array($body['result'] ?? null)
            ? $body['result']
            : null;
    }

    /**
     * Pasang webhook Telegram dengan secret_token.
     *
     * @return array{ok: bool, description?: string}
     */
    public function setWebhook(string $url, string $secret, ?string $overrideToken = null): array
    {
        return $this->postWithResult('setWebhook', [
            'url' => $url,
            'secret_token' => $secret === '' ? null : $secret,
            'allowed_updates' => ['message', 'callback_query'],
        ], $overrideToken);
    }

    public function deleteWebhook(?string $overrideToken = null): bool
    {
        return $this->postWithResult('deleteWebhook', [], $overrideToken)['ok'];
    }

    /** Escape teks untuk parse_mode HTML. */
    public function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    }

    private function post(string $method, array $payload): bool
    {
        return $this->postWithResult($method, $payload)['ok'];
    }

    /**
     * @return array{ok: bool, description?: string}
     */
    private function postWithResult(string $method, array $payload, ?string $overrideToken = null): array
    {
        $token = $overrideToken ?? $this->botToken();

        if ($token === '') {
            Log::warning('Telegram: token kosong, pesan tidak dikirim.', ['method' => $method]);

            return ['ok' => false, 'description' => 'Token bot Telegram belum diisi.'];
        }

        try {
            $response = Http::timeout(10)->post("https://api.telegram.org/bot{$token}/{$method}", $payload);
        } catch (\Throwable $e) {
            Log::warning('Telegram: exception saat memanggil API.', [
                'method' => $method,
                'error' => $e->getMessage(),
            ]);

            return ['ok' => false, 'description' => $e->getMessage()];
        }

        $body = $response->json();

        if ($response->failed() || ! ($body['ok'] ?? false)) {
            $description = is_array($body)
                ? (string) ($body['description'] ?? 'HTTP '.$response->status())
                : 'HTTP '.$response->status();

            Log::warning('Telegram: request gagal.', [
                'method' => $method,
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            return ['ok' => false, 'description' => $description];
        }

        return ['ok' => true];
    }
}

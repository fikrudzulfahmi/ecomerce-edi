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
    private string $token;

    public function __construct()
    {
        $this->token = (string) config('telegram.bot_token', '');
    }

    public function isConfigured(): bool
    {
        return $this->token !== '' && config('telegram.admin_chat_ids', []) !== [];
    }

    public function adminChatIds(): array
    {
        return config('telegram.admin_chat_ids', []);
    }

    public function isAdminChat(string|int $chatId): bool
    {
        return in_array((string) $chatId, array_map('strval', $this->adminChatIds()), true);
    }

    /** Kirim pesan HTML ke satu chat. */
    public function sendMessage(string|int $chatId, string $html, ?array $replyMarkup = null): bool
    {
        return $this->post('sendMessage', [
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

    /** Hapus tombol pada pesan setelah aksi selesai. */
    public function editMessageReplyMarkup(string|int $chatId, int $messageId, ?array $replyMarkup = null): bool
    {
        return $this->post('editMessageReplyMarkup', [
            'chat_id' => $chatId,
            'message_id' => $messageId,
            'reply_markup' => $replyMarkup ?? ['inline_keyboard' => []],
        ]);
    }

    /** Escape teks untuk parse_mode HTML. */
    public function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    }

    private function post(string $method, array $payload): bool
    {
        if ($this->token === '') {
            Log::warning('Telegram: token kosong, pesan tidak dikirim.', ['method' => $method]);

            return false;
        }

        $response = Http::timeout(10)->post("https://api.telegram.org/bot{$this->token}/{$method}", $payload);

        if ($response->failed()) {
            Log::warning('Telegram: request gagal.', [
                'method' => $method,
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            return false;
        }

        $body = $response->json();

        if (! ($body['ok'] ?? false)) {
            Log::warning('Telegram: API menolak request.', [
                'method' => $method,
                'body' => $body,
            ]);

            return false;
        }

        return true;
    }
}

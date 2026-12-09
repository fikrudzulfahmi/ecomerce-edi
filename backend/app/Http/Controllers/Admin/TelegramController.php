<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Services\Telegram\TelegramBotService;
use App\Services\Telegram\TelegramConfig;
use Illuminate\Http\JsonResponse;

class TelegramController
{
    public function test(TelegramBotService $bot): JsonResponse
    {
        if (TelegramConfig::botToken() === '') {
            return response()->json(['message' => 'Token bot Telegram belum diisi.'], 422);
        }

        $chatIds = TelegramConfig::adminChatIds();
        if ($chatIds === []) {
            return response()->json(['message' => 'Chat ID admin Telegram belum diisi.'], 422);
        }

        $storeName = (string) config('app.name', "Edi's Journal Store");
        $html = "✅ <b>Tes Notifikasi Bot Telegram</b>\n"
            ."Toko: {$bot->escape($storeName)}\n"
            .'Status: Terhubung dan siap menerima notifikasi pesanan.';

        $sent = 0;
        $lastError = null;

        foreach ($chatIds as $chatId) {
            $result = $bot->sendMessageResult($chatId, $html);
            if ($result['ok']) {
                $sent++;
            } else {
                $lastError = $result['description'] ?? 'Gagal mengirim pesan.';
            }
        }

        if ($sent === 0) {
            return response()->json([
                'message' => 'Gagal mengirim pesan tes ke Telegram: '.($lastError ?? 'Periksa token dan Chat ID.'),
            ], 422);
        }

        $me = $bot->getMe();
        $username = is_array($me) ? ($me['username'] ?? null) : null;

        return response()->json([
            'message' => "Pesan tes berhasil dikirim ke {$sent} Chat ID admin.",
            'bot_username' => $username ? '@'.$username : null,
        ]);
    }

    public function setupWebhook(TelegramBotService $bot): JsonResponse
    {
        if (TelegramConfig::botToken() === '') {
            return response()->json(['message' => 'Token bot Telegram belum diisi.'], 422);
        }

        $url = TelegramConfig::webhookUrl();
        $secret = TelegramConfig::ensureWebhookSecret();

        $result = $bot->setWebhook($url, $secret);
        if (! $result['ok']) {
            return response()->json([
                'message' => 'Gagal memasang webhook Telegram: '.($result['description'] ?? 'Periksa token dan URL HTTPS aplikasi.'),
            ], 422);
        }

        $me = $bot->getMe();
        $username = is_array($me) ? ($me['username'] ?? null) : null;

        return response()->json([
            'message' => 'Webhook bot Telegram berhasil dipasang.',
            'webhook_url' => $url,
            'bot_username' => $username ? '@'.$username : null,
        ]);
    }
}

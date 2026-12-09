<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Enums\OrderStatus;
use App\Exceptions\BusinessException;
use App\Models\Order;
use App\Services\Order\OrderService;
use App\Services\Telegram\OrderNotifier;
use App\Services\Telegram\TelegramBotService;
use App\Services\Telegram\TelegramConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Webhook bot Telegram: terima update dari Telegram, balas perintah
 * dan aksi inline (mis. "Buat Resi"). Hanya admin terdaftar yang bisa
 * memicu aksi; webhook diverifikasi via X-Telegram-Bot-Api-Secret-Token.
 */
class TelegramWebhookController
{
    public function __construct(
        private readonly TelegramBotService $bot,
        private readonly OrderNotifier $notifier,
        private readonly OrderService $orders,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        if (! $this->authorized($request)) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        $update = $request->json()->all() ?? [];

        if (isset($update['callback_query'])) {
            return $this->handleCallback($update['callback_query']);
        }

        if (isset($update['message'])) {
            return $this->handleMessage($update['message']);
        }

        return response()->json(['success' => true]);
    }

    private function authorized(Request $request): bool
    {
        $secret = TelegramConfig::webhookSecret();

        // Secret wajib: tanpa ini siapa pun bisa memicu aksi admin.
        if ($secret === '') {
            return false;
        }

        return hash_equals($secret, (string) $request->header('X-Telegram-Bot-Api-Secret-Token', ''));
    }

    private function handleMessage(array $message): JsonResponse
    {
        $chatId = (string) ($message['chat']['id'] ?? '');

        if (! $this->bot->isAdminChat($chatId)) {
            return response()->json(['success' => true]);
        }

        $text = trim((string) ($message['text'] ?? ''));
        $command = explode(' ', $text)[0];

        match ($command) {
            '/start', '/help', '/bantuan' => $this->sendHelp($chatId),
            '/orders', '/pesanan', '/belum' => $this->sendPendingOrders($chatId),
            default => $this->sendHelp($chatId),
        };

        return response()->json(['success' => true]);
    }

    private function handleCallback(array $callback): JsonResponse
    {
        $chatId = (string) ($callback['message']['chat']['id'] ?? '');
        $callbackId = (string) ($callback['id'] ?? '');
        $data = (string) ($callback['data'] ?? '');

        if (! $this->bot->isAdminChat($chatId)) {
            return response()->json(['success' => true]);
        }

        if (str_starts_with($data, 'ship:')) {
            $this->shipFromCallback($chatId, (int) ($callback['message']['message_id'] ?? 0), $callbackId, substr($data, 5));
        }

        return response()->json(['success' => true]);
    }

    private function shipFromCallback(string $chatId, int $messageId, string $callbackId, string $code): void
    {
        $order = Order::where('code', $code)->first();

        if (! $order) {
            $this->bot->answerCallbackQuery($callbackId, 'Pesanan tidak ditemukan.', true);

            return;
        }

        try {
            $result = $this->orders->shipOrder($order);
        } catch (BusinessException $e) {
            $this->bot->answerCallbackQuery($callbackId, $e->getMessage(), true);
            $this->bot->sendMessage($chatId, '❌ Gagal membuat resi <b>'.$this->bot->escape($code)."</b>\n".$this->bot->escape($e->getMessage()));

            return;
        }

        $awb = (string) ($result['awb'] ?? '');

        $this->bot->answerCallbackQuery($callbackId, 'Resi terbit: '.$awb.' — Pesanan diproses');

        $fresh = $order->fresh(['items', 'shipment']) ?? $order;
        $updated = $this->bot->editMessageText(
            $chatId,
            $messageId,
            $this->notifier->processedSummary($fresh, $awb),
            [
                'inline_keyboard' => [[
                    ['text' => '🔍 Lihat Detail', 'url' => $this->notifier->orderDetailUrl($fresh)],
                ]],
            ],
        );

        if (! $updated) {
            $this->bot->editMessageReplyMarkup($chatId, $messageId, ['inline_keyboard' => []]);
        }
    }

    private function sendHelp(string $chatId): void
    {
        $this->bot->sendMessage($chatId, "🤖 <b>Bot Toko</b>\n\n"
            ."/pesanan — daftar pesanan yang belum dibuat resi\n"
            ."/start — bantuan ini\n\n"
            .'Pesanan baru dan perubahan status dikirim otomatis ke sini.');
    }

    private function sendPendingOrders(string $chatId): void
    {
        $orders = Order::query()
            ->whereIn('status', [OrderStatus::Paid, OrderStatus::CodPending])
            ->whereHas('shipment', fn ($q) => $q->whereNull('awb'))
            ->with(['items', 'shipment'])
            ->latest()
            ->limit(5)
            ->get();

        if ($orders->isEmpty()) {
            $this->bot->sendMessage($chatId, '✅ Tidak ada pesanan yang menunggu dibuat resi.');

            return;
        }

        foreach ($orders as $order) {
            $this->bot->sendMessage(
                $chatId,
                $this->notifier->summary($order, '📋 Belum diproses', '⏳ <b>Belum diproses</b>'),
                [
                    'inline_keyboard' => [[
                        ['text' => '📦 Cetak Resi', 'callback_data' => 'ship:'.$order->code],
                        ['text' => '🔍 Lihat Detail', 'url' => $this->notifier->orderDetailUrl($order)],
                    ]],
                ],
            );
        }
    }
}

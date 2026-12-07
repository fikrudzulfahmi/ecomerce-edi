<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Enums\OrderStatus;
use App\Exceptions\BusinessException;
use App\Models\Order;
use App\Services\Order\OrderService;
use App\Services\Telegram\OrderNotifier;
use App\Services\Telegram\TelegramBotService;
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
        $secret = (string) config('telegram.webhook_secret', '');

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

        $this->bot->answerCallbackQuery($callbackId, 'Resi terbit: '.$awb);

        $this->bot->editMessageReplyMarkup($chatId, $messageId, ['inline_keyboard' => []]);
        $this->bot->sendMessage($chatId, '✅ <b>'.$this->bot->escape($code)."</b>\nResi: <code>".$this->bot->escape($awb).'</code>');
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
            ->whereIn('status', [OrderStatus::Paid, OrderStatus::Processing, OrderStatus::CodPending])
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
            $this->bot->sendMessage($chatId, $this->notifier->summary($order, '📋 Belum diproses'), [
                'inline_keyboard' => [[
                    ['text' => '📦 Buat Resi', 'callback_data' => 'ship:'.$order->code],
                    ['text' => '🔍 Lihat', 'url' => config('app.frontend_url', '').'/admin/orders/'.$order->code],
                ]],
            ]);
        }
    }
}

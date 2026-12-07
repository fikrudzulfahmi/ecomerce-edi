<?php

declare(strict_types=1);

namespace App\Services\Telegram;

use App\Models\Order;

/**
 * Menyusun pesan notifikasi Telegram untuk kejadian pesanan.
 * Semua method no-op bila bot belum dikonfigurasi.
 */
class OrderNotifier
{
    private const STATUS_LABELS = [
        'PENDING_PAYMENT' => 'Menunggu pembayaran',
        'PAID' => 'Dibayar, belum diproses',
        'PROCESSING' => 'Diproses',
        'SHIPPED' => 'Dikirim',
        'DELIVERED' => 'Sampai',
        'CANCELLED' => 'Dibatalkan',
        'EXPIRED' => 'Kedaluwarsa',
        'COD_PENDING' => 'COD menunggu kirim',
        'COD_COMPLETED' => 'COD selesai',
        'COD_RETURNED' => 'COD kembali',
    ];

    public function __construct(private readonly TelegramBotService $bot) {}

    public function newOrderPaid(Order $order): void
    {
        if (! $this->bot->isConfigured()) {
            return;
        }

        $html = $this->summary($order, '🆕 Pesanan baru dibayar');

        $this->bot->notifyAdmins($html, [
            'inline_keyboard' => [[
                ['text' => '📦 Buat Resi', 'callback_data' => 'ship:'.$order->code],
                ['text' => '🔍 Lihat', 'url' => config('app.frontend_url', '').'/admin/orders/'.$order->code],
            ]],
        ]);
    }

    public function resiCreated(Order $order, string $awb): void
    {
        if (! $this->bot->isConfigured()) {
            return;
        }

        $courier = $order->shipment?->courier ?: '-';

        $html = "✅ Resi terbit\n"
            ."<b>{$this->bot->escape($order->code)}</b>\n"
            ."Resi: <code>{$this->bot->escape($awb)}</code>\n"
            .'Kurir: '.$this->bot->escape($courier);

        $this->bot->notifyAdmins($html);
    }

    public function statusChanged(Order $order, string $label): void
    {
        if (! $this->bot->isConfigured()) {
            return;
        }

        $status = self::STATUS_LABELS[$order->status->value] ?? $order->status->value;

        $html = "🔄 Status pesanan\n"
            ."<b>{$this->bot->escape($order->code)}</b>\n"
            .$this->bot->escape($label)."\n"
            .'Status: <b>'.$this->bot->escape($status).'</b>';

        $this->bot->notifyAdmins($html);
    }

    /** Pesan ringkas satu pesanan untuk notifikasi. */
    public function summary(Order $order, string $title): string
    {
        $order->loadMissing(['items', 'shipment']);

        $lines = [
            $title,
            '<b>'.$this->bot->escape($order->code).'</b>',
        ];

        foreach ($order->items as $item) {
            $lines[] = '• '.$this->bot->escape($item->name_snapshot).' ×'.$item->qty;
        }

        $lines[] = 'Total: <b>Rp '.number_format($order->total, 0, ',', '.').'</b>';
        $lines[] = 'Bayar: '.$this->bot->escape($order->payment_method?->value ?? '-');

        if ($order->shipment?->courier) {
            $lines[] = 'Kurir: '.$this->bot->escape($order->shipment->courier);
        }

        return implode("\n", $lines);
    }
}

<?php

declare(strict_types=1);

namespace App\Services\Telegram;

use App\Enums\PaymentMethod;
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
        'COD_PENDING' => 'COD belum diproses',
        'COD_COMPLETED' => 'COD selesai',
        'COD_RETURNED' => 'COD kembali',
    ];

    public function __construct(private readonly TelegramBotService $bot) {}

    public function newOrderPaid(Order $order): void
    {
        if (! $this->bot->isConfigured()) {
            return;
        }

        $order->loadMissing(['items', 'shipment']);
        $detailUrl = $this->orderDetailUrl($order);
        $isDigitalOnly = $order->address_snapshot === null || $order->shipment === null;

        if ($isDigitalOnly) {
            $html = $this->summary($order, '🆕 Pesanan E-Book (Sudah Dibayar)');
            $this->bot->notifyAdmins($html, [
                'inline_keyboard' => [[
                    ['text' => '🔍 Lihat Detail', 'url' => $detailUrl],
                ]],
            ]);

            return;
        }

        $isCod = $order->payment_method === PaymentMethod::Cod;
        $title = $isCod
            ? '🆕 Pesanan Baru (COD — Bayar di Tempat)'
            : '🆕 Pesanan Baru (Sudah Dibayar)';

        $html = $this->summary($order, $title, '⏳ <b>Belum diproses</b>');

        $this->bot->notifyAdmins($html, [
            'inline_keyboard' => [[
                ['text' => '📦 Cetak Resi', 'callback_data' => 'ship:'.$order->code],
                ['text' => '🔍 Lihat Detail', 'url' => $detailUrl],
            ]],
        ]);
    }

    public function resiCreated(Order $order, string $awb): void
    {
        if (! $this->bot->isConfigured()) {
            return;
        }

        $courier = $order->shipment?->courier ?: '-';

        $html = "✅ Resi terbit — Pesanan diproses\n"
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
    public function summary(Order $order, string $title, ?string $statusLine = null): string
    {
        $order->loadMissing(['items', 'shipment']);

        $isCod = $order->payment_method === PaymentMethod::Cod;
        $paymentLabel = $isCod ? 'COD (Bayar di tempat)' : 'Online';

        $lines = [
            $title,
            '<b>'.$this->bot->escape($order->code).'</b>',
        ];

        foreach ($order->items as $item) {
            $lines[] = '• '.$this->bot->escape($item->name_snapshot).' ×'.$item->qty;
        }

        $lines[] = 'Total: <b>Rp '.number_format($order->total, 0, ',', '.').'</b>';
        $lines[] = 'Bayar: '.$this->bot->escape($paymentLabel);

        if ($order->shipment?->courier) {
            $lines[] = 'Kurir: '.$this->bot->escape($order->shipment->courier);
        }

        $recipient = trim((string) ($order->address_snapshot['recipient'] ?? ''));
        $city = trim((string) ($order->address_snapshot['city'] ?? ''));
        if ($recipient !== '' || $city !== '') {
            $dest = implode(', ', array_filter([$recipient, $city]));
            $lines[] = 'Penerima: '.$this->bot->escape($dest);
        }

        if ($statusLine !== null && $statusLine !== '') {
            $lines[] = 'Status: '.$statusLine;
        }

        return implode("\n", $lines);
    }

    public function processedSummary(Order $order, string $awb): string
    {
        $html = $this->summary($order, '✅ Pesanan Sudah Diproses', '✅ <b>Diproses</b>');

        if ($awb !== '') {
            $html .= "\nResi: <code>".$this->bot->escape($awb).'</code>';
        }

        return $html;
    }

    public function orderDetailUrl(Order $order): string
    {
        return rtrim((string) config('app.frontend_url', ''), '/').'/admin/orders/'.$order->code;
    }
}

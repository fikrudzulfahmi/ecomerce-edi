<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\Order;
use App\Models\Setting;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Invoice pesanan untuk pembeli. Dikirim otomatis setelah pembayaran
 * diterima, dan bisa dikirim ulang dari panel admin.
 */
class OrderInvoiceMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Order $order) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Invoice pesanan '.$this->order->code,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.order-invoice',
            with: [
                'order' => $this->order,
                'store' => [
                    'name' => (string) Setting::get('store_name', "Edi's Journal Store"),
                    'email' => (string) Setting::get('store_email', ''),
                    'phone' => (string) Setting::get('store_phone', ''),
                    'address' => (string) Setting::get('store_address', ''),
                ],
            ],
        );
    }
}

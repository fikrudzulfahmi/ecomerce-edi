<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Mail\OrderInvoiceMail;
use App\Models\Order;
use App\Models\User;
use App\Services\Order\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class OrderInvoiceMailTest extends TestCase
{
    use RefreshDatabase;

    private function pendingOrder(User $user, ?string $email = null): Order
    {
        if ($email) {
            $user->update(['email' => $email]);
        }

        return $user->orders()->create([
            'code' => 'EDI-INVOICE-1',
            'status' => OrderStatus::PendingPayment,
            'subtotal' => 100000,
            'shipping_cost' => 12000,
            'total' => 112000,
            'payment_method' => 'gdc',
            'address_snapshot' => ['recipient' => 'Budi', 'phone' => '0812'],
        ]);
    }

    public function test_invoice_dikirim_setelah_pembayaran_diterima(): void
    {
        Mail::fake();

        $user = User::factory()->create();
        $order = $this->pendingOrder($user, 'pembeli@example.com');

        app(OrderService::class)->markPaid($order);

        Mail::assertSent(OrderInvoiceMail::class, function (OrderInvoiceMail $mail) use ($order): bool {
            return $mail->hasTo('pembeli@example.com')
                && $mail->order->code === $order->code;
        });
    }

    public function test_view_invoice_bisa_dirender(): void
    {
        $user = User::factory()->create();
        $order = $this->pendingOrder($user);
        $order->items()->create([
            'product_id' => null,
            'name_snapshot' => 'Jurnal A5',
            'price_snapshot' => 45000,
            'qty' => 2,
        ]);

        $html = (new OrderInvoiceMail($order->fresh(['items', 'payment', 'shipment'])))->render();

        $this->assertStringContainsString('EDI-INVOICE-1', $html);
        $this->assertStringContainsString('Jurnal A5', $html);
        $this->assertStringContainsString('Rp 90.000', $html);
    }

    public function test_admin_bisa_mengirim_ulang_invoice(): void
    {
        Mail::fake();

        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create();
        $order = $this->pendingOrder($user, 'lagi@example.com');

        $this->actingAs($admin)
            ->postJson('/api/v1/admin/orders/'.$order->code.'/send-invoice')
            ->assertOk()
            ->assertJsonPath('message', 'Invoice dikirim ke lagi@example.com');

        Mail::assertSent(OrderInvoiceMail::class);
    }

    public function test_kirim_ulang_invoice_butuh_admin(): void
    {
        Mail::fake();

        $user = User::factory()->create();
        $order = $this->pendingOrder($user);

        $this->actingAs($user)
            ->postJson('/api/v1/admin/orders/'.$order->code.'/send-invoice')
            ->assertForbidden();

        Mail::assertNothingSent();
    }
}

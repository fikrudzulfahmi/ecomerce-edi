<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Riwayat pesanan yang dibaca pembeli: timeline, konfirmasi terima, tracking.
 */
class OrderTimelineTest extends TestCase
{
    use RefreshDatabase;

    private function makeOrder(OrderStatus $status, string $method = 'gdc'): Order
    {
        return Order::factory()->create([
            'status' => $status,
            'payment_method' => $method,
        ]);
    }

    public function test_pembeli_melihat_timeline_riwayat_pesanan(): void
    {
        $order = $this->makeOrder(OrderStatus::Paid);
        $order->logEvent('Pesanan dibuat', 'Menunggu pembayaran.');
        $order->logEvent('Pembayaran diterima', 'Pembayaran berhasil dikonfirmasi.');

        Sanctum::actingAs($order->user);

        $this->getJson("/api/v1/orders/{$order->code}")
            ->assertOk()
            ->assertJsonPath('data.events.0.title', 'Pesanan dibuat')
            ->assertJsonPath('data.events.1.title', 'Pembayaran diterima');
    }

    public function test_log_event_idempoten_untuk_judul_dan_status_sama(): void
    {
        $order = $this->makeOrder(OrderStatus::Paid);

        $order->logEvent('Pembayaran diterima');
        $order->logEvent('Pembayaran diterima');

        $this->assertSame(1, $order->events()->count());
    }

    public function test_pembeli_konfirmasi_pesanan_diterima(): void
    {
        $order = $this->makeOrder(OrderStatus::Shipped);
        $order->shipment()->create([
            'courier' => 'mengantar',
            'service' => 'reguler',
            'awb' => 'AWB123456',
            'status' => 'on delivery',
        ]);

        Sanctum::actingAs($order->user);

        $this->postJson("/api/v1/orders/{$order->code}/confirm-receipt")
            ->assertOk()
            ->assertJsonPath('data.status', 'DELIVERED');

        $this->assertSame(OrderStatus::Delivered, $order->fresh()->status);
        $this->assertSame('delivered', $order->shipment->fresh()->status);
        $this->assertDatabaseHas('order_events', [
            'order_id' => $order->id,
            'title' => 'Pesanan diterima',
        ]);
    }

    public function test_konfirmasi_terima_ditolak_bila_belum_dikirim(): void
    {
        $order = $this->makeOrder(OrderStatus::Processing);

        Sanctum::actingAs($order->user);

        $this->postJson("/api/v1/orders/{$order->code}/confirm-receipt")
            ->assertStatus(422)
            ->assertJsonPath('message', 'Pesanan belum dalam status dikirim.');

        $this->assertSame(OrderStatus::Processing, $order->fresh()->status);
    }

    public function test_tracking_ditolak_bila_resi_belum_ada(): void
    {
        $order = $this->makeOrder(OrderStatus::Processing);

        Sanctum::actingAs($order->user);

        $this->getJson("/api/v1/orders/{$order->code}/tracking")
            ->assertStatus(422)
            ->assertJsonPath('message', 'Resi belum tersedia. Pesanan belum dikirim.');
    }

    public function test_pesanan_lama_tanpa_riwayat_diisi_otomatis(): void
    {
        $order = $this->makeOrder(OrderStatus::Shipped);
        $order->forceFill(['created_at' => now()->subDays(3)])->save();
        $order->payment()->create([
            'provider' => 'ipaymu',
            'status' => 'paid',
            'paid_at' => now()->subDay(),
        ]);
        $order->shipment()->create([
            'courier' => 'mengantar',
            'service' => 'reguler',
            'awb' => 'AWB999',
            'status' => 'on delivery',
        ]);

        Sanctum::actingAs($order->user);

        $response = $this->getJson("/api/v1/orders/{$order->code}")->assertOk();

        $titles = collect($response->json('data.events'))->pluck('title')->all();

        $this->assertSame(['Pesanan dibuat', 'Pembayaran diterima', 'Pesanan dikirim'], $titles);
    }

    public function test_admin_ubah_status_mencatat_riwayat(): void
    {
        $order = $this->makeOrder(OrderStatus::Paid);
        $admin = User::factory()->create(['role' => Role::Admin, 'email_verified_at' => now()]);

        Sanctum::actingAs($admin);

        $this->postJson("/api/v1/admin/orders/{$order->code}/status", ['status' => 'PROCESSING'])
            ->assertOk()
            ->assertJsonPath('data.status', 'PROCESSING');

        $this->assertDatabaseHas('order_events', [
            'order_id' => $order->id,
            'status' => 'PROCESSING',
            'title' => 'Pesanan sedang diproses',
        ]);
    }
}

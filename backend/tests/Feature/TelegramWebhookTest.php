<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Shipment;
use App\Models\User;
use App\Services\Shipping\MengantarProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TelegramWebhookTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('telegram.bot_token', 'test-token');
        config()->set('telegram.admin_chat_ids', ['111']);
        config()->set('telegram.webhook_secret', 'topsecret');
    }

    private function telegramFake(): void
    {
        Http::fake([
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => []]),
        ]);
    }

    private function paidOrderWithoutResi(string $code): void
    {
        $user = User::factory()->create();
        $order = $user->orders()->create([
            'code' => $code,
            'status' => OrderStatus::Paid,
            'subtotal' => 100000,
            'shipping_cost' => 12000,
            'total' => 112000,
            'payment_method' => 'gdc',
            'address_snapshot' => ['recipient' => 'Budi', 'phone' => '0812', 'detail' => 'Jl A', 'district' => 'Gubeng', 'city' => 'Surabaya', 'province' => 'Jawa Timur'],
        ]);
        $order->items()->create([
            'product_id' => null,
            'name_snapshot' => 'Jurnal A5',
            'price_snapshot' => 45000,
            'qty' => 2,
        ]);
        $order->shipment()->create([
            'courier' => 'Sap',
            'service' => 'REG',
            'awb' => null,
            'status' => 'pending',
        ]);
    }

    public function test_webhook_menolak_request_tanpa_secret(): void
    {
        $this->postJson('/api/v1/telegram/webhook', ['message' => ['text' => '/start']])
            ->assertStatus(401);
    }

    public function test_webhook_menolak_bila_secret_belum_diisi(): void
    {
        config()->set('telegram.webhook_secret', '');

        $this->postJson('/api/v1/telegram/webhook', ['message' => ['text' => '/start']])
            ->assertStatus(401);
    }

    public function test_pesan_dari_chat_non_admin_diabaikan(): void
    {
        $this->telegramFake();

        $this->postJson('/api/v1/telegram/webhook', [
            'message' => ['chat' => ['id' => '999'], 'text' => '/pesanan'],
        ], ['X-Telegram-Bot-Api-Secret-Token' => 'topsecret'])
            ->assertOk();

        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/sendMessage'));
    }

    public function test_perintah_pesanan_menampilkan_order_yang_belum_dibuat_resi(): void
    {
        $this->telegramFake();
        $this->paidOrderWithoutResi('EDI-TG-1');

        $this->postJson('/api/v1/telegram/webhook', [
            'message' => ['chat' => ['id' => '111'], 'text' => '/pesanan'],
        ], ['X-Telegram-Bot-Api-Secret-Token' => 'topsecret'])
            ->assertOk();

        Http::assertSent(fn ($request) => str_contains($request->url(), '/sendMessage')
            && str_contains(json_encode($request->data()), 'EDI-TG-1')
            && str_contains(json_encode($request->data()), 'ship:EDI-TG-1'));
    }

    public function test_callback_buat_resi_menerbitkan_resi_dan_membalas(): void
    {
        $this->telegramFake();
        $this->paidOrderWithoutResi('EDI-TG-2');

        $this->mock(MengantarProvider::class)
            ->shouldReceive('createShipment')
            ->once()
            ->andReturn([
                'awb' => 'JNE99887766',
                'order_id' => 'ORD-X',
                'batch' => 'BATCH-X',
                'is_paid' => false,
            ]);

        $this->postJson('/api/v1/telegram/webhook', [
            'callback_query' => [
                'id' => 'cb-1',
                'data' => 'ship:EDI-TG-2',
                'message' => ['chat' => ['id' => '111'], 'message_id' => 5],
            ],
        ], ['X-Telegram-Bot-Api-Secret-Token' => 'topsecret'])
            ->assertOk();

        Http::assertSent(fn ($request) => str_contains($request->url(), '/sendMessage')
            && str_contains(json_encode($request->data()), 'JNE99887766'));

        Http::assertSent(fn ($request) => str_contains($request->url(), '/answerCallbackQuery'));

        $this->assertDatabaseHas('shipments', ['awb' => 'JNE99887766']);
    }

    public function test_callback_buat_resi_menolak_pesan_sudah_ada_resi(): void
    {
        $this->telegramFake();
        $this->paidOrderWithoutResi('EDI-TG-3');

        Shipment::whereHas('order', fn ($q) => $q->where('code', 'EDI-TG-3'))
            ->update(['awb' => 'JNE000']);

        $this->postJson('/api/v1/telegram/webhook', [
            'callback_query' => [
                'id' => 'cb-2',
                'data' => 'ship:EDI-TG-3',
                'message' => ['chat' => ['id' => '111'], 'message_id' => 6],
            ],
        ], ['X-Telegram-Bot-Api-Secret-Token' => 'topsecret'])
            ->assertOk();

        Http::assertSent(fn ($request) => str_contains($request->url(), '/answerCallbackQuery')
            && str_contains(json_encode($request->data()), 'Resi sudah dibuat'));
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Services\Shipping\MengantarProvider;
use App\Services\Telegram\TelegramConfig;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminTelegramSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => Role::Admin, 'email_verified_at' => now()]);
    }

    private function customer(): User
    {
        return User::factory()->create(['role' => Role::Customer]);
    }

    public function test_admin_can_save_encrypted_telegram_settings_and_switch_bot(): void
    {
        Sanctum::actingAs($this->admin());

        $rawToken = '123456789:ABCdefGHIjklMNOpqrsTUVwxyz1234';

        $this->putJson('/api/v1/admin/settings', [
            'telegram_enabled' => true,
            'telegram_bot_token' => $rawToken,
            'telegram_admin_chat_ids' => '111222, 333444',
        ])
            ->assertOk()
            ->assertJsonPath('data.telegram_enabled', true)
            ->assertJsonPath('data.telegram_has_token', true)
            ->assertJsonPath('data.telegram_admin_chat_ids', '111222, 333444')
            ->assertJsonPath('data.telegram_webhook_configured', true);

        $storedRow = Setting::get('telegram_bot_token');
        $this->assertNotSame($rawToken, $storedRow);
        $this->assertSame($rawToken, TelegramConfig::botToken());

        $getResponse = $this->getJson('/api/v1/admin/settings')->assertOk();
        $this->assertStringNotContainsString($rawToken, $getResponse->getContent());
        $this->assertStringContainsString('•••••', (string) $getResponse->json('data.telegram_token_masked'));

        // Save without bot_token keeps existing token
        $this->putJson('/api/v1/admin/settings', [
            'telegram_admin_chat_ids' => '555666',
        ])->assertOk();
        $this->assertSame($rawToken, TelegramConfig::botToken());

        // Switch to another bot token
        $newToken = '987654321:NEWbotTOKENxyz987654321';
        $this->putJson('/api/v1/admin/settings', [
            'telegram_bot_token' => $newToken,
        ])->assertOk();
        $this->assertSame($newToken, TelegramConfig::botToken());
    }

    public function test_admin_can_setup_webhook_and_send_test_message(): void
    {
        Sanctum::actingAs($this->admin());

        $botToken = '555111222:TESTbotTOKENabc123456';
        $this->putJson('/api/v1/admin/settings', [
            'telegram_enabled' => true,
            'telegram_bot_token' => $botToken,
            'telegram_admin_chat_ids' => '909090',
        ])->assertOk();

        Http::preventStrayRequests();
        Http::fake([
            "https://api.telegram.org/bot{$botToken}/setWebhook" => Http::response(['ok' => true, 'result' => true]),
            "https://api.telegram.org/bot{$botToken}/sendMessage" => Http::response(['ok' => true, 'result' => ['message_id' => 1]]),
            "https://api.telegram.org/bot{$botToken}/getMe" => Http::response([
                'ok' => true,
                'result' => ['id' => 555111222, 'username' => 'toko_baru_bot'],
            ]),
        ]);

        $this->postJson('/api/v1/admin/telegram/webhook')
            ->assertOk()
            ->assertJsonPath('bot_username', '@toko_baru_bot');

        Http::assertSent(fn ($request) => str_contains($request->url(), "/bot{$botToken}/setWebhook")
            && ($request->data()['secret_token'] ?? '') === TelegramConfig::webhookSecret());

        $this->postJson('/api/v1/admin/telegram/test')
            ->assertOk()
            ->assertJsonPath('bot_username', '@toko_baru_bot');

        Http::assertSent(fn ($request) => str_contains($request->url(), "/bot{$botToken}/sendMessage")
            && (string) ($request->data()['chat_id'] ?? '') === '909090');
    }

    public function test_cod_checkout_notifies_telegram_and_cetak_resi_marks_order_processing(): void
    {
        $botToken = '777888999:CODbotTOKEN123456';
        $secret = 'cod-secret-token';
        Setting::set('telegram_enabled', '1');
        Setting::set('telegram_bot_token', \Illuminate\Support\Facades\Crypt::encryptString($botToken));
        Setting::set('telegram_admin_chat_ids', '111');
        Setting::set('telegram_webhook_secret', \Illuminate\Support\Facades\Crypt::encryptString($secret));

        Http::preventStrayRequests();
        Http::fake([
            "https://api.telegram.org/bot{$botToken}/*" => Http::response(['ok' => true, 'result' => []]),
        ]);

        $user = User::factory()->create(['email_verified_at' => now()]);
        Sanctum::actingAs($user);

        $product = Product::factory()->create(['stock' => 10, 'price' => 50_000, 'weight_gram' => 500]);
        $address = $user->addresses()->create([
            'recipient' => 'Siti',
            'phone' => '0812345',
            'province' => 'Jawa Timur',
            'city' => 'Surabaya',
            'district' => 'Gubeng',
            'postal_code' => '60281',
            'detail' => 'Jl. Melati 2',
            'is_default' => true,
        ]);

        $this->postJson('/api/v1/cart/items', ['product_id' => $product->id, 'qty' => 1])->assertCreated();

        $checkout = $this->postJson('/api/v1/checkout', [
            'address_id' => $address->id,
            'payment_method' => 'cod',
            'courier' => 'JNE',
            'service' => 'REG',
        ])->assertCreated();

        $orderCode = (string) $checkout->json('data.code');

        Http::assertSent(fn ($request) => str_contains($request->url(), "/bot{$botToken}/sendMessage")
            && str_contains(json_encode($request->data()), 'COD')
            && str_contains(json_encode($request->data()), 'Belum diproses')
            && str_contains(json_encode($request->data()), 'Cetak Resi')
            && str_contains(json_encode($request->data()), "ship:{$orderCode}"));

        $this->mock(MengantarProvider::class)
            ->shouldReceive('createShipment')
            ->once()
            ->andReturn([
                'awb' => 'JNE-COD-7788',
                'order_id' => 'ORD-COD-1',
                'batch' => 'B-COD',
                'is_paid' => false,
            ]);

        $this->postJson('/api/v1/telegram/webhook', [
            'callback_query' => [
                'id' => 'cb-cod-1',
                'data' => "ship:{$orderCode}",
                'message' => ['chat' => ['id' => '111'], 'message_id' => 42],
            ],
        ], ['X-Telegram-Bot-Api-Secret-Token' => $secret])
            ->assertOk();

        $this->assertDatabaseHas('orders', [
            'code' => $orderCode,
            'status' => OrderStatus::Processing->value,
        ]);
        $this->assertDatabaseHas('shipments', [
            'awb' => 'JNE-COD-7788',
        ]);

        Http::assertSent(fn ($request) => str_contains($request->url(), "/bot{$botToken}/editMessageText")
            && str_contains(json_encode($request->data()), 'Pesanan Sudah Diproses')
            && str_contains(json_encode($request->data()), 'JNE-COD-7788'));
    }

    public function test_non_admin_cannot_access_telegram_admin_endpoints(): void
    {
        Sanctum::actingAs($this->customer());

        $this->postJson('/api/v1/admin/telegram/test')->assertForbidden();
        $this->postJson('/api/v1/admin/telegram/webhook')->assertForbidden();
    }
}

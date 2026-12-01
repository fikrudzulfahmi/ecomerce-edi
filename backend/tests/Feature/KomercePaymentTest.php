<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Address;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Models\WebhookLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class KomercePaymentTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = 'https://api-sandbox.collaborator.komerce.id/user';

    private const SECRET = 'komerce-callback-secret';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'komerce.base_url' => self::BASE,
            'komerce.api_key' => 'KOMERCE-TEST-KEY',
            'komerce.callback_api_key' => self::SECRET,
            'komerce.callback_url' => 'https://api-store.test/api/v1/webhooks/komerce',
            'komerce.expiry_seconds' => 7200,
            'komerce.default_channel' => 'QRIS',
        ]);
    }

    private function verifiedUser(): User
    {
        return User::factory()->create(['email_verified_at' => now()]);
    }

    private function addressFor(User $user): Address
    {
        return $user->addresses()->create([
            'recipient' => 'Budi',
            'phone' => '0812',
            'province' => 'Jatim',
            'city' => 'Surabaya',
            'district' => 'Gubeng',
            'postal_code' => '60281',
            'detail' => 'Jl. Raya 1',
            'is_default' => true,
        ]);
    }

    private function fakeMethods(): void
    {
        Http::fake([
            self::BASE.'/api/v1/user/methods' => Http::response([
                'meta' => ['message' => 'success get payment methods', 'code' => 200, 'status' => 'success'],
                'data' => [
                    [
                        'payment_type' => 'qris',
                        'display_name' => 'QRIS',
                        'bank_code' => null,
                        'logo_url' => 'https://cdn.komerce.id/qris.png',
                        'min_amount' => 1000,
                        'max_amount' => 10_000_000,
                    ],
                    [
                        'payment_type' => 'bank_transfer',
                        'display_name' => 'BCA Virtual Account',
                        'bank_code' => 'BCA',
                        'logo_url' => 'https://cdn.komerce.id/bca.png',
                        'min_amount' => 10_000,
                        'max_amount' => 50_000_000,
                    ],
                ],
            ]),
        ]);
    }

    /**
     * Checkout online lewat Komerce dan kembalikan order yang dibuat.
     */
    private function checkoutViaKomerce(string $channel, array $createData): Order
    {
        Http::fake([
            self::BASE.'/api/v1/user/methods' => Http::response([
                'meta' => ['message' => 'success get payment methods', 'code' => 200, 'status' => 'success'],
                'data' => [
                    ['payment_type' => 'qris', 'display_name' => 'QRIS', 'bank_code' => null, 'min_amount' => 1000, 'max_amount' => 10_000_000],
                    ['payment_type' => 'bank_transfer', 'display_name' => 'BCA Virtual Account', 'bank_code' => 'BCA', 'min_amount' => 10_000, 'max_amount' => 50_000_000],
                ],
            ]),
            self::BASE.'/api/v1/user/payment/create' => Http::response([
                'meta' => ['message' => 'success create payment', 'code' => 200, 'status' => 'success'],
                'data' => $createData,
            ]),
        ]);

        $user = $this->verifiedUser();
        Sanctum::actingAs($user);

        $product = Product::factory()->create(['stock' => 10, 'price' => 50_000, 'weight_gram' => 500]);
        $address = $this->addressFor($user);

        $this->postJson('/api/v1/cart/items', ['product_id' => $product->id, 'qty' => 2]);

        $this->postJson('/api/v1/checkout', [
            'address_id' => $address->id,
            'payment_method' => 'online',
            'payment_gateway' => 'komerce',
            'payment_channel' => $channel,
            'courier' => 'JNE',
            'service' => 'REG',
        ])->assertCreated();

        return Order::query()->latest('id')->with('payment')->firstOrFail();
    }

    public function test_payment_methods_endpoint_lists_komerce_channels(): void
    {
        $this->fakeMethods();

        $this->getJson('/api/v1/payment-methods')
            ->assertOk()
            ->assertJsonPath('gateways.komerce.enabled', true)
            ->assertJsonPath('data.0.code', 'QRIS')
            ->assertJsonPath('data.1.code', 'BCA')
            ->assertJsonPath('data.1.min_amount', 10_000);
    }

    public function test_checkout_with_bca_channel_stores_va_number(): void
    {
        $order = $this->checkoutViaKomerce('BCA', [
            'payment_id' => 'KPAY-2404/KM/2026',
            'va_number' => '1234567890123456',
            'bank_name' => 'BCA',
            'payment_url' => null,
        ]);

        $this->assertSame('komerce', $order->payment_gateway);
        $this->assertSame('BCA', $order->payment_channel);
        $this->assertSame('komerce', $order->payment?->provider);
        $this->assertSame('KPAY-2404/KM/2026', $order->payment?->external_ref);
        $this->assertSame('1234567890123456', $order->payment?->raw_payload['va_number']);

        Http::assertSent(fn (HttpRequest $request): bool => $request->url() === self::BASE.'/api/v1/user/payment/create'
            && $request['payment_type'] === 'bank_transfer'
            && $request['channel_code'] === 'BCA'
            && $request['callback_api_key'] === self::SECRET
            && (int) $request['amount'] === (int) $order->total);
    }

    public function test_checkout_with_qris_channel_stores_qr_string(): void
    {
        $order = $this->checkoutViaKomerce('QRIS', [
            'payment_id' => 'KPAY-QRIS-0001',
            'qr_string' => '00020101021226650014ID.CO.QRIS.WWW',
            'payment_url' => 'https://payment.komerce.id/checkout/KPAY-QRIS-0001',
        ]);

        $this->assertSame('QRIS', $order->payment_channel);
        $this->assertSame('00020101021226650014ID.CO.QRIS.WWW', $order->payment?->raw_payload['qr_string']);
        $this->assertSame('https://payment.komerce.id/checkout/KPAY-QRIS-0001', $order->payment?->raw_payload['url']);

        Http::assertSent(fn (HttpRequest $request): bool => str_ends_with($request->url(), '/payment/create')
            && $request['payment_type'] === 'qris'
            && ! isset($request['channel_code']));
    }

    public function test_unknown_channel_is_rejected(): void
    {
        $this->fakeMethods();

        $user = $this->verifiedUser();
        Sanctum::actingAs($user);

        $product = Product::factory()->create(['stock' => 5, 'price' => 50_000, 'weight_gram' => 500]);
        $address = $this->addressFor($user);

        $this->postJson('/api/v1/cart/items', ['product_id' => $product->id, 'qty' => 2]);

        $this->postJson('/api/v1/checkout', [
            'address_id' => $address->id,
            'payment_method' => 'online',
            'payment_gateway' => 'komerce',
            'payment_channel' => 'BANK_PALSU',
            'courier' => 'JNE',
            'service' => 'REG',
        ])->assertStatus(422);

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_valid_callback_marks_order_paid(): void
    {
        $order = $this->checkoutViaKomerce('BCA', [
            'payment_id' => 'KPAY-2404/KM/2026',
            'va_number' => '1234567890123456',
        ]);

        Http::fake([
            self::BASE.'/api/v1/user/payment/status/*' => Http::response([
                'meta' => ['message' => 'success get payment status', 'code' => 200, 'status' => 'success'],
                'data' => ['payment_id' => 'KPAY-2404/KM/2026', 'status' => 'PAID', 'paid_at' => now()->toDateTimeString()],
            ]),
        ]);

        $this->sendCallback($order, [
            'order_id' => $order->code,
            'payment_id' => 'KPAY-2404/KM/2026',
            'status' => 'PAID',
            'amount' => (int) $order->total,
        ])->assertOk();

        $order->refresh();
        $this->assertSame(OrderStatus::Paid, $order->status);
        $this->assertSame('paid', $order->payment?->status);
        $this->assertSame('KPAY-2404/KM/2026', $order->payment?->raw_payload['trx_id']);

        $log = WebhookLog::query()->where('provider', 'komerce')->latest('id')->firstOrFail();
        $this->assertTrue((bool) $log->signature_valid);
        $this->assertNotNull($log->processed_at);
    }

    public function test_callback_with_wrong_signature_is_rejected(): void
    {
        $order = $this->checkoutViaKomerce('BCA', ['payment_id' => 'KPAY-2404/KM/2026', 'va_number' => '123']);

        $this->sendCallback($order, [
            'order_id' => $order->code,
            'payment_id' => 'KPAY-2404/KM/2026',
            'status' => 'PAID',
            'amount' => (int) $order->total,
        ], 'deadbeef')->assertStatus(401);

        $this->assertSame(OrderStatus::PendingPayment, $order->refresh()->status);

        $log = WebhookLog::query()->where('provider', 'komerce')->latest('id')->firstOrFail();
        $this->assertFalse((bool) $log->signature_valid);
    }

    public function test_sync_marks_order_paid_from_status_api(): void
    {
        $order = $this->checkoutViaKomerce('QRIS', [
            'payment_id' => 'KPAY-QRIS-0001',
            'qr_string' => '0002010102122665',
        ]);

        Http::fake([
            self::BASE.'/api/v1/user/payment/status/*' => Http::response([
                'meta' => ['message' => 'success get payment status', 'code' => 200, 'status' => 'success'],
                'data' => ['payment_id' => 'KPAY-QRIS-0001', 'status' => 'PAID'],
            ]),
        ]);

        $this->postJson("/api/v1/orders/{$order->code}/payment/sync")->assertOk();

        $this->assertSame(OrderStatus::Paid, $order->refresh()->status);
    }

    private function sendCallback(Order $order, array $payload, ?string $signature = null): TestResponse
    {
        $raw = json_encode($payload, JSON_UNESCAPED_SLASHES);
        $signature ??= hash_hmac('sha256', (string) $raw, self::SECRET);

        return $this->call(
            'POST',
            '/api/v1/webhooks/komerce',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_X_CALLBACK_API_KEY' => $signature],
            $raw,
        );
    }
}

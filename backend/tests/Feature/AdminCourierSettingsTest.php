<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Setting;
use App\Models\User;
use App\Services\Shipping\MengantarClient;
use App\Services\Shipping\MengantarProvider;
use App\Services\Shipping\ShippingDestination;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminCourierSettingsTest extends TestCase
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

    public function test_admin_settings_returns_available_and_enabled_couriers_by_default(): void
    {
        config()->set('mengantar.couriers', ['JNE', 'SiCepat', 'JT']);
        Sanctum::actingAs($this->admin());

        $this->getJson('/api/v1/admin/settings')
            ->assertOk()
            ->assertJsonPath('data.enabled_couriers', ['JNE', 'SiCepat', 'JT'])
            ->assertJsonCount(3, 'data.available_couriers')
            ->assertJsonPath('data.available_couriers.0.code', 'JNE')
            ->assertJsonPath('data.available_couriers.0.name', 'JNE Express');
    }

    public function test_admin_can_update_enabled_couriers_and_persist(): void
    {
        config()->set('mengantar.couriers', ['JNE', 'SiCepat', 'JT', 'Sap']);
        Sanctum::actingAs($this->admin());

        $this->putJson('/api/v1/admin/settings', [
            'enabled_couriers' => ['JNE', 'JT'],
        ])
            ->assertOk()
            ->assertJsonPath('data.enabled_couriers', ['JNE', 'JT']);

        $this->getJson('/api/v1/admin/settings')
            ->assertOk()
            ->assertJsonPath('data.enabled_couriers', ['JNE', 'JT']);
    }

    public function test_courier_validation_rejects_empty_or_invalid_codes(): void
    {
        config()->set('mengantar.couriers', ['JNE', 'JT']);
        Sanctum::actingAs($this->admin());

        $this->putJson('/api/v1/admin/settings', ['enabled_couriers' => []])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['enabled_couriers']);

        $this->putJson('/api/v1/admin/settings', ['enabled_couriers' => ['UNKNOWN_COURIER']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['enabled_couriers.0']);
    }

    public function test_mengantar_provider_respects_enabled_couriers_setting(): void
    {
        config()->set('mengantar.couriers', ['JNE', 'SiCepat', 'Sap']);
        Setting::set('enabled_couriers', json_encode(['Sap']));

        Http::preventStrayRequests();
        Http::fake(function ($request) {
            $url = $request->url();

            if (str_contains($url, '/address/search')) {
                return Http::response([
                    'success' => true,
                    'data' => [[
                        '_id' => 'dest-1',
                        'PROVINCE_NAME' => 'JAWA TIMUR',
                        'CITY_NAME' => 'SURABAYA',
                        'DISTRICT_NAME' => 'GUBENG',
                    ]],
                ]);
            }

            if (str_contains($url, '/order/estimate')) {
                return Http::response([
                    'success' => true,
                    'data' => [
                        'JNE' => ['price' => 12000, 'estimatedDate' => '2-4 hari'],
                        'SiCepat' => ['price' => 11000, 'estimatedDate' => '2-3 hari'],
                        'Sap' => ['price' => 10000, 'estimatedDate' => '3-5 hari'],
                    ],
                ]);
            }

            if (str_ends_with($url, '/address')) {
                return Http::response([
                    'success' => true,
                    'data' => [['_id' => 'addr-1', 'PICKUP_AUTOFILL' => 'origin-1']],
                ]);
            }

            return Http::response(['success' => false], 500);
        });

        $provider = new MengantarProvider(new MengantarClient('https://app.mengantar.com', 'key'));
        $options = $provider->getOptions(
            new ShippingDestination('Jawa Timur', 'Surabaya', 'Gubeng', '60281'),
            500,
        );

        $this->assertCount(1, $options);
        $this->assertSame('Sap', $options[0]->courier);
        $this->assertSame(10000, $options[0]->cost);
    }

    public function test_non_admin_cannot_update_courier_settings(): void
    {
        Sanctum::actingAs($this->customer());

        $this->putJson('/api/v1/admin/settings', ['enabled_couriers' => ['JNE']])
            ->assertForbidden();
    }
}

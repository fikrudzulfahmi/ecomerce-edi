<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StoreProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_endpoint_mengembalikan_default_tanpa_setting(): void
    {
        $this->getJson('/api/v1/store-profile')
            ->assertOk()
            ->assertJsonPath('data.name', "Edi's Journal Store")
            ->assertJsonPath('data.refund_days', 7)
            ->assertJsonPath('data.email', '');
    }

    public function test_profil_mengikuti_setting_yang_disimpan_admin(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => Role::Admin, 'email_verified_at' => now()]));

        $this->putJson('/api/v1/admin/settings', [
            'store_email' => 'cs@edisjournal.my.id',
            'store_phone' => '+62 812 3456 7890',
            'store_address' => "Jl. Contoh No. 1\nBlitar, Jawa Timur 66111",
            'store_refund_days' => 14,
        ])->assertOk()->assertJsonPath('data.store_refund_days', 14);

        $this->getJson('/api/v1/store-profile')
            ->assertOk()
            ->assertJsonPath('data.email', 'cs@edisjournal.my.id')
            ->assertJsonPath('data.phone', '+62 812 3456 7890')
            ->assertJsonPath('data.refund_days', 14);
    }

    public function test_update_setting_sebagian_tidak_menghapus_handling_fee(): void
    {
        Setting::set('handling_fee', 2500);
        Sanctum::actingAs(User::factory()->create(['role' => Role::Admin, 'email_verified_at' => now()]));

        $this->putJson('/api/v1/admin/settings', ['store_name' => 'Toko Baru'])
            ->assertOk()
            ->assertJsonPath('data.store_name', 'Toko Baru')
            ->assertJsonPath('data.handling_fee', 2500);
    }

    public function test_email_tidak_valid_ditolak(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => Role::Admin, 'email_verified_at' => now()]));

        $this->putJson('/api/v1/admin/settings', ['store_email' => 'bukan-email'])
            ->assertStatus(422);
    }
}

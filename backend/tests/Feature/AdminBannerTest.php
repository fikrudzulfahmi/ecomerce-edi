<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminBannerTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => Role::Admin, 'email_verified_at' => now()]);
    }

    public function test_admin_can_create_and_update_banner_with_formatted_multiline_subtitle(): void
    {
        Sanctum::actingAs($this->admin());

        $longSubtitle = "**Diskon Akhir Tahun** hingga *50%*!\n"
            ."Gunakan kode promo `PROMO50` saat checkout untuk __potongan langsung__.\n"
            .trim(str_repeat('Berlaku untuk seluruh buku pilihan di toko kami. ', 6));

        $this->assertGreaterThan(300, strlen($longSubtitle));

        $create = $this->postJson('/api/v1/admin/banners', [
            'title' => 'Promo Spesial',
            'subtitle' => $longSubtitle,
            'image' => 'https://api-store.example.test/storage/products/banner-1.webp',
            'link' => '/products',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $create->assertCreated()
            ->assertJsonPath('data.title', 'Promo Spesial')
            ->assertJsonPath('data.subtitle', $longSubtitle)
            ->assertJsonPath('data.image', 'https://api-store.example.test/storage/products/banner-1.webp');

        $bannerId = (int) $create->json('data.id');

        $updatedSubtitle = "Promo baru!\nSalin kode `HEMAT20` sekarang.";
        $this->putJson("/api/v1/admin/banners/{$bannerId}", [
            'subtitle' => $updatedSubtitle,
        ])
            ->assertOk()
            ->assertJsonPath('data.subtitle', $updatedSubtitle);

        $this->getJson('/api/v1/banners')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.subtitle', $updatedSubtitle);
    }
}

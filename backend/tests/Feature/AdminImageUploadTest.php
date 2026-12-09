<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Category;
use App\Models\User;
use App\Services\Image\ImageCompressionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminImageUploadTest extends TestCase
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

    public function test_guest_and_non_admin_cannot_upload_product_images(): void
    {
        $file = UploadedFile::fake()->image('cover.png', 400, 400);

        $this->postJson('/api/v1/admin/images', ['image' => $file])->assertUnauthorized();

        Sanctum::actingAs($this->customer());
        $this->postJson('/api/v1/admin/images', ['image' => $file])->assertForbidden();
    }

    public function test_admin_can_upload_product_image_and_use_url_for_product(): void
    {
        Storage::fake('public');
        Sanctum::actingAs($this->admin());
        $category = Category::factory()->create();

        $file = UploadedFile::fake()->image('cover.jpg', 800, 1000);

        $response = $this->postJson('/api/v1/admin/images', ['image' => $file]);

        $response->assertCreated()
            ->assertJsonStructure(['url', 'path', 'size', 'mime', 'width', 'height']);

        $path = (string) $response->json('path');
        $url = (string) $response->json('url');
        $size = (int) $response->json('size');

        $this->assertLessThanOrEqual(ImageCompressionService::MAX_BYTES, $size);
        Storage::disk('public')->assertExists($path);

        $this->postJson('/api/v1/admin/products', [
            'name' => 'Buku Uji Gambar',
            'category_id' => $category->id,
            'type' => 'book',
            'price' => 75000,
            'stock' => 5,
            'images' => [$url],
        ])
            ->assertCreated()
            ->assertJsonPath('data.images.0', $url);
    }

    public function test_large_noisy_image_is_compressed_under_500kb_and_resized(): void
    {
        if (! extension_loaded('gd')) {
            $this->markTestSkipped('GD extension required.');
        }

        Storage::fake('public');
        Sanctum::actingAs($this->admin());

        $width = 2000;
        $height = 1500;
        $im = imagecreatetruecolor($width, $height);
        $this->assertNotFalse($im);

        $tempPath = tempnam(sys_get_temp_dir(), 'img_test_').'.png';
        try {
            // Paint pseudo-random blocks/lines so PNG size easily exceeds 500 KB
            for ($y = 0; $y < $height; $y += 4) {
                for ($x = 0; $x < $width; $x += 4) {
                    $color = imagecolorallocate($im, ($x * 37 + $y) % 256, ($y * 53 + $x) % 256, (($x ^ $y) * 19) % 256);
                    imagefilledrectangle($im, $x, $y, $x + 3, $y + 3, $color);
                }
            }
            imagepng($im, $tempPath, 0);
        } finally {
            imagedestroy($im);
        }

        $this->assertGreaterThan(ImageCompressionService::MAX_BYTES, filesize($tempPath));

        try {
            $uploaded = new UploadedFile($tempPath, 'noisy-photo.png', 'image/png', null, true);

            $response = $this->postJson('/api/v1/admin/images', ['image' => $uploaded]);
            $response->assertCreated();

            $size = (int) $response->json('size');
            $outWidth = (int) $response->json('width');
            $outHeight = (int) $response->json('height');
            $path = (string) $response->json('path');

            $this->assertLessThanOrEqual(ImageCompressionService::MAX_BYTES, $size);
            $this->assertLessThanOrEqual(ImageCompressionService::INITIAL_MAX_DIMENSION, max($outWidth, $outHeight));
            Storage::disk('public')->assertExists($path);
            $this->assertSame($size, strlen((string) Storage::disk('public')->get($path)));
        } finally {
            @unlink($tempPath);
        }
    }

    public function test_non_image_upload_is_rejected(): void
    {
        Sanctum::actingAs($this->admin());

        $file = UploadedFile::fake()->create('document.pdf', 100, 'application/pdf');

        $this->postJson('/api/v1/admin/images', ['image' => $file])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['image']);
    }

    public function test_public_product_image_route_serves_stored_file(): void
    {
        Storage::fake('public');
        Sanctum::actingAs($this->admin());

        $file = UploadedFile::fake()->image('sample.png', 500, 500);
        $upload = $this->postJson('/api/v1/admin/images', ['image' => $file])->assertCreated();

        $path = (string) $upload->json('path');
        $filename = basename($path);

        $this->get('/storage/products/'.$filename)
            ->assertOk();
    }

    public function test_admin_can_fetch_uploaded_image_via_admin_endpoint(): void
    {
        Storage::fake('public');
        Sanctum::actingAs($this->admin());

        $file = UploadedFile::fake()->image('sample.png', 500, 500);
        $upload = $this->postJson('/api/v1/admin/images', ['image' => $file])->assertCreated();
        $filename = basename((string) $upload->json('path'));

        $this->get('/api/v1/admin/images/'.$filename)->assertOk();
        $this->get('/api/v1/admin/images/missing-file.webp')->assertNotFound();

        Sanctum::actingAs($this->customer());
        $this->getJson('/api/v1/admin/images/'.$filename)->assertForbidden();
    }
}

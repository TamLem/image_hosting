<?php

namespace Tests\Feature;

use App\Models\Variant;
use Database\Seeders\VariantSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminVariantTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_variant(): void
    {
        $this->actingAsAdmin()
            ->post('/admin/variants', [
                'name' => 'avatar-thumb',
                'width' => 120,
                'height' => 120,
                'fit' => 'cover',
                'crop_position' => 'center',
                'webp_quality' => 80,
                'jpeg_quality' => 82,
                'png_compression' => 6,
                'display_order' => 20,
                'enabled' => '1',
                'preserve_transparency' => '1',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('variants', [
            'name' => 'avatar-thumb',
            'width' => 120,
            'height' => 120,
            'enabled' => true,
        ]);
    }

    public function test_admin_can_update_variant(): void
    {
        $this->seed(VariantSeeder::class);
        $variant = Variant::query()->where('name', 'pd')->firstOrFail();

        $this->actingAsAdmin()
            ->put('/admin/variants/'.$variant->id, [
                'name' => 'pd',
                'width' => 640,
                'height' => 480,
                'fit' => 'contain',
                'crop_position' => 'center',
                'webp_quality' => 75,
                'jpeg_quality' => 76,
                'png_compression' => 7,
                'display_order' => 1,
            ])
            ->assertRedirect('/admin/variants/'.$variant->id.'/edit');

        $variant->refresh();

        $this->assertSame(640, $variant->width);
        $this->assertSame('contain', $variant->fit->value);
        $this->assertFalse($variant->enabled);
    }

    public function test_admin_variant_validation_errors_are_returned(): void
    {
        $this->actingAsAdmin()
            ->from('/admin/variants/create')
            ->post('/admin/variants', [
                'name' => '../bad',
                'width' => 0,
                'height' => 120,
                'fit' => 'cover',
                'crop_position' => 'center',
                'webp_quality' => 80,
                'jpeg_quality' => 82,
                'png_compression' => 6,
                'display_order' => 0,
            ])
            ->assertRedirect('/admin/variants/create')
            ->assertSessionHasErrors(['name', 'width']);
    }

    private function actingAsAdmin(): self
    {
        return $this->withSession(['image_admin_authenticated' => true]);
    }
}

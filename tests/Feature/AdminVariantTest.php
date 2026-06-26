<?php

namespace Tests\Feature;

use App\Enums\MediaAssetStatus;
use App\Models\MediaAsset;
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
                'display_order' => 0,
            ])
            ->assertRedirect('/admin/variants/create')
            ->assertSessionHasErrors(['name', 'width']);
    }

    public function test_admin_can_retire_and_restore_variant(): void
    {
        $this->seed(VariantSeeder::class);
        $variant = Variant::query()->where('name', 'pd')->firstOrFail();

        $this->actingAsAdmin()
            ->patch('/admin/variants/'.$variant->id.'/retire')
            ->assertRedirect('/admin/variants');

        $variant->refresh();

        $this->assertFalse($variant->enabled);
        $this->assertNotNull($variant->retired_at);

        $this->actingAsAdmin()
            ->patch('/admin/variants/'.$variant->id.'/restore')
            ->assertRedirect('/admin/variants');

        $this->assertNull($variant->refresh()->retired_at);
    }

    public function test_admin_can_delete_unused_variant(): void
    {
        $variant = Variant::query()->create([
            'name' => 'unused',
            'width' => 100,
            'height' => 100,
            'fit' => 'cover',
            'crop_position' => 'center',
            'webp_quality' => 80,
        ]);

        $this->actingAsAdmin()
            ->delete('/admin/variants/'.$variant->id)
            ->assertRedirect('/admin/variants');

        $this->assertDatabaseMissing('variants', ['id' => $variant->id]);
    }

    public function test_admin_cannot_delete_referenced_variant(): void
    {
        $this->seed(VariantSeeder::class);
        $variant = Variant::query()->where('name', 'pd')->firstOrFail();

        MediaAsset::query()->create([
            'owner_user_id' => 'user-1',
            'variant_snapshot' => [['name' => 'pd']],
            'status' => MediaAssetStatus::Pending,
        ]);

        $this->actingAsAdmin()
            ->delete('/admin/variants/'.$variant->id)
            ->assertStatus(409);

        $this->assertDatabaseHas('variants', ['id' => $variant->id]);
    }
}

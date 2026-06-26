<?php

namespace Tests\Feature;

use App\Enums\MediaAssetStatus;
use App\Models\MediaAsset;
use App\Models\MediaAssetVariant;
use Database\Seeders\VariantSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminAssetTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_browse_and_filter_assets(): void
    {
        MediaAsset::query()->create([
            'owner_user_id' => 'user-1',
            'variant_snapshot' => [],
            'status' => MediaAssetStatus::Ready,
        ]);
        MediaAsset::query()->create([
            'owner_user_id' => 'user-2',
            'variant_snapshot' => [],
            'status' => MediaAssetStatus::Failed,
            'failure_code' => 'bad_image',
        ]);

        $this->actingAsAdmin()
            ->get('/admin/assets?owner_user_id=user-1&status=ready')
            ->assertOk()
            ->assertSee('user-1')
            ->assertDontSee('user-2');
    }

    public function test_admin_can_browse_assets_in_gallery_view(): void
    {
        $asset = MediaAsset::query()->create([
            'owner_user_id' => 'user-1',
            'variant_snapshot' => [],
            'status' => MediaAssetStatus::Ready,
        ]);

        MediaAssetVariant::query()->create([
            'asset_id' => $asset->id,
            'variant_name' => 'pdt',
            'format' => 'webp',
            'width' => 100,
            'height' => 100,
            'bytes' => 90,
            'checksum' => str_repeat('b', 64),
            'storage_path' => $asset->id.'/pdt.webp',
            'public_url_path' => '/storage/images/assets/'.$asset->id.'/pdt.webp',
        ]);

        $this->actingAsAdmin()
            ->get('/admin/assets?view=gallery')
            ->assertOk()
            ->assertSee('gallery-card')
            ->assertSee('/storage/images/assets/'.$asset->id.'/pdt.webp');
    }

    public function test_admin_can_view_and_delete_asset(): void
    {
        $asset = MediaAsset::query()->create([
            'owner_user_id' => 'user-1',
            'variant_snapshot' => [['name' => 'thumb']],
            'status' => MediaAssetStatus::Ready,
            'detected_media_type' => 'image/jpeg',
            'source_width' => 100,
            'source_height' => 80,
            'source_bytes' => 123,
            'source_checksum' => str_repeat('a', 64),
            'ready_at' => now(),
        ]);

        MediaAssetVariant::query()->create([
            'asset_id' => $asset->id,
            'variant_name' => 'thumb',
            'format' => 'webp',
            'width' => 100,
            'height' => 80,
            'bytes' => 90,
            'checksum' => str_repeat('b', 64),
            'storage_path' => $asset->id.'/thumb.webp',
            'public_url_path' => '/storage/images/assets/'.$asset->id.'/thumb.webp',
        ]);

        $this->actingAsAdmin()
            ->get('/admin/assets/'.$asset->id)
            ->assertOk()
            ->assertSee('img:'.strtoupper($asset->id))
            ->assertSee('thumb');

        $this->actingAsAdmin()
            ->delete('/admin/assets/'.$asset->id)
            ->assertRedirect('/admin/assets/'.$asset->id);

        $this->assertSame(MediaAssetStatus::Deleted, $asset->refresh()->status);
    }

    public function test_admin_can_upload_and_process_asset(): void
    {
        Storage::fake('image_sources');
        Storage::fake('image_temp');
        Storage::fake('image_public');
        $this->seed(VariantSeeder::class);

        $this->actingAsAdmin()
            ->post('/admin/uploads', [
                'owner_user_id' => 'user-1',
                'image' => UploadedFile::fake()->image('sample.jpg', 800, 600),
            ])
            ->assertRedirect();

        $asset = MediaAsset::query()->firstOrFail();

        $this->assertSame(MediaAssetStatus::Ready, $asset->status);
        $this->assertSame('user-1', $asset->owner_user_id);
        $this->assertDatabaseCount('media_asset_variants', 18);
    }
}

<?php

namespace Tests\Feature;

use App\Enums\MediaAssetStatus;
use App\Models\MediaAsset;
use App\Models\MediaAssetVariant;
use App\Services\Media\AssetStoragePath;
use App\Services\Media\ImageProcessor;
use Database\Seeders\VariantSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
            'detected_media_type' => 'image/jpeg',
            'source_width' => 100,
            'source_height' => 80,
            'source_bytes' => 1536,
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
            ->assertSee('1.5 KB')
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
            ->assertSee('/images/assets/'.$asset->id.'/pdt.webp');
    }

    public function test_admin_gallery_uses_canonical_source_preview_before_variants_are_generated(): void
    {
        $asset = MediaAsset::query()->create([
            'owner_user_id' => 'user-1',
            'variant_snapshot' => [],
            'status' => MediaAssetStatus::Uploaded,
            'source_storage_path' => AssetStoragePath::publicOriginal('01JNXQZJ9Z6K6GQJ31C6BVPG1M'),
        ]);

        $this->actingAsAdmin()
            ->get('/admin/assets?view=gallery')
            ->assertOk()
            ->assertSee('gallery-card')
            ->assertSee('/storage/images/assets/01JNXQZJ9Z6K6GQJ31C6BVPG1M/source.webp');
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
            'source_bytes' => 2048,
            'source_checksum' => str_repeat('a', 64),
            'ready_at' => now(),
        ]);

        MediaAssetVariant::query()->create([
            'asset_id' => $asset->id,
            'variant_name' => 'thumb',
            'width' => 100,
            'height' => 80,
            'bytes' => 1536,
            'checksum' => str_repeat('b', 64),
            'storage_path' => $asset->id.'/thumb.webp',
            'public_url_path' => '/storage/images/assets/'.$asset->id.'/thumb.webp',
        ]);

        $this->actingAsAdmin()
            ->get('/admin/assets/'.$asset->id)
            ->assertOk()
            ->assertSee('img:'.strtoupper($asset->id))
            ->assertSee('thumb')
            ->assertSee('2.0 KB')
            ->assertSee('1.5 KB');

        $this->actingAsAdmin()
            ->delete('/admin/assets/'.$asset->id)
            ->assertRedirect('/admin/assets/'.$asset->id);

        $this->assertSame(MediaAssetStatus::Deleted, $asset->refresh()->status);
    }

    public function test_admin_can_restore_deleted_asset_with_source(): void
    {
        $asset = MediaAsset::query()->create([
            'owner_user_id' => 'user-1',
            'variant_snapshot' => [['name' => 'thumb']],
            'status' => MediaAssetStatus::Deleted,
            'deleted_at' => now(),
            'ready_at' => now()->subMinute(),
            'source_storage_path' => AssetStoragePath::publicOriginal('01JNXQZJ9Z6K6GQJ31C6BVPG1M'),
        ]);

        $this->actingAsAdmin()
            ->post('/admin/assets/'.$asset->id.'/restore')
            ->assertRedirect('/admin/assets/'.$asset->id);

        $asset->refresh();

        $this->assertSame(MediaAssetStatus::Ready, $asset->status);
        $this->assertNull($asset->deleted_at);
    }

    public function test_admin_can_retry_failed_asset_with_stored_source(): void
    {
        Storage::fake('image_sources');
        Storage::fake('image_temp');
        Storage::fake('image_public');

        $canonical = app(ImageProcessor::class)->canonical($this->jpegBytes());

        $asset = MediaAsset::query()->create([
            'owner_user_id' => 'user-1',
            'variant_snapshot' => [$this->variantSnapshot('pd')],
            'status' => MediaAssetStatus::Failed,
            'detected_media_type' => 'image/webp',
            'source_width' => $canonical->width,
            'source_height' => $canonical->height,
            'source_bytes' => strlen($canonical->bytes),
            'source_checksum' => hash('sha256', $canonical->bytes),
            'source_storage_path' => AssetStoragePath::publicOriginal('01JNXQZJ9Z6K6GQJ31C6BVPG1M'),
            'failure_code' => 'processing_failed',
            'failure_detail' => 'Previous processing failed.',
        ]);

        Storage::disk('image_public')->put($asset->source_storage_path, $canonical->bytes);

        $this->actingAsAdmin()
            ->post('/admin/assets/'.$asset->id.'/retry')
            ->assertRedirect('/admin/assets/'.$asset->id);

        $asset->refresh();

        $this->assertSame(MediaAssetStatus::Ready, $asset->status);
        $this->assertNull($asset->failure_code);
        $this->assertNull($asset->failure_detail);
        $this->assertDatabaseCount('media_asset_variants', 1);
        Storage::disk('image_public')->assertExists(AssetStoragePath::publicVariant($asset->id, 'pd'));
    }

    public function test_admin_can_generate_one_variant_for_ready_asset(): void
    {
        Storage::fake('image_temp');
        Storage::fake('image_public');

        $canonical = app(ImageProcessor::class)->canonical($this->jpegBytes());

        $asset = MediaAsset::query()->create([
            'owner_user_id' => 'user-1',
            'variant_snapshot' => [$this->variantSnapshot('pd')],
            'status' => MediaAssetStatus::Ready,
            'detected_media_type' => 'image/webp',
            'source_width' => $canonical->width,
            'source_height' => $canonical->height,
            'source_bytes' => strlen($canonical->bytes),
            'source_checksum' => hash('sha256', $canonical->bytes),
            'source_storage_path' => AssetStoragePath::publicOriginal('01JNXQZJ9Z6K6GQJ31C6BVPG1M'),
        ]);

        Storage::disk('image_public')->put($asset->source_storage_path, $canonical->bytes);

        $this->actingAsAdmin()
            ->post('/admin/assets/'.$asset->id.'/variants/pd')
            ->assertRedirect('/admin/assets/'.$asset->id);

        $this->assertDatabaseCount('media_asset_variants', 1);
        Storage::disk('image_public')->assertExists(AssetStoragePath::publicVariant($asset->id, 'pd'));
    }

    public function test_admin_retry_rejects_failed_asset_without_stored_source(): void
    {
        $asset = MediaAsset::query()->create([
            'owner_user_id' => 'user-1',
            'variant_snapshot' => [$this->variantSnapshot('pd')],
            'status' => MediaAssetStatus::Failed,
            'failure_code' => 'decode_failed',
            'failure_detail' => 'Bad image.',
        ]);

        $this->actingAsAdmin()
            ->post('/admin/assets/'.$asset->id.'/retry')
            ->assertStatus(409);

        $this->assertSame(MediaAssetStatus::Failed, $asset->refresh()->status);
    }

    public function test_admin_can_create_intent_and_upload_with_direct_raw_put(): void
    {
        Storage::fake('image_sources');
        Storage::fake('image_temp');
        Storage::fake('image_public');
        $this->seed(VariantSeeder::class);

        $bytes = $this->jpegBytes();

        $intent = $this->actingAsAdmin()
            ->postJson('/admin/uploads', [
                'owner_user_id' => 'user-1',
                'declared_filename' => 'sample.jpg',
                'declared_media_type' => 'image/jpeg',
                'declared_bytes' => strlen($bytes),
            ])
            ->assertCreated()
            ->assertJsonStructure(['assetId', 'uploadUrl', 'uploadToken', 'showUrl']);

        $this
            ->call(
                'PUT',
                '/api/media/uploads/'.$intent->json('assetId').'/content',
                [],
                [],
                [],
                [
                    'CONTENT_TYPE' => 'image/jpeg',
                    'HTTP_AUTHORIZATION' => 'Bearer '.$intent->json('uploadToken'),
                ],
                $bytes,
            )
            ->assertOk();

        $asset = MediaAsset::query()->firstOrFail();

        $this->assertSame(MediaAssetStatus::Ready, $asset->status);
        $this->assertSame('user-1', $asset->owner_user_id);
        $this->assertDatabaseCount('media_asset_variants', 0);
        Storage::disk('image_public')->assertExists(AssetStoragePath::publicOriginal($asset->id));
    }

    private function jpegBytes(): string
    {
        $image = imagecreatetruecolor(800, 600);
        $background = imagecolorallocate($image, 220, 40, 40);
        imagefill($image, 0, 0, $background);

        ob_start();
        imagejpeg($image, null, 90);
        $bytes = (string) ob_get_clean();

        imagedestroy($image);

        return $bytes;
    }

    /**
     * @return array<string, mixed>
     */
    private function variantSnapshot(string $name): array
    {
        return [
            'name' => $name,
            'width' => 400,
            'height' => 400,
            'fit' => 'cover',
            'crop_position' => 'center',
            'allow_upscale' => false,
            'webp_quality' => 82,
            'preserve_transparency' => true,
        ];
    }
}

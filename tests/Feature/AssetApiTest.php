<?php

namespace Tests\Feature;

use App\Enums\MediaAssetStatus;
use App\Models\MediaAsset;
use App\Services\Media\AssetReference;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AssetApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_service_can_fetch_ready_asset_delivery_metadata(): void
    {
        config([
            'image_service.service_api.bearer_token' => 'test-service-token',
            'filesystems.disks.image_public.url' => 'https://images.example.test/assets',
        ]);

        $asset = $this->readyAsset();

        $this
            ->withToken('test-service-token')
            ->getJson('/api/media/assets/'.$asset->id)
            ->assertOk()
            ->assertJsonPath('assetId', $asset->id)
            ->assertJsonPath('assetReference', AssetReference::image($asset->id)->canonical())
            ->assertJsonPath('ownerUserId', 'user-1')
            ->assertJsonPath('status', 'ready')
            ->assertJsonPath('source.mediaType', 'image/jpeg')
            ->assertJsonPath('variants.0.name', 'pd')
            ->assertJsonPath('variants.0.format', 'webp')
            ->assertJsonPath('variants.0.path', strtoupper($asset->id).'/pd.webp')
            ->assertJsonPath('variants.0.url', 'https://images.example.test/assets/'.strtoupper($asset->id).'/pd.webp')
            ->assertJsonPath('failure', null);
    }

    public function test_service_can_fetch_failed_asset_status(): void
    {
        config(['image_service.service_api.bearer_token' => 'test-service-token']);

        $asset = MediaAsset::query()->create([
            'owner_user_id' => 'user-1',
            'variant_snapshot' => [],
            'status' => MediaAssetStatus::Failed,
            'failure_code' => 'unsupported_media_type',
            'failure_detail' => 'Only JPEG, PNG, and WebP uploads are supported.',
        ]);

        $this
            ->withToken('test-service-token')
            ->getJson('/api/media/assets/'.$asset->id)
            ->assertOk()
            ->assertJsonPath('status', 'failed')
            ->assertJsonPath('failure.code', 'unsupported_media_type')
            ->assertJsonPath('failure.detail', 'Only JPEG, PNG, and WebP uploads are supported.');
    }

    public function test_service_authentication_is_required_for_asset_api(): void
    {
        config(['image_service.service_api.bearer_token' => 'test-service-token']);

        $this
            ->getJson('/api/media/assets/01J00000000000000000000000')
            ->assertUnauthorized();
    }

    public function test_service_can_soft_delete_asset(): void
    {
        config(['image_service.service_api.bearer_token' => 'test-service-token']);

        $asset = $this->readyAsset();

        $this
            ->withToken('test-service-token')
            ->deleteJson('/api/media/assets/'.$asset->id)
            ->assertOk()
            ->assertJsonPath('status', 'deleted')
            ->assertJsonPath('variants', []);

        $asset->refresh();

        $this->assertSame(MediaAssetStatus::Deleted, $asset->status);
        $this->assertNotNull($asset->deleted_at);
        $this->assertDatabaseCount('media_asset_variants', 1);
    }

    private function readyAsset(): MediaAsset
    {
        $asset = MediaAsset::query()->create([
            'owner_user_id' => 'user-1',
            'variant_snapshot' => [
                [
                    'name' => 'pd',
                    'width' => 1200,
                    'height' => 1200,
                    'fit' => 'cover',
                ],
            ],
            'status' => MediaAssetStatus::Ready,
            'original_filename' => 'product.jpg',
            'detected_media_type' => 'image/jpeg',
            'source_width' => 1200,
            'source_height' => 900,
            'source_bytes' => 123456,
            'source_checksum' => str_repeat('a', 64),
            'source_storage_path' => 'source/path',
            'public_base_path' => 'public/path',
            'ready_at' => now(),
        ]);

        $asset->variants()->create([
            'variant_name' => 'pd',
            'format' => 'webp',
            'width' => 1200,
            'height' => 1200,
            'bytes' => 45678,
            'checksum' => str_repeat('b', 64),
            'storage_path' => strtoupper($asset->id).'/pd.webp',
            'public_url_path' => 'https://old.example.test/assets/'.strtoupper($asset->id).'/pd.webp',
        ]);

        return $asset->refresh();
    }
}

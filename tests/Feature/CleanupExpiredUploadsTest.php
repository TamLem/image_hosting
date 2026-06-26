<?php

namespace Tests\Feature;

use App\Enums\MediaAssetStatus;
use App\Models\MediaAsset;
use App\Models\MediaUploadIntent;
use App\Services\Media\AssetStoragePath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CleanupExpiredUploadsTest extends TestCase
{
    use RefreshDatabase;

    public function test_cleanup_marks_expired_pending_upload_failed_and_removes_files(): void
    {
        $this->fakeImageDisks();
        $asset = $this->createAsset(MediaAssetStatus::Pending);
        $this->createIntent($asset, now()->subMinute());

        Storage::disk('image_temp')->put(AssetStoragePath::temporaryVariant($asset->id, 'pd', 'webp'), 'partial');
        Storage::disk('image_sources')->put(AssetStoragePath::privateSource($asset->id), 'source');
        Storage::disk('image_public')->put(AssetStoragePath::publicVariant($asset->id, 'pd', 'webp'), 'partial-public');

        $this->artisan('image-service:cleanup-uploads')
            ->assertSuccessful();

        $asset->refresh();

        $this->assertSame(MediaAssetStatus::Failed, $asset->status);
        $this->assertSame('upload_expired', $asset->failure_code);
        Storage::disk('image_temp')->assertMissing(AssetStoragePath::temporaryVariant($asset->id, 'pd', 'webp'));
        Storage::disk('image_sources')->assertMissing(AssetStoragePath::privateSource($asset->id));
        Storage::disk('image_public')->assertMissing(AssetStoragePath::publicVariant($asset->id, 'pd', 'webp'));
    }

    public function test_cleanup_marks_abandoned_uploading_asset_failed_and_removes_partial_files(): void
    {
        $this->fakeImageDisks();
        $asset = $this->createAsset(MediaAssetStatus::Uploading);
        $asset->forceFill(['updated_at' => now()->subMinutes(45)])->saveQuietly();

        Storage::disk('image_temp')->put(AssetStoragePath::temporaryVariant($asset->id, 'pd', 'webp'), 'partial');
        Storage::disk('image_public')->put(AssetStoragePath::publicVariant($asset->id, 'pd', 'webp'), 'partial-public');

        $this->artisan('image-service:cleanup-uploads --abandoned-uploading-minutes=30')
            ->assertSuccessful();

        $asset->refresh();

        $this->assertSame(MediaAssetStatus::Failed, $asset->status);
        $this->assertSame('upload_abandoned', $asset->failure_code);
        Storage::disk('image_temp')->assertMissing(AssetStoragePath::temporaryVariant($asset->id, 'pd', 'webp'));
        Storage::disk('image_public')->assertMissing(AssetStoragePath::publicVariant($asset->id, 'pd', 'webp'));
    }

    public function test_cleanup_dry_run_does_not_change_metadata_or_files(): void
    {
        $this->fakeImageDisks();
        $asset = $this->createAsset(MediaAssetStatus::Pending);
        $this->createIntent($asset, now()->subMinute());

        Storage::disk('image_temp')->put(AssetStoragePath::temporaryVariant($asset->id, 'pd', 'webp'), 'partial');

        $this->artisan('image-service:cleanup-uploads --dry-run')
            ->assertSuccessful();

        $this->assertSame(MediaAssetStatus::Pending, $asset->refresh()->status);
        Storage::disk('image_temp')->assertExists(AssetStoragePath::temporaryVariant($asset->id, 'pd', 'webp'));
    }

    private function fakeImageDisks(): void
    {
        Storage::fake('image_sources');
        Storage::fake('image_temp');
        Storage::fake('image_public');
    }

    private function createAsset(MediaAssetStatus $status): MediaAsset
    {
        return MediaAsset::query()->create([
            'owner_user_id' => 'user-1',
            'variant_snapshot' => [],
            'status' => $status,
        ]);
    }

    private function createIntent(MediaAsset $asset, mixed $expiresAt): MediaUploadIntent
    {
        return MediaUploadIntent::query()->create([
            'asset_id' => $asset->id,
            'owner_user_id' => $asset->owner_user_id,
            'service_client_id' => 'client',
            'idempotency_key' => 'key-'.$asset->id,
            'variant_snapshot' => [],
            'upload_token_hash' => hash('sha256', 'token-'.$asset->id),
            'expires_at' => $expiresAt,
        ]);
    }
}

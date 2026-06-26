<?php

namespace Tests\Feature;

use App\Enums\MediaAssetStatus;
use App\Models\MediaAsset;
use App\Models\MediaUploadIntent;
use App\Services\Media\AssetStoragePath;
use Database\Seeders\VariantSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class UploadContentTest extends TestCase
{
    use RefreshDatabase;

    public function test_upload_content_processes_source_and_variants(): void
    {
        $this->fakeImageDisks();
        $this->seed(VariantSeeder::class);

        $bytes = $this->jpegBytes();
        $intent = $this->createIntent($bytes);

        $response = $this->upload($intent, $bytes, $intent['token']);

        $response
            ->assertOk()
            ->assertJsonPath('status', 'ready')
            ->assertJsonCount(18, 'variants');

        $asset = MediaAsset::query()->firstOrFail();

        $this->assertSame(MediaAssetStatus::Ready, $asset->status);
        $this->assertSame('image/jpeg', $asset->detected_media_type);
        $this->assertSame(strlen($bytes), $asset->source_bytes);
        $this->assertSame(hash('sha256', $bytes), $asset->source_checksum);
        $this->assertNotNull($asset->ready_at);
        $this->assertDatabaseCount('media_asset_variants', 18);
        $this->assertNotNull(MediaUploadIntent::query()->firstOrFail()->used_at);

        Storage::disk('image_sources')->assertExists(AssetStoragePath::privateSource($asset->id));
        Storage::disk('image_public')->assertExists(AssetStoragePath::publicVariant($asset->id, 'pd', 'webp'));
        Storage::disk('image_public')->assertExists(AssetStoragePath::publicVariant($asset->id, 'pd', 'jpg'));
    }

    public function test_upload_content_rejects_invalid_token_without_failing_asset(): void
    {
        $this->fakeImageDisks();
        $this->seed(VariantSeeder::class);

        $bytes = $this->jpegBytes();
        $intent = $this->createIntent($bytes);

        $this->upload($intent, $bytes, 'wrong-token')->assertUnauthorized();

        $this->assertSame(MediaAssetStatus::Pending, MediaAsset::query()->firstOrFail()->status);
        $this->assertDatabaseCount('media_asset_variants', 0);
    }

    public function test_upload_content_marks_asset_failed_when_body_does_not_match_declared_size(): void
    {
        $this->fakeImageDisks();
        $this->seed(VariantSeeder::class);

        $bytes = $this->jpegBytes();
        $intent = $this->createIntent($bytes);

        $this->upload($intent, $bytes.'extra', $intent['token'])
            ->assertUnprocessable();

        $asset = MediaAsset::query()->firstOrFail();

        $this->assertSame(MediaAssetStatus::Failed, $asset->status);
        $this->assertSame('declared_size_mismatch', $asset->failure_code);
    }

    /**
     * @return array{assetId: string, token: string}
     */
    private function createIntent(string $bytes): array
    {
        config(['image_service.service_api.bearer_token' => 'test-service-token']);

        $response = $this
            ->withHeaders([
                'Authorization' => 'Bearer test-service-token',
                'Idempotency-Key' => str()->ulid()->toString(),
            ])
            ->postJson('/api/media/uploads', [
                'owner_user_id' => 'user-1',
                'declared_filename' => 'image.jpg',
                'declared_media_type' => 'image/jpeg',
                'declared_bytes' => strlen($bytes),
            ])
            ->assertCreated();

        return [
            'assetId' => $response->json('assetId'),
            'token' => $response->json('upload.token'),
        ];
    }

    /**
     * @param  array{assetId: string, token: string}  $intent
     */
    private function upload(array $intent, string $bytes, string $token): TestResponse
    {
        return $this
            ->call(
                'PUT',
                '/api/media/uploads/'.$intent['assetId'].'/content',
                [],
                [],
                [],
                [
                    'CONTENT_TYPE' => 'image/jpeg',
                    'HTTP_AUTHORIZATION' => 'Bearer '.$token,
                ],
                $bytes,
            );
    }

    private function fakeImageDisks(): void
    {
        Storage::fake('image_sources');
        Storage::fake('image_temp');
        Storage::fake('image_public');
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
}

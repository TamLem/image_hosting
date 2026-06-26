<?php

namespace Tests\Feature;

use App\Enums\MediaAssetStatus;
use App\Models\MediaAsset;
use App\Models\MediaUploadIntent;
use App\Services\Media\AssetStoragePath;
use App\Services\Media\UploadAuthorization;
use Database\Seeders\VariantSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Imagick;
use ImagickPixel;
use Tests\TestCase;

class UploadContentTest extends TestCase
{
    use RefreshDatabase;

    public function test_upload_content_stores_canonical_webp_then_scheduled_command_processes_variants(): void
    {
        $this->fakeImageDisks();
        $this->seed(VariantSeeder::class);

        $bytes = $this->jpegBytes();
        $intent = $this->createIntent($bytes);

        $response = $this->upload($intent, $bytes, $intent['token']);

        $response
            ->assertOk()
            ->assertJsonPath('status', 'uploaded')
            ->assertJsonPath('source.mediaType', 'image/webp')
            ->assertJsonCount(0, 'variants');

        $asset = MediaAsset::query()->firstOrFail();

        $this->assertSame(MediaAssetStatus::Uploaded, $asset->status);
        $this->assertSame('image/webp', $asset->detected_media_type);
        $this->assertNull($asset->ready_at);
        $this->assertDatabaseCount('media_asset_variants', 0);
        $this->assertNotNull(MediaUploadIntent::query()->firstOrFail()->used_at);

        Storage::disk('image_sources')->assertMissing(AssetStoragePath::privateSource($asset->id));
        Storage::disk('image_temp')->assertMissing(AssetStoragePath::temporarySource($asset->id));
        Storage::disk('image_public')->assertExists(AssetStoragePath::publicOriginal($asset->id));
        Storage::disk('image_public')->assertMissing(AssetStoragePath::publicVariant($asset->id, 'pd', 'webp'));

        $this->artisan('image-service:process-assets --limit=5')->assertExitCode(0);

        $asset->refresh();

        $this->assertSame(MediaAssetStatus::Ready, $asset->status);
        $this->assertDatabaseCount('media_asset_variants', 9);
        Storage::disk('image_public')->assertExists(AssetStoragePath::publicVariant($asset->id, 'pd', 'webp'));
        Storage::disk('image_public')->assertMissing(AssetStoragePath::publicVariant($asset->id, 'pd', 'jpg'));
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

    public function test_upload_content_rejects_corrupt_image_that_spoofs_jpeg_header(): void
    {
        $this->fakeImageDisks();
        $this->seed(VariantSeeder::class);

        $bytes = "\xff\xd8\xff\xe0".str_repeat('not-an-image', 8);
        $intent = $this->createIntent($bytes, declaredMediaType: 'image/jpeg');

        $this->upload($intent, $bytes, $intent['token'])
            ->assertUnprocessable();

        $asset = MediaAsset::query()->firstOrFail();

        $this->assertSame(MediaAssetStatus::Failed, $asset->status);
        $this->assertSame('decode_failed', $asset->failure_code);
        Storage::disk('image_public')->assertMissing(AssetStoragePath::publicDirectory($asset->id));
    }

    public function test_upload_content_rejects_declared_media_type_spoofing(): void
    {
        $this->fakeImageDisks();
        $this->seed(VariantSeeder::class);

        $bytes = $this->jpegBytes();
        $intent = $this->createIntent($bytes, declaredMediaType: 'image/png');

        $this->upload($intent, $bytes, $intent['token'])
            ->assertUnprocessable();

        $asset = MediaAsset::query()->firstOrFail();

        $this->assertSame(MediaAssetStatus::Failed, $asset->status);
        $this->assertSame('declared_media_type_mismatch', $asset->failure_code);
    }

    public function test_upload_content_rejects_oversized_body(): void
    {
        $this->fakeImageDisks();
        $this->seed(VariantSeeder::class);

        $bytes = $this->jpegBytes();
        $intent = $this->createIntent($bytes);
        config(['image_service.limits.maximum_upload_kib' => 1]);

        $this->upload($intent, $bytes, $intent['token'])
            ->assertUnprocessable();

        $asset = MediaAsset::query()->firstOrFail();

        $this->assertSame(MediaAssetStatus::Failed, $asset->status);
        $this->assertSame('upload_too_large', $asset->failure_code);
        Storage::disk('image_temp')->assertMissing(AssetStoragePath::temporarySource($asset->id));
    }

    public function test_upload_content_rejects_dimensions_above_limit(): void
    {
        $this->fakeImageDisks();
        $this->seed(VariantSeeder::class);

        $bytes = $this->jpegBytes(width: 800, height: 600);
        $intent = $this->createIntent($bytes);
        config(['image_service.limits.maximum_dimension' => 500]);

        $this->upload($intent, $bytes, $intent['token'])
            ->assertUnprocessable();

        $asset = MediaAsset::query()->firstOrFail();

        $this->assertSame(MediaAssetStatus::Failed, $asset->status);
        $this->assertSame('dimensions_too_large', $asset->failure_code);
    }

    public function test_upload_content_rejects_pixel_count_above_limit(): void
    {
        $this->fakeImageDisks();
        $this->seed(VariantSeeder::class);

        $bytes = $this->jpegBytes(width: 800, height: 600);
        $intent = $this->createIntent($bytes);
        config(['image_service.limits.maximum_pixels' => 100_000]);

        $this->upload($intent, $bytes, $intent['token'])
            ->assertUnprocessable();

        $asset = MediaAsset::query()->firstOrFail();

        $this->assertSame(MediaAssetStatus::Failed, $asset->status);
        $this->assertSame('pixel_count_too_large', $asset->failure_code);
    }

    public function test_upload_content_rejects_animated_webp(): void
    {
        $this->fakeImageDisks();
        $this->seed(VariantSeeder::class);

        $bytes = $this->animatedWebpBytes();
        $intent = $this->createIntent($bytes, declaredMediaType: 'image/webp');

        $this->upload($intent, $bytes, $intent['token'])
            ->assertUnprocessable();

        $asset = MediaAsset::query()->firstOrFail();

        $this->assertSame(MediaAssetStatus::Failed, $asset->status);
        $this->assertSame('animated_image', $asset->failure_code);
    }

    public function test_upload_content_accepts_transparency_with_webp_only_variants(): void
    {
        $this->fakeImageDisks();
        $this->seed(VariantSeeder::class);

        $bytes = $this->transparentPngBytes();
        $intent = $this->createIntent($bytes, declaredMediaType: 'image/png');

        $this->upload($intent, $bytes, $intent['token'])
            ->assertOk()
            ->assertJsonPath('status', 'uploaded')
            ->assertJsonCount(0, 'variants');

        $asset = MediaAsset::query()->firstOrFail();

        $this->assertSame(MediaAssetStatus::Uploaded, $asset->status);
        $this->assertSame('image/webp', $asset->detected_media_type);

        $this->artisan('image-service:process-assets --limit=5')->assertExitCode(0);

        Storage::disk('image_public')->assertExists(AssetStoragePath::publicVariant($asset->id, 'pd', 'webp'));
        Storage::disk('image_public')->assertMissing(AssetStoragePath::publicVariant($asset->id, 'pd', 'png'));
        Storage::disk('image_public')->assertMissing(AssetStoragePath::publicVariant($asset->id, 'pd', 'jpg'));
    }

    public function test_upload_content_applies_exif_orientation(): void
    {
        $this->fakeImageDisks();
        $this->seed(VariantSeeder::class);

        $bytes = $this->exifOrientationJpegBytes();
        $intent = $this->createIntent($bytes);

        $this->upload($intent, $bytes, $intent['token'])
            ->assertOk()
            ->assertJsonPath('status', 'uploaded');

        $asset = MediaAsset::query()->firstOrFail();

        $this->assertSame(MediaAssetStatus::Uploaded, $asset->status);
        $this->assertSame('image/webp', $asset->detected_media_type);
        $this->assertSame(20, $asset->source_width);
        $this->assertSame(40, $asset->source_height);

        $this->artisan('image-service:process-assets --limit=5')->assertExitCode(0);

        $variant = $asset->variants()
            ->where('variant_name', 'pd')
            ->where('format', 'webp')
            ->firstOrFail();

        $this->assertSame(20, $variant->width);
        $this->assertSame(40, $variant->height);
    }

    public function test_upload_content_removes_partial_public_outputs_after_processing_failure(): void
    {
        $this->fakeImageDisks();

        $bytes = $this->jpegBytes();
        $intent = $this->createCustomIntent($bytes, [
            $this->variantSnapshot('pd'),
            $this->variantSnapshot('../bad'),
        ]);

        $this->upload($intent, $bytes, $intent['token'])
            ->assertOk()
            ->assertJsonPath('status', 'uploaded');

        $this->artisan('image-service:process-assets --limit=5')->assertExitCode(1);

        $asset = MediaAsset::query()->firstOrFail();

        $this->assertSame(MediaAssetStatus::Failed, $asset->status);
        $this->assertSame('processing_failed', $asset->failure_code);
        Storage::disk('image_public')->assertExists(AssetStoragePath::publicOriginal($asset->id));
        Storage::disk('image_public')->assertMissing(AssetStoragePath::publicVariant($asset->id, 'pd', 'webp'));
        Storage::disk('image_public')->assertMissing(AssetStoragePath::publicVariant($asset->id, 'pd', 'jpg'));
    }

    /**
     * @return array{assetId: string, token: string}
     */
    private function createIntent(string $bytes, string $declaredMediaType = 'image/jpeg'): array
    {
        $token = $this->createApiClientToken(
            clientId: 'client-'.str()->ulid()->toString(),
            token: 'test-service-token-'.str()->ulid()->toString(),
        );

        $response = $this
            ->withHeaders([
                'Authorization' => 'Bearer '.$token,
                'Idempotency-Key' => str()->ulid()->toString(),
            ])
            ->postJson('/api/media/uploads', [
                'owner_user_id' => 'user-1',
                'declared_filename' => 'image.jpg',
                'declared_media_type' => $declaredMediaType,
                'declared_bytes' => strlen($bytes),
            ])
            ->assertCreated();

        return [
            'assetId' => $response->json('assetId'),
            'token' => $response->json('upload.token'),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $variantSnapshot
     * @return array{assetId: string, token: string}
     */
    private function createCustomIntent(
        string $bytes,
        array $variantSnapshot,
        string $declaredMediaType = 'image/jpeg',
    ): array {
        $authorization = app(UploadAuthorization::class);
        $token = $authorization->generateToken();

        $asset = MediaAsset::query()->create([
            'owner_user_id' => 'user-1',
            'variant_snapshot' => $variantSnapshot,
            'status' => MediaAssetStatus::Pending,
            'original_filename' => 'image.jpg',
        ]);

        MediaUploadIntent::query()->create([
            'asset_id' => $asset->id,
            'owner_user_id' => 'user-1',
            'service_client_id' => 'test',
            'idempotency_key' => str()->ulid()->toString(),
            'variant_snapshot' => $variantSnapshot,
            'upload_token_hash' => $authorization->hashToken($token),
            'declared_filename' => 'image.jpg',
            'declared_media_type' => $declaredMediaType,
            'declared_bytes' => strlen($bytes),
            'expires_at' => now()->addMinutes(10),
        ]);

        return [
            'assetId' => $asset->id,
            'token' => $token,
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

    private function jpegBytes(int $width = 800, int $height = 600): string
    {
        $image = imagecreatetruecolor($width, $height);
        $background = imagecolorallocate($image, 220, 40, 40);
        imagefill($image, 0, 0, $background);

        ob_start();
        imagejpeg($image, null, 90);
        $bytes = (string) ob_get_clean();

        imagedestroy($image);

        return $bytes;
    }

    private function transparentPngBytes(): string
    {
        $image = imagecreatetruecolor(800, 600);
        imagealphablending($image, false);
        imagesavealpha($image, true);

        $transparent = imagecolorallocatealpha($image, 0, 0, 0, 127);
        imagefill($image, 0, 0, $transparent);

        $accent = imagecolorallocatealpha($image, 20, 120, 220, 40);
        imagefilledellipse($image, 400, 300, 300, 220, $accent);

        ob_start();
        imagepng($image);
        $bytes = (string) ob_get_clean();

        imagedestroy($image);

        return $bytes;
    }

    private function animatedWebpBytes(): string
    {
        $animation = new Imagick;

        foreach (['red', 'blue'] as $color) {
            $frame = new Imagick;
            $frame->newImage(40, 40, new ImagickPixel($color));
            $frame->setImageFormat('webp');
            $frame->setImageDelay(10);
            $animation->addImage($frame);
        }

        $animation->setImageFormat('webp');
        $bytes = $animation->getImagesBlob();
        $animation->clear();
        $animation->destroy();

        return $bytes;
    }

    private function exifOrientationJpegBytes(): string
    {
        $bytes = base64_decode(
            (string) file_get_contents(base_path('tests/Fixtures/exif-orientation-6.jpg.base64')),
            true,
        );

        $this->assertIsString($bytes);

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
            'jpeg_quality' => 85,
            'png_compression' => 6,
            'preserve_transparency' => true,
        ];
    }
}

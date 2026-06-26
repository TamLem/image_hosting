<?php

namespace Tests\Feature;

use App\Enums\MediaPurpose;
use App\Models\MediaUploadIntent;
use App\Models\Variant;
use Database\Seeders\VariantSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UploadIntentTest extends TestCase
{
    use RefreshDatabase;

    public function test_service_can_create_an_upload_intent(): void
    {
        $this->seed(VariantSeeder::class);
        config(['image_service.service_api.bearer_token' => 'test-service-token']);

        $response = $this
            ->withHeaders([
                'Authorization' => 'Bearer test-service-token',
                'Idempotency-Key' => 'store-1-product-1',
            ])
            ->postJson('/api/media/uploads', [
                'owner_store_id' => 'store-1',
                'created_by_user_id' => 'user-1',
                'purpose' => MediaPurpose::Product->value,
                'declared_filename' => 'product.jpg',
                'declared_media_type' => 'image/jpeg',
                'declared_bytes' => 123456,
            ]);

        $response
            ->assertCreated()
            ->assertJsonPath('assetReference', 'img:'.strtoupper($response->json('assetId')))
            ->assertJsonPath('status', 'pending')
            ->assertJsonPath('purpose', 'product')
            ->assertJsonPath('upload.method', 'PUT')
            ->assertJsonCount(5, 'variants');

        $this->assertNotNull($response->json('upload.token'));
        $this->assertStringStartsWith('http://localhost/api/media/uploads/', $response->json('upload.url'));
        $this->assertDatabaseCount('media_assets', 1);
        $this->assertDatabaseCount('media_upload_intents', 1);

        $intent = MediaUploadIntent::query()->firstOrFail();

        $this->assertSame('ecommerce', $intent->service_client_id);
        $this->assertSame('store-1-product-1', $intent->idempotency_key);
        $this->assertNotSame($response->json('upload.token'), $intent->upload_token_hash);
        $this->assertSame(hash('sha256', $response->json('upload.token')), $intent->upload_token_hash);
    }

    public function test_service_authentication_is_required(): void
    {
        config(['image_service.service_api.bearer_token' => 'test-service-token']);

        $this
            ->postJson('/api/media/uploads', [
                'owner_store_id' => 'store-1',
                'created_by_user_id' => 'user-1',
                'purpose' => MediaPurpose::Product->value,
            ])
            ->assertUnauthorized();
    }

    public function test_idempotent_retry_returns_same_logical_intent_without_revealing_token_again(): void
    {
        $this->seed(VariantSeeder::class);
        config(['image_service.service_api.bearer_token' => 'test-service-token']);

        $headers = [
            'Authorization' => 'Bearer test-service-token',
            'Idempotency-Key' => 'same-request',
        ];

        $payload = [
            'owner_store_id' => 'store-1',
            'created_by_user_id' => 'user-1',
            'purpose' => MediaPurpose::Logo->value,
            'declared_filename' => 'logo.png',
            'declared_media_type' => 'image/png',
            'declared_bytes' => 1024,
        ];

        $first = $this->withHeaders($headers)->postJson('/api/media/uploads', $payload);
        $second = $this->withHeaders($headers)->postJson('/api/media/uploads', $payload);

        $first->assertCreated();
        $second
            ->assertOk()
            ->assertJsonPath('assetId', $first->json('assetId'))
            ->assertJsonPath('assetReference', $first->json('assetReference'))
            ->assertJsonPath('upload.token', null);

        $this->assertDatabaseCount('media_assets', 1);
        $this->assertDatabaseCount('media_upload_intents', 1);
    }

    public function test_reusing_idempotency_key_with_different_payload_is_rejected(): void
    {
        $this->seed(VariantSeeder::class);
        config(['image_service.service_api.bearer_token' => 'test-service-token']);

        $headers = [
            'Authorization' => 'Bearer test-service-token',
            'Idempotency-Key' => 'conflict',
        ];

        $payload = [
            'owner_store_id' => 'store-1',
            'created_by_user_id' => 'user-1',
            'purpose' => MediaPurpose::Product->value,
        ];

        $this->withHeaders($headers)->postJson('/api/media/uploads', $payload)->assertCreated();

        $this
            ->withHeaders($headers)
            ->postJson('/api/media/uploads', [
                ...$payload,
                'owner_store_id' => 'store-2',
            ])
            ->assertConflict();
    }

    public function test_intent_creation_requires_enabled_variants_for_purpose(): void
    {
        $this->seed(VariantSeeder::class);
        Variant::query()->whereHas('purposes', fn ($query) => $query->where('purpose', MediaPurpose::Banner->value))
            ->update(['enabled' => false]);
        config(['image_service.service_api.bearer_token' => 'test-service-token']);

        $this
            ->withHeaders([
                'Authorization' => 'Bearer test-service-token',
                'Idempotency-Key' => 'banner-without-variants',
            ])
            ->postJson('/api/media/uploads', [
                'owner_store_id' => 'store-1',
                'created_by_user_id' => 'user-1',
                'purpose' => MediaPurpose::Banner->value,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('purpose');
    }
}

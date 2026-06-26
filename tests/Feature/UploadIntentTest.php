<?php

namespace Tests\Feature;

use App\Models\ApiClient;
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
        $token = $this->createApiClientToken();

        $response = $this
            ->withHeaders([
                'Authorization' => 'Bearer '.$token,
                'Idempotency-Key' => 'user-1-upload-1',
            ])
            ->postJson('/api/media/uploads', [
                'owner_user_id' => 'user-1',
                'declared_filename' => 'image.jpg',
                'declared_media_type' => 'image/jpeg',
                'declared_bytes' => 123456,
            ]);

        $response
            ->assertCreated()
            ->assertJsonPath('assetReference', 'img:'.strtoupper($response->json('assetId')))
            ->assertJsonPath('status', 'pending')
            ->assertJsonPath('upload.method', 'PUT')
            ->assertJsonCount(9, 'variants');

        $this->assertNotNull($response->json('upload.token'));
        $this->assertStringStartsWith('http://localhost/api/media/uploads/', $response->json('upload.url'));
        $this->assertDatabaseCount('media_assets', 1);
        $this->assertDatabaseCount('media_upload_intents', 1);

        $intent = MediaUploadIntent::query()->firstOrFail();

        $this->assertSame('client', $intent->service_client_id);
        $this->assertSame('user-1-upload-1', $intent->idempotency_key);
        $this->assertSame('user-1', $intent->owner_user_id);
        $this->assertNotSame($response->json('upload.token'), $intent->upload_token_hash);
        $this->assertSame(hash('sha256', $response->json('upload.token')), $intent->upload_token_hash);
    }

    public function test_service_authentication_is_required(): void
    {
        $this->createApiClientToken();

        $this
            ->postJson('/api/media/uploads', [
                'owner_user_id' => 'user-1',
            ])
            ->assertUnauthorized();
    }

    public function test_disabled_api_client_is_rejected(): void
    {
        ApiClient::query()->create([
            'name' => 'Disabled client',
            'client_id' => 'disabled-client',
            'secret_hash' => hash('sha256', 'disabled-secret'),
            'enabled' => false,
        ]);

        $this
            ->withToken('disabled-secret')
            ->postJson('/api/media/uploads', [
                'owner_user_id' => 'user-1',
            ])
            ->assertUnauthorized();
    }

    public function test_idempotent_retry_returns_same_logical_intent_without_revealing_token_again(): void
    {
        $this->seed(VariantSeeder::class);
        $token = $this->createApiClientToken();

        $headers = [
            'Authorization' => 'Bearer '.$token,
            'Idempotency-Key' => 'same-request',
        ];

        $payload = [
            'owner_user_id' => 'user-1',
            'declared_filename' => 'image.png',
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
        $token = $this->createApiClientToken();

        $headers = [
            'Authorization' => 'Bearer '.$token,
            'Idempotency-Key' => 'conflict',
        ];

        $payload = [
            'owner_user_id' => 'user-1',
        ];

        $this->withHeaders($headers)->postJson('/api/media/uploads', $payload)->assertCreated();

        $this
            ->withHeaders($headers)
            ->postJson('/api/media/uploads', [
                ...$payload,
                'owner_user_id' => 'user-2',
            ])
            ->assertConflict();
    }

    public function test_intent_creation_requires_enabled_variants(): void
    {
        $this->seed(VariantSeeder::class);
        Variant::query()->update(['enabled' => false]);
        $token = $this->createApiClientToken();

        $this
            ->withHeaders([
                'Authorization' => 'Bearer '.$token,
                'Idempotency-Key' => 'without-variants',
            ])
            ->postJson('/api/media/uploads', [
                'owner_user_id' => 'user-1',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('variants');
    }
}

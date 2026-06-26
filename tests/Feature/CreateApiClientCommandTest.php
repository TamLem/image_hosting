<?php

namespace Tests\Feature;

use App\Models\ApiClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreateApiClientCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_command_creates_api_client_with_generated_secret(): void
    {
        $this->artisan('image-service:api-client:create', [
            '--name' => 'Consumer Production',
            '--client-id' => 'consumer-production',
        ])
            ->expectsOutputToContain('Created API client.')
            ->expectsOutputToContain('Client ID: consumer-production')
            ->expectsOutputToContain('Bearer token:')
            ->assertExitCode(0);

        $client = ApiClient::query()->where('client_id', 'consumer-production')->firstOrFail();

        $this->assertSame('Consumer Production', $client->name);
        $this->assertTrue($client->enabled);
        $this->assertSame(64, strlen($client->secret_hash));
    }

    public function test_command_can_create_disabled_api_client(): void
    {
        $this->artisan('image-service:api-client:create', [
            '--name' => 'Consumer Production',
            '--client-id' => 'consumer-production',
            '--disabled' => true,
        ])
            ->assertExitCode(0);

        $this->assertFalse(ApiClient::query()->firstOrFail()->enabled);
    }

    public function test_command_rejects_duplicate_client_id(): void
    {
        ApiClient::query()->create([
            'name' => 'Existing',
            'client_id' => 'consumer-production',
            'secret_hash' => hash('sha256', 'secret'),
            'enabled' => true,
        ]);

        $this->artisan('image-service:api-client:create', [
            '--name' => 'Consumer Production',
            '--client-id' => 'consumer-production',
        ])
            ->expectsOutputToContain('The client id has already been taken.')
            ->assertExitCode(1);
    }
}

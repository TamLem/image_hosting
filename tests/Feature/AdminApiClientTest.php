<?php

namespace Tests\Feature;

use App\Models\ApiClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminApiClientTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_api_client_and_secret_is_shown_once(): void
    {
        $response = $this->actingAsAdmin()
            ->post('/admin/api-clients', [
                'name' => 'Consumer production',
                'client_id' => 'consumer-production',
                'enabled' => '1',
            ]);

        $response
            ->assertRedirect('/admin/api-clients')
            ->assertSessionHas('api_client_secret')
            ->assertSessionHas('api_client_id', 'consumer-production');

        $client = ApiClient::query()->firstOrFail();

        $this->assertSame('Consumer production', $client->name);
        $this->assertSame('consumer-production', $client->client_id);
        $this->assertTrue($client->enabled);
        $this->assertNotSame(session('api_client_secret'), $client->secret_hash);
    }

    public function test_admin_can_rotate_disable_enable_and_revoke_api_client(): void
    {
        $client = ApiClient::query()->create([
            'name' => 'Consumer production',
            'client_id' => 'consumer-production',
            'secret_hash' => hash('sha256', 'old-secret'),
            'enabled' => true,
        ]);

        $this->actingAsAdmin()
            ->patch('/admin/api-clients/'.$client->id.'/rotate')
            ->assertRedirect('/admin/api-clients')
            ->assertSessionHas('api_client_secret');

        $client->refresh();
        $this->assertNotSame(hash('sha256', 'old-secret'), $client->secret_hash);

        $this->actingAsAdmin()
            ->patch('/admin/api-clients/'.$client->id.'/disable')
            ->assertRedirect('/admin/api-clients');
        $this->assertFalse($client->refresh()->enabled);

        $this->actingAsAdmin()
            ->patch('/admin/api-clients/'.$client->id.'/enable')
            ->assertRedirect('/admin/api-clients');
        $this->assertTrue($client->refresh()->enabled);

        $this->actingAsAdmin()
            ->delete('/admin/api-clients/'.$client->id)
            ->assertRedirect('/admin/api-clients');
        $this->assertFalse($client->refresh()->enabled);
    }
}

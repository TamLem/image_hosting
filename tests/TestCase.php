<?php

namespace Tests;

use App\Models\ApiClient;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function actingAsAdmin(): static
    {
        return $this->actingAs(User::factory()->admin()->create());
    }

    protected function createApiClientToken(string $clientId = 'client', string $token = 'test-service-token'): string
    {
        ApiClient::query()->create([
            'name' => 'Test client',
            'client_id' => $clientId,
            'secret_hash' => hash('sha256', $token),
            'enabled' => true,
        ]);

        return $token;
    }
}

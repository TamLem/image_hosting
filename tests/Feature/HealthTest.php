<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class HealthTest extends TestCase
{
    public function test_liveness_endpoint_is_available(): void
    {
        $this->getJson('/health/live')
            ->assertOk()
            ->assertExactJson(['status' => 'live']);
    }

    public function test_readiness_checks_database_storage_and_processor(): void
    {
        Storage::fake('image_sources');
        Storage::fake('image_temp');
        Storage::fake('image_public');

        $this->getJson('/health/ready')
            ->assertOk()
            ->assertJsonPath('status', 'ready')
            ->assertJsonPath('checks.database.ready', true)
            ->assertJsonPath('checks.storage.ready', true)
            ->assertJsonPath('checks.image_processor.ready', true)
            ->assertJsonPath('checks.image_processor.webp', true);
    }
}

<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreateAdminUserCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_command_creates_admin_with_generated_password(): void
    {
        $this->artisan('image-service:admin:create', [
            '--email' => 'admin@example.test',
            '--name' => 'Administrator',
        ])
            ->expectsOutputToContain('Created administrator.')
            ->expectsOutputToContain('Email: admin@example.test')
            ->assertExitCode(0);

        $admin = User::query()->where('email', 'admin@example.test')->firstOrFail();

        $this->assertSame('Administrator', $admin->name);
        $this->assertTrue($admin->is_admin);
        $this->assertNotNull($admin->email_verified_at);
    }

    public function test_command_refuses_second_admin_without_force(): void
    {
        User::factory()->admin()->create();

        $this->artisan('image-service:admin:create', [
            '--email' => 'another@example.test',
        ])
            ->expectsOutputToContain('An administrator already exists.')
            ->assertExitCode(1);

        $this->assertDatabaseMissing('users', [
            'email' => 'another@example.test',
        ]);
    }

    public function test_database_seeder_only_seeds_safe_reference_data(): void
    {
        $this->seed();

        $this->assertDatabaseCount('variants', 9);
        $this->assertDatabaseCount('users', 0);
    }
}

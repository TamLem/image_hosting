<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_pages_redirect_to_login_when_unauthenticated(): void
    {
        $this->get('/admin')
            ->assertRedirect('/admin/login');
    }

    public function test_admin_can_login_and_logout(): void
    {
        User::factory()->admin()->create([
            'email' => 'admin@example.test',
            'password' => 'secret',
        ]);

        $this->post('/admin/login', [
            'email' => 'admin@example.test',
            'password' => 'secret',
        ])
            ->assertRedirect('/admin');

        $this->assertAuthenticated();

        $this->post('/admin/logout')
            ->assertRedirect('/admin/login');

        $this->assertGuest();
    }

    public function test_login_fails_for_non_admin_user(): void
    {
        User::factory()->create([
            'email' => 'user@example.test',
            'password' => 'secret',
        ]);

        $this->from('/admin/login')
            ->post('/admin/login', [
                'email' => 'user@example.test',
                'password' => 'secret',
            ])
            ->assertRedirect('/admin/login')
            ->assertSessionHasErrors('email');
    }
}

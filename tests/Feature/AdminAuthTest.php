<?php

namespace Tests\Feature;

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
        config([
            'image_service.admin.username' => 'admin',
            'image_service.admin.password' => 'secret',
        ]);

        $this->post('/admin/login', [
            'username' => 'admin',
            'password' => 'secret',
        ])
            ->assertRedirect('/admin');

        $this->assertTrue(session()->get('image_admin_authenticated'));

        $this->post('/admin/logout')
            ->assertRedirect('/admin/login');

        $this->assertNull(session()->get('image_admin_authenticated'));
    }

    public function test_login_fails_when_password_is_not_configured(): void
    {
        config([
            'image_service.admin.username' => 'admin',
            'image_service.admin.password' => null,
        ]);

        $this->from('/admin/login')
            ->post('/admin/login', [
                'username' => 'admin',
                'password' => 'secret',
            ])
            ->assertRedirect('/admin/login')
            ->assertSessionHasErrors('username');
    }
}

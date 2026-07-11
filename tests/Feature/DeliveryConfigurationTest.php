<?php

namespace Tests\Feature;

use Tests\TestCase;

class DeliveryConfigurationTest extends TestCase
{
    public function test_public_htaccess_configures_static_asset_delivery_headers(): void
    {
        $htaccess = file_get_contents(public_path('.htaccess'));

        $this->assertIsString($htaccess);
        $this->assertStringContainsString('^/(storage/)?images/assets/.+\.(webp|jpe?g|png)$', $htaccess);
        $this->assertStringContainsString('Missing generated image assets should be plain 404s', $htaccess);
        $this->assertStringContainsString('RewriteCond %{REQUEST_URI} ^/storage/images/assets/', $htaccess);
        $this->assertStringContainsString('RewriteRule ^ - [R=404,L]', $htaccess);
        $this->assertStringContainsString('Cache-Control "public, max-age=31536000, immutable"', $htaccess);
        $this->assertStringContainsString('X-Content-Type-Options "nosniff"', $htaccess);
        $this->assertStringContainsString('AddType image/webp .webp', $htaccess);
    }
}

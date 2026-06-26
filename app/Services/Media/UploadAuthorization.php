<?php

namespace App\Services\Media;

use Illuminate\Support\Str;

final class UploadAuthorization
{
    public function generateToken(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    public function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public function tokenMatches(string $token, string $hash): bool
    {
        return hash_equals($hash, $this->hashToken($token));
    }

    public function bearerTokenMatches(?string $configuredToken, ?string $providedToken): bool
    {
        if (! is_string($configuredToken) || $configuredToken === '') {
            return false;
        }

        if (! is_string($providedToken) || $providedToken === '') {
            return false;
        }

        if (! Str::startsWith($providedToken, 'Bearer ')) {
            return false;
        }

        return hash_equals($configuredToken, substr($providedToken, 7));
    }
}

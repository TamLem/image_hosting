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

    public function extractBearerToken(?string $providedToken): ?string
    {
        if (! is_string($providedToken) || $providedToken === '') {
            return null;
        }

        if (! Str::startsWith($providedToken, 'Bearer ')) {
            return null;
        }

        $token = substr($providedToken, 7);

        return $token === '' ? null : $token;
    }
}

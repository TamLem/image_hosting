<?php

namespace App\Services\Media;

use Illuminate\Support\Str;
use InvalidArgumentException;
use Stringable;

final readonly class AssetReference implements Stringable
{
    public const IMAGE_PREFIX = 'img';

    public const LEGACY_PREFIX = 'cf';

    private const LEGACY_IDENTIFIER_PATTERN = '/\A[A-Za-z0-9](?:[A-Za-z0-9_-]{0,253}[A-Za-z0-9])?\z/D';

    private function __construct(
        private string $prefix,
        private string $identifier,
        private bool $explicitPrefix,
    ) {}

    public static function parse(string $reference): self
    {
        if ($reference === '' || trim($reference) !== $reference) {
            throw new InvalidArgumentException('Asset reference cannot be empty or contain surrounding whitespace.');
        }

        if (str_starts_with($reference, self::IMAGE_PREFIX.':')) {
            return self::image(substr($reference, strlen(self::IMAGE_PREFIX) + 1));
        }

        if (str_starts_with($reference, self::LEGACY_PREFIX.':')) {
            return self::legacy(substr($reference, strlen(self::LEGACY_PREFIX) + 1));
        }

        if (str_contains($reference, ':')) {
            throw new InvalidArgumentException('Asset reference has an unsupported prefix.');
        }

        return self::legacy($reference, false);
    }

    public static function image(string $assetId): self
    {
        if (! Str::isUlid($assetId)) {
            throw new InvalidArgumentException('Image asset identifier must be a valid ULID.');
        }

        return new self(self::IMAGE_PREFIX, strtoupper($assetId), true);
    }

    public static function legacy(string $identifier, bool $explicitPrefix = true): self
    {
        if (preg_match(self::LEGACY_IDENTIFIER_PATTERN, $identifier) !== 1) {
            throw new InvalidArgumentException('Legacy asset identifier is malformed.');
        }

        return new self(self::LEGACY_PREFIX, $identifier, $explicitPrefix);
    }

    public function prefix(): string
    {
        return $this->prefix;
    }

    public function identifier(): string
    {
        return $this->identifier;
    }

    public function assetId(): ?string
    {
        return $this->isImage() ? $this->identifier : null;
    }

    public function isImage(): bool
    {
        return $this->prefix === self::IMAGE_PREFIX;
    }

    public function isLegacy(): bool
    {
        return $this->prefix === self::LEGACY_PREFIX;
    }

    public function hasExplicitPrefix(): bool
    {
        return $this->explicitPrefix;
    }

    public function serialize(): string
    {
        if (! $this->explicitPrefix && $this->isLegacy()) {
            return $this->identifier;
        }

        return $this->prefix.':'.$this->identifier;
    }

    public function canonical(): string
    {
        return $this->prefix.':'.$this->identifier;
    }

    public function __toString(): string
    {
        return $this->serialize();
    }
}

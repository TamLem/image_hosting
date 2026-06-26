<?php

namespace Tests\Unit;

use App\Services\Media\AssetReference;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AssetReferenceTest extends TestCase
{
    private const ASSET_ID = '01JNXQZJ9Z6K6GQJ31C6BVPG1M';

    public function test_it_parses_and_serializes_an_image_reference(): void
    {
        $reference = AssetReference::parse('img:'.strtolower(self::ASSET_ID));

        $this->assertTrue($reference->isImage());
        $this->assertFalse($reference->isLegacy());
        $this->assertSame(self::ASSET_ID, $reference->assetId());
        $this->assertSame('img:'.self::ASSET_ID, (string) $reference);
    }

    public function test_it_parses_prefixed_and_unprefixed_legacy_references(): void
    {
        $prefixed = AssetReference::parse('cf:legacy_image-123');
        $unprefixed = AssetReference::parse('legacy_image-123');

        $this->assertTrue($prefixed->isLegacy());
        $this->assertSame('legacy_image-123', $prefixed->identifier());
        $this->assertSame('cf:legacy_image-123', (string) $prefixed);

        $this->assertTrue($unprefixed->isLegacy());
        $this->assertFalse($unprefixed->hasExplicitPrefix());
        $this->assertSame('legacy_image-123', (string) $unprefixed);
        $this->assertSame('cf:legacy_image-123', $unprefixed->canonical());
    }

    #[DataProvider('malformedReferences')]
    public function test_it_rejects_malformed_or_unsafe_references(string $value): void
    {
        $this->expectException(InvalidArgumentException::class);

        AssetReference::parse($value);
    }

    public static function malformedReferences(): array
    {
        return [
            'empty' => [''],
            'whitespace' => [' legacy-id'],
            'missing image id' => ['img:'],
            'invalid image ULID' => ['img:not-a-ulid'],
            'missing legacy id' => ['cf:'],
            'unsupported prefix' => ['s3:object'],
            'path traversal' => ['../secret'],
            'slash' => ['folder/image'],
            'backslash' => ['folder\\image'],
            'query string' => ['image?token=secret'],
            'control character' => ["image\nname"],
        ];
    }
}

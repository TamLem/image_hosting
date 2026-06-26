<?php

namespace Tests\Unit;

use App\Services\Media\AssetStoragePath;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AssetStoragePathTest extends TestCase
{
    private const ASSET_ID = '01JNXQZJ9Z6K6GQJ31C6BVPG1M';

    public function test_it_generates_deterministic_disk_relative_paths(): void
    {
        $this->assertSame(
            self::ASSET_ID.'/source',
            AssetStoragePath::privateSource(strtolower(self::ASSET_ID)),
        );
        $this->assertSame(
            self::ASSET_ID.'/preview-card.webp',
            AssetStoragePath::temporaryVariant(self::ASSET_ID, 'preview-card', 'webp'),
        );
        $this->assertSame(
            self::ASSET_ID.'/upload',
            AssetStoragePath::temporarySource(self::ASSET_ID),
        );
        $this->assertSame(
            self::ASSET_ID.'/preview-card.jpg',
            AssetStoragePath::publicVariant(self::ASSET_ID, 'preview-card', 'jpg'),
        );
        $this->assertSame(
            self::ASSET_ID.'/preview-card.png',
            AssetStoragePath::publicVariant(self::ASSET_ID, 'preview-card', 'png'),
        );
    }

    #[DataProvider('unsafePathInputs')]
    public function test_it_rejects_unsafe_path_inputs(
        string $assetId,
        string $variant,
        string $format,
    ): void {
        $this->expectException(InvalidArgumentException::class);

        AssetStoragePath::publicVariant($assetId, $variant, $format);
    }

    public static function unsafePathInputs(): array
    {
        return [
            'invalid asset id' => ['../asset', 'thumbnail', 'webp'],
            'path traversal variant' => [self::ASSET_ID, '../source', 'webp'],
            'uppercase variant' => [self::ASSET_ID, 'Product-Card', 'webp'],
            'variant underscore' => [self::ASSET_ID, 'product_card', 'webp'],
            'unsupported format' => [self::ASSET_ID, 'thumbnail', 'gif'],
            'format path suffix' => [self::ASSET_ID, 'thumbnail', 'jpg/../../x'],
        ];
    }
}

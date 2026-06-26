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
            AssetStoragePath::temporaryVariant(self::ASSET_ID, 'preview-card'),
        );
        $this->assertSame(
            self::ASSET_ID.'/upload',
            AssetStoragePath::temporarySource(self::ASSET_ID),
        );
        $this->assertSame(
            self::ASSET_ID.'/source.webp',
            AssetStoragePath::publicOriginal(self::ASSET_ID),
        );
    }

    #[DataProvider('unsafePathInputs')]
    public function test_it_rejects_unsafe_path_inputs(
        string $assetId,
        string $variant,
    ): void {
        $this->expectException(InvalidArgumentException::class);

        AssetStoragePath::publicVariant($assetId, $variant);
    }

    public static function unsafePathInputs(): array
    {
        return [
            'invalid asset id' => ['../asset', 'thumbnail'],
            'path traversal variant' => [self::ASSET_ID, '../source'],
            'uppercase variant' => [self::ASSET_ID, 'Product-Card'],
            'variant underscore' => [self::ASSET_ID, 'product_card'],
        ];
    }
}

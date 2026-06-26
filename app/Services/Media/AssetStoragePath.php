<?php

namespace App\Services\Media;

use Illuminate\Support\Str;
use InvalidArgumentException;

final class AssetStoragePath
{
    /**
     * Paths are relative to the image_sources disk root.
     */
    public static function privateSource(string $assetId): string
    {
        return self::assetId($assetId).'/source';
    }

    /**
     * Paths are relative to the image_public disk root.
     */
    public static function publicOriginal(string $assetId): string
    {
        return self::assetId($assetId).'/source.webp';
    }

    /**
     * Paths are relative to the image_temp disk root.
     */
    public static function temporarySource(string $assetId): string
    {
        return self::assetId($assetId).'/upload';
    }

    /**
     * Paths are relative to the image_temp disk root.
     */
    public static function temporaryVariant(
        string $assetId,
        string $variant,
    ): string {
        return self::variantPath($assetId, $variant);
    }

    /**
     * Paths are relative to the image_public disk root.
     */
    public static function publicVariant(
        string $assetId,
        string $variant,
    ): string {
        return self::variantPath($assetId, $variant);
    }

    public static function temporaryDirectory(string $assetId): string
    {
        return self::assetId($assetId);
    }

    public static function publicDirectory(string $assetId): string
    {
        return self::assetId($assetId);
    }

    private static function variantPath(
        string $assetId,
        string $variant,
    ): string {
        return sprintf(
            '%s/%s.webp',
            self::publicDirectory($assetId),
            self::variant($variant),
        );
    }

    private static function assetId(string $assetId): string
    {
        if (! Str::isUlid($assetId)) {
            throw new InvalidArgumentException('Asset identifier must be a valid ULID.');
        }

        return strtoupper($assetId);
    }

    private static function variant(string $variant): string
    {
        if (
            strlen($variant) > 64
            || preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/D', $variant) !== 1
        ) {
            throw new InvalidArgumentException('Variant must be a safe lowercase slug.');
        }

        return $variant;
    }
}

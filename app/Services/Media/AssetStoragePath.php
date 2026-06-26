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
        return self::assetId($assetId).'/original.webp';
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
        string $format,
    ): string {
        return self::variantPath($assetId, $variant, $format);
    }

    /**
     * Paths are relative to the image_public disk root.
     */
    public static function publicVariant(
        string $assetId,
        string $variant,
        string $format,
    ): string {
        return self::variantPath($assetId, $variant, $format);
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
        string $format,
    ): string {
        return sprintf(
            '%s/%s.%s',
            self::publicDirectory($assetId),
            self::variant($variant),
            self::format($format),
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

    private static function format(string $format): string
    {
        if (! in_array($format, ['webp', 'jpg', 'png'], true)) {
            throw new InvalidArgumentException('Variant format must be webp, jpg, or png.');
        }

        return $format;
    }
}

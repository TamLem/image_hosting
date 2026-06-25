<?php

namespace App\Services\System;

use RuntimeException;
use Throwable;

class ImageProcessorProbe
{
    /**
     * @return array{ready: bool, driver: string|null, webp: bool, detail: string|null}
     */
    public function inspect(): array
    {
        $preferred = strtolower((string) config('image_service.processor.preferred_driver', 'imagick'));
        $drivers = array_values(array_unique([$preferred, 'imagick', 'gd']));
        $failures = [];

        foreach ($drivers as $driver) {
            try {
                $this->assertDriverCanRoundTripWebp($driver);

                return [
                    'ready' => true,
                    'driver' => $driver,
                    'webp' => true,
                    'detail' => null,
                ];
            } catch (Throwable $exception) {
                $failures[] = sprintf('%s: %s', $driver, $exception->getMessage());
            }
        }

        return [
            'ready' => false,
            'driver' => null,
            'webp' => false,
            'detail' => implode('; ', $failures),
        ];
    }

    private function assertDriverCanRoundTripWebp(string $driver): void
    {
        match ($driver) {
            'imagick' => $this->assertImagickCanRoundTripWebp(),
            'gd' => $this->assertGdCanRoundTripWebp(),
            default => throw new RuntimeException('Unsupported driver.'),
        };
    }

    private function assertImagickCanRoundTripWebp(): void
    {
        if (! extension_loaded('imagick') || ! class_exists(\Imagick::class)) {
            throw new RuntimeException('Extension is not loaded.');
        }

        if (\Imagick::queryFormats('WEBP') === []) {
            throw new RuntimeException('WebP codec is unavailable.');
        }

        $image = new \Imagick;

        try {
            $image->newImage(1, 1, new \ImagickPixel('white'));
            $image->setImageFormat('webp');
            $encoded = $image->getImagesBlob();

            $decoded = new \Imagick;
            $decoded->readImageBlob($encoded);

            if ($decoded->getImageWidth() !== 1 || $decoded->getImageHeight() !== 1) {
                throw new RuntimeException('WebP round-trip dimensions differ.');
            }

            $decoded->clear();
            $decoded->destroy();
        } finally {
            $image->clear();
            $image->destroy();
        }
    }

    private function assertGdCanRoundTripWebp(): void
    {
        if (! extension_loaded('gd') || ! function_exists('imagewebp')) {
            throw new RuntimeException('Extension or WebP support is unavailable.');
        }

        $image = imagecreatetruecolor(1, 1);

        if ($image === false) {
            throw new RuntimeException('Could not allocate an image.');
        }

        ob_start();

        try {
            if (! imagewebp($image)) {
                throw new RuntimeException('Could not encode WebP.');
            }

            $encoded = ob_get_contents();
        } finally {
            ob_end_clean();
            imagedestroy($image);
        }

        if (! is_string($encoded) || $encoded === '') {
            throw new RuntimeException('WebP encoder returned no bytes.');
        }

        $decoded = imagecreatefromstring($encoded);

        if ($decoded === false) {
            throw new RuntimeException('Could not decode generated WebP.');
        }

        imagedestroy($decoded);
    }
}

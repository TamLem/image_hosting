<?php

namespace App\Services\Media;

use Imagick;
use ImagickException;
use ImagickPixel;

final class ImageProcessor
{
    /**
     * @return array{width: int, height: int, mime: string, bytes: int, checksum: string, transparent: bool}
     */
    public function inspect(string $bytes): array
    {
        $image = $this->readSingleFrame($bytes);

        try {
            $this->normalizeOrientation($image);

            return [
                'width' => $image->getImageWidth(),
                'height' => $image->getImageHeight(),
                'mime' => $this->mimeForFormat($image->getImageFormat()),
                'bytes' => strlen($bytes),
                'checksum' => hash('sha256', $bytes),
                'transparent' => $this->hasTransparency($image),
            ];
        } finally {
            $image->clear();
            $image->destroy();
        }
    }

    /**
     * @param  array<string, mixed>  $variant
     */
    public function process(string $bytes, array $variant, string $format): ProcessedImage
    {
        $image = $this->readSingleFrame($bytes);

        try {
            $this->normalizeOrientation($image);
            $image->stripImage();
            $image = $this->resize($image, $variant);
            $this->encode($image, $variant, $format);

            return new ProcessedImage(
                $image->getImagesBlob(),
                $image->getImageWidth(),
                $image->getImageHeight(),
                $format,
            );
        } finally {
            $image->clear();
            $image->destroy();
        }
    }

    public function canonical(string $bytes, int $quality = 82): ProcessedImage
    {
        $image = $this->readSingleFrame($bytes);

        try {
            $this->normalizeOrientation($image);
            $image->stripImage();
            $image->setImageFormat('webp');
            $image->setImageCompressionQuality($quality);

            return new ProcessedImage(
                $image->getImagesBlob(),
                $image->getImageWidth(),
                $image->getImageHeight(),
                'webp',
            );
        } finally {
            $image->clear();
            $image->destroy();
        }
    }

    private function readSingleFrame(string $bytes): Imagick
    {
        if (! extension_loaded('imagick')) {
            throw new ImageProcessingException('processor_unavailable', 'Imagick is not installed.');
        }

        try {
            $image = new Imagick;
            $image->readImageBlob($bytes);
        } catch (ImagickException $exception) {
            throw new ImageProcessingException('decode_failed', 'The uploaded image could not be decoded.');
        }

        if ($image->getNumberImages() !== 1) {
            $image->clear();
            $image->destroy();

            throw new ImageProcessingException('animated_image', 'Animated or multi-frame images are not supported.');
        }

        return $image;
    }

    private function normalizeOrientation(Imagick $image): void
    {
        if (method_exists($image, 'autoOrient')) {
            $image->autoOrient();

            return;
        }

        if (method_exists($image, 'autoOrientImage')) {
            $image->autoOrientImage();
        }
    }

    /**
     * @param  array<string, mixed>  $variant
     */
    private function resize(Imagick $image, array $variant): Imagick
    {
        $targetWidth = (int) $variant['width'];
        $targetHeight = (int) $variant['height'];
        $allowUpscale = (bool) ($variant['allow_upscale'] ?? false);
        $fit = (string) $variant['fit'];

        $sourceWidth = $image->getImageWidth();
        $sourceHeight = $image->getImageHeight();

        if (! $allowUpscale && $sourceWidth <= $targetWidth && $sourceHeight <= $targetHeight) {
            return $image;
        }

        if ($fit === 'contain') {
            $image->thumbnailImage($targetWidth, $targetHeight, true, true);

            return $image;
        }

        $scale = max($targetWidth / $sourceWidth, $targetHeight / $sourceHeight);

        if (! $allowUpscale) {
            $scale = min($scale, 1.0);
        }

        $resizeWidth = max(1, (int) round($sourceWidth * $scale));
        $resizeHeight = max(1, (int) round($sourceHeight * $scale));

        $image->resizeImage($resizeWidth, $resizeHeight, Imagick::FILTER_LANCZOS, 1);

        if ($resizeWidth > $targetWidth || $resizeHeight > $targetHeight) {
            $cropWidth = min($targetWidth, $resizeWidth);
            $cropHeight = min($targetHeight, $resizeHeight);
            $x = max(0, (int) floor(($resizeWidth - $cropWidth) / 2));
            $y = max(0, (int) floor(($resizeHeight - $cropHeight) / 2));

            $image->cropImage($cropWidth, $cropHeight, $x, $y);
            $image->setImagePage(0, 0, 0, 0);
        }

        return $image;
    }

    /**
     * @param  array<string, mixed>  $variant
     */
    private function encode(Imagick $image, array $variant, string $format): void
    {
        if ($format === 'webp') {
            $image->setImageFormat('webp');
            $image->setImageCompressionQuality((int) $variant['webp_quality']);

            return;
        }

        if ($format === 'png') {
            $image->setImageFormat('png');
            $image->setImageCompressionQuality((int) $variant['png_compression']);

            return;
        }

        $image->setImageBackgroundColor(new ImagickPixel('white'));
        if (defined(Imagick::class.'::ALPHACHANNEL_REMOVE')) {
            $image->setImageAlphaChannel(Imagick::ALPHACHANNEL_REMOVE);
        }
        $image->setImageFormat('jpeg');
        $image->setImageCompressionQuality((int) $variant['jpeg_quality']);
    }

    private function hasTransparency(Imagick $image): bool
    {
        return (bool) $image->getImageAlphaChannel();
    }

    private function mimeForFormat(string $format): string
    {
        return match (strtolower($format)) {
            'jpeg', 'jpg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            default => throw new ImageProcessingException('unsupported_media_type', 'Unsupported image type.'),
        };
    }
}

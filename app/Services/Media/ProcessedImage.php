<?php

namespace App\Services\Media;

final readonly class ProcessedImage
{
    public function __construct(
        public string $bytes,
        public int $width,
        public int $height,
        public string $format,
    ) {}
}

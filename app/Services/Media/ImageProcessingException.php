<?php

namespace App\Services\Media;

use RuntimeException;

final class ImageProcessingException extends RuntimeException
{
    public function __construct(
        public readonly string $codeName,
        string $message,
    ) {
        parent::__construct($message);
    }
}

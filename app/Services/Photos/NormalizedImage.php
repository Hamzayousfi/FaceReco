<?php

namespace App\Services\Photos;

final readonly class NormalizedImage
{
    public function __construct(
        public string $bytes,
        public string $thumbnailBytes,
        public int $width,
        public int $height,
    ) {}
}

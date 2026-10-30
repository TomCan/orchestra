<?php

namespace App\Storage;

final readonly class StoredFile
{
    public function __construct(
        public string $path,
        public int $size,
        public \DateTimeImmutable $modifiedAt,
    ) {
    }
}

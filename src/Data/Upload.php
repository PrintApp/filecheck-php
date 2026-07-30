<?php

declare(strict_types=1);

namespace Filecheck\Data;

final class Upload
{
    public function __construct(
        public readonly string $fileRef,
        public readonly int $maxBytes,
        public readonly int $expiresIn,
    ) {
    }
}

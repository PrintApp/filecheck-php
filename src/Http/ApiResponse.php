<?php

declare(strict_types=1);

namespace Filecheck\Http;

final class ApiResponse
{
    /**
     * @param array<string, string> $headers Lowercase header names.
     */
    public function __construct(
        public readonly int $status,
        public readonly array $headers,
        public readonly string $body,
    ) {
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }
}

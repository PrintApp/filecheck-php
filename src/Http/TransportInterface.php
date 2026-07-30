<?php

declare(strict_types=1);

namespace Filecheck\Http;

interface TransportInterface
{
    /**
     * Perform the request. Returns for ANY HTTP status; throws
     * {@see \Filecheck\Exception\ConnectionException} only when no response
     * was produced at all (network failure, timeout).
     *
     * @param array<string, string> $headers
     */
    public function request(string $method, string $url, array $headers, ?string $body): ApiResponse;
}

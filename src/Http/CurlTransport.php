<?php

declare(strict_types=1);

namespace Filecheck\Http;

use Filecheck\Exception\ConnectionException;

/**
 * Bundled fallback transport (ext-curl). Used when no PSR-18 client is
 * available. TLS peer verification is always ON.
 */
final class CurlTransport implements TransportInterface
{
    public function __construct(private readonly int $timeoutSeconds = 60)
    {
    }

    public function request(string $method, string $url, array $headers, ?string $body): ApiResponse
    {
        if ($method === '') {
            throw new ConnectionException('HTTP method must not be empty');
        }
        if (!\function_exists('curl_init')) {
            throw new ConnectionException(
                'ext-curl is not available; install a PSR-18 client (e.g. guzzlehttp/guzzle) or enable curl',
            );
        }

        $handle = curl_init($url);
        if ($handle === false) {
            throw new ConnectionException("Unable to initialise cURL for {$url}");
        }

        $headerLines = [];
        foreach ($headers as $name => $value) {
            $headerLines[] = "{$name}: {$value}";
        }

        $responseHeaders = [];
        curl_setopt_array($handle, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headerLines,
            CURLOPT_TIMEOUT => $this->timeoutSeconds,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HEADERFUNCTION => static function (\CurlHandle $ch, string $line) use (&$responseHeaders): int {
                $parts = explode(':', $line, 2);
                if (\count($parts) === 2) {
                    $responseHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
                }

                return \strlen($line);
            },
        ]);
        if ($body !== null) {
            curl_setopt($handle, CURLOPT_POSTFIELDS, $body);
        }

        $responseBody = curl_exec($handle);
        if ($responseBody === false) {
            $error = curl_error($handle);
            curl_close($handle);
            throw new ConnectionException("Request to {$url} failed: {$error}");
        }

        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        curl_close($handle);

        return new ApiResponse($status, $responseHeaders, (string) $responseBody);
    }
}

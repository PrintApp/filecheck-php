<?php

declare(strict_types=1);

namespace Filecheck\Http;

use Filecheck\Exception\ApiException;
use Filecheck\Exception\AuthenticationException;
use Filecheck\Exception\ConnectionException;
use Filecheck\Exception\FilecheckException;
use Filecheck\Exception\InvalidRequestException;
use Filecheck\Exception\NotFoundException;
use Filecheck\Exception\RateLimitException;

/**
 * Bound transport + auth + retry policy. All services go through this.
 *
 * Retries: the API supports no idempotency keys, so ONLY idempotent (GET)
 * requests are ever auto-retried — a retried POST /jobs would create and
 * bill a duplicate job.
 */
final class Requestor
{
    private const RETRYABLE_STATUSES = [429, 502, 503, 504];
    private const BASE_DELAY_MS = 500;
    private const MAX_DELAY_MS = 8000;

    /** @var callable(int): void milliseconds sleeper, injectable for tests */
    private $sleeper;

    public function __construct(
        private readonly TransportInterface $transport,
        private readonly string $baseUrl,
        private readonly string $secretKey,
        private readonly int $maxRetries,
        ?callable $sleeper = null,
    ) {
        $this->sleeper = $sleeper ?? static function (int $ms): void {
            usleep($ms * 1000);
        };
    }

    /**
     * Request + parse. Throws a typed FilecheckException on any non-2xx.
     *
     * @param array<string, string|int|bool|null> $query
     * @return array{status: int, data: array<mixed>}
     */
    public function json(string $method, string $path, array $query = [], mixed $body = null, ?bool $idempotent = null): array
    {
        $response = $this->send($method, $path, $query, $body, $idempotent ?? ($method === 'GET'));
        $requestId = $response->header('apigw-requestid');

        if ($response->status < 200 || $response->status >= 300) {
            throw self::errorFromResponse($response->status, $response->body, $requestId);
        }

        $data = json_decode($response->body, true);
        if (!\is_array($data)) {
            throw self::errorFromResponse($response->status, $response->body, $requestId);
        }

        return ['status' => $response->status, 'data' => $data];
    }

    /** Raw transport access (no auth header, no retries) — used for the S3 upload leg. */
    public function transport(): TransportInterface
    {
        return $this->transport;
    }

    /**
     * @param array<string, string|int|bool|null> $query
     */
    private function send(string $method, string $path, array $query, mixed $body, bool $idempotent): ApiResponse
    {
        $url = $this->baseUrl . $path;
        $queryParts = [];
        foreach ($query as $key => $value) {
            if ($value === null) {
                continue;
            }
            $queryParts[$key] = \is_bool($value) ? ($value ? 'true' : 'false') : (string) $value;
        }
        if ($queryParts !== []) {
            $url .= '?' . http_build_query($queryParts);
        }

        $headers = [
            'authorization' => 'Bearer ' . $this->secretKey,
            'accept' => 'application/json',
            'user-agent' => 'filecheck-php/' . \Filecheck\FilecheckClient::VERSION,
        ];
        $encoded = null;
        if ($body !== null) {
            $headers['content-type'] = 'application/json';
            $encoded = json_encode($body, JSON_THROW_ON_ERROR);
        }

        $attempts = $idempotent ? $this->maxRetries + 1 : 1;
        $lastException = null;

        for ($attempt = 0; $attempt < $attempts; $attempt++) {
            try {
                $response = $this->transport->request($method, $url, $headers, $encoded);
            } catch (ConnectionException $e) {
                $lastException = $e;
                if ($attempt === $attempts - 1) {
                    throw $e;
                }
                ($this->sleeper)($this->backoffDelayMs($attempt, null));
                continue;
            }

            if (\in_array($response->status, self::RETRYABLE_STATUSES, true) && $attempt < $attempts - 1) {
                ($this->sleeper)($this->backoffDelayMs($attempt, $response));
                continue;
            }

            return $response;
        }

        throw $lastException ?? new ConnectionException("Request to {$url} failed");
    }

    /** Full-jitter exponential backoff, honoring Retry-After when present. */
    private function backoffDelayMs(int $attempt, ?ApiResponse $response): int
    {
        $retryAfter = $response?->header('retry-after');
        if ($retryAfter !== null && is_numeric($retryAfter) && (float) $retryAfter >= 0) {
            return (int) min((float) $retryAfter * 1000, 30000);
        }
        $cap = min(self::MAX_DELAY_MS, self::BASE_DELAY_MS * (2 ** $attempt));

        return random_int(0, $cap);
    }

    public static function errorFromResponse(int $status, string $bodyText, ?string $requestId = null): FilecheckException
    {
        $body = json_decode($bodyText, true);
        $message = \is_array($body) && \is_string($body['message'] ?? null)
            ? $body['message']
            : "Request failed with status {$status}";
        $parsedBody = \is_array($body) ? $body : null;

        return match (true) {
            $status === 401 || $status === 403 => new AuthenticationException($message, $status, $requestId, $parsedBody),
            $status === 400 => new InvalidRequestException($message, $status, $requestId, $parsedBody),
            $status === 404 => new NotFoundException($message, $status, $requestId, $parsedBody),
            $status === 429 => new RateLimitException($message, $status, $requestId, $parsedBody),
            default => new ApiException($message, $status, $requestId, $parsedBody),
        };
    }
}

<?php

declare(strict_types=1);

namespace Filecheck\Tests\Support;

use Filecheck\Http\ApiResponse;
use Filecheck\Http\TransportInterface;

final class MockTransport implements TransportInterface
{
    /** @var list<array{method: string, url: string, headers: array<string, string>, body: ?string}> */
    public array $requests = [];

    /** @var list<ApiResponse|\Throwable> */
    private array $queue = [];

    public function queue(int $status, string $body = '', array $headers = []): self
    {
        $this->queue[] = new ApiResponse($status, array_change_key_case($headers), $body);

        return $this;
    }

    public function queueFixture(int $status, string $fixtureName): self
    {
        return $this->queue($status, self::fixture($fixtureName));
    }

    public function queueThrow(\Throwable $e): self
    {
        $this->queue[] = $e;

        return $this;
    }

    public function request(string $method, string $url, array $headers, ?string $body): ApiResponse
    {
        $this->requests[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $body];
        $next = array_shift($this->queue);
        if ($next === null) {
            throw new \LogicException("MockTransport queue empty (request: {$method} {$url})");
        }
        if ($next instanceof \Throwable) {
            throw $next;
        }

        return $next;
    }

    public static function fixture(string $name): string
    {
        $path = \dirname(__DIR__, 2) . '/fixtures/' . $name;
        $contents = file_get_contents($path);
        if ($contents === false) {
            throw new \RuntimeException("Missing fixture: {$path}");
        }

        return $contents;
    }

    /**
     * @return array<mixed>
     */
    public static function fixtureJson(string $name): array
    {
        return json_decode(self::fixture($name), true, 512, JSON_THROW_ON_ERROR);
    }

    public function lastBody(): array
    {
        $last = end($this->requests);

        return $last === false || $last['body'] === null ? [] : json_decode($last['body'], true);
    }
}

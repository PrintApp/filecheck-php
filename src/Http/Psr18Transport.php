<?php

declare(strict_types=1);

namespace Filecheck\Http;

use Filecheck\Exception\ConnectionException;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * PSR-18 transport. Lets frameworks inject their own HTTP client (Guzzle,
 * Symfony HttpClient, …). Factories are auto-discovered via
 * php-http/discovery when installed.
 */
final class Psr18Transport implements TransportInterface
{
    public function __construct(
        private readonly ClientInterface $client,
        private readonly RequestFactoryInterface $requestFactory,
        private readonly StreamFactoryInterface $streamFactory,
    ) {
    }

    /**
     * Build from just a PSR-18 client, discovering PSR-17 factories.
     */
    public static function fromClient(ClientInterface $client): self
    {
        if (!class_exists(\Http\Discovery\Psr17FactoryDiscovery::class)) {
            throw new ConnectionException(
                'PSR-17 factories are required to use a PSR-18 client; install php-http/discovery ' .
                '(composer require php-http/discovery) or construct Psr18Transport with explicit factories',
            );
        }

        return new self(
            $client,
            \Http\Discovery\Psr17FactoryDiscovery::findRequestFactory(),
            \Http\Discovery\Psr17FactoryDiscovery::findStreamFactory(),
        );
    }

    /**
     * Discover both the client and the factories (php-http/discovery).
     */
    public static function discover(): ?self
    {
        if (!class_exists(\Http\Discovery\Psr18ClientDiscovery::class)) {
            return null;
        }

        try {
            return new self(
                \Http\Discovery\Psr18ClientDiscovery::find(),
                \Http\Discovery\Psr17FactoryDiscovery::findRequestFactory(),
                \Http\Discovery\Psr17FactoryDiscovery::findStreamFactory(),
            );
        } catch (\Throwable) {
            return null;
        }
    }

    public function request(string $method, string $url, array $headers, ?string $body): ApiResponse
    {
        $request = $this->requestFactory->createRequest($method, $url);
        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }
        if ($body !== null) {
            $request = $request->withBody($this->streamFactory->createStream($body));
        }

        try {
            $response = $this->client->sendRequest($request);
        } catch (ClientExceptionInterface $e) {
            throw new ConnectionException("Request to {$url} failed: {$e->getMessage()}");
        }

        $responseHeaders = [];
        foreach ($response->getHeaders() as $name => $values) {
            $responseHeaders[strtolower($name)] = implode(', ', $values);
        }

        return new ApiResponse(
            $response->getStatusCode(),
            $responseHeaders,
            (string) $response->getBody(),
        );
    }
}

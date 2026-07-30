<?php

declare(strict_types=1);

namespace Filecheck\Tests\Unit;

use Filecheck\Exception\ApiException;
use Filecheck\Exception\AuthenticationException;
use Filecheck\Exception\ConnectionException;
use Filecheck\Exception\InvalidRequestException;
use Filecheck\Exception\NotFoundException;
use Filecheck\Exception\RateLimitException;
use Filecheck\Tests\Support\TestCase;

final class ErrorsTest extends TestCase
{
    public function testApp400MapsToInvalidRequestWithServerMessage(): void
    {
        $this->transport->queueFixture(400, 'errors/app-400.json');
        try {
            $this->client(['max_retries' => 0])->jobs->retrieve('job_x');
            $this->fail('expected InvalidRequestException');
        } catch (InvalidRequestException $e) {
            $this->assertSame(400, $e->status);
            $this->assertIsArray($e->body);
            $this->assertTrue($e->body['error']);
        }
    }

    public function testApp404MapsToNotFound(): void
    {
        $this->transport->queueFixture(404, 'errors/app-404.json');
        $this->expectException(NotFoundException::class);
        $this->client(['max_retries' => 0])->jobs->retrieve('job_missing');
    }

    public function testGateway401BareMessageMapsToAuthentication(): void
    {
        $this->transport->queueFixture(401, 'errors/gw-401.json');
        try {
            $this->client(['max_retries' => 0])->jobs->retrieve('job_x');
            $this->fail('expected AuthenticationException');
        } catch (AuthenticationException $e) {
            $this->assertSame('Unauthorized', $e->getMessage());
        }
    }

    public function testGateway403MapsToAuthentication(): void
    {
        $this->transport->queueFixture(403, 'errors/gw-403.json');
        try {
            $this->client(['max_retries' => 0])->jobs->retrieve('job_x');
            $this->fail('expected AuthenticationException');
        } catch (AuthenticationException $e) {
            $this->assertSame(403, $e->status);
        }
    }

    public function test429MapsToRateLimit(): void
    {
        $this->transport->queue(429, '{"message":"Too Many Requests"}');
        $this->expectException(RateLimitException::class);
        $this->client(['max_retries' => 0])->jobs->retrieve('job_x');
    }

    public function testNonJsonHtml502MapsToApiException(): void
    {
        $this->transport->queueFixture(502, 'errors/html-502.txt');
        try {
            $this->client(['max_retries' => 0])->jobs->retrieve('job_x');
            $this->fail('expected ApiException');
        } catch (ApiException $e) {
            $this->assertSame(502, $e->status);
            $this->assertStringContainsString('status 502', $e->getMessage());
        }
    }

    public function testNetworkFailureSurfacesConnectionException(): void
    {
        $this->transport->queueThrow(new ConnectionException('socket hang up'));
        $this->expectException(ConnectionException::class);
        $this->client(['max_retries' => 0])->jobs->retrieve('job_x');
    }
}

<?php

declare(strict_types=1);

namespace Filecheck\Tests\Unit;

use Filecheck\Exception\AuthenticationException;
use Filecheck\FilecheckClient;
use Filecheck\Tests\Support\TestCase;

final class ClientTest extends TestCase
{
    public function testAcceptsSkKey(): void
    {
        $this->assertInstanceOf(FilecheckClient::class, $this->client());
    }

    public function testRejectsPkKeyNamingTheMistake(): void
    {
        try {
            new FilecheckClient('pk_01jf8n2q4vxw9k3m5p7r9t1v3x');
            $this->fail('expected AuthenticationException');
        } catch (AuthenticationException $e) {
            $this->assertStringContainsStringIgnoringCase('publishable key', $e->getMessage());
            $this->assertStringContainsStringIgnoringCase('secret key', $e->getMessage());
            $this->assertStringNotContainsString('pk_01jf8n2q4vxw9k3m5p7r9t1v3x', $e->getMessage());
        }
    }

    public function testRejectsEmptyAndMalformedKeys(): void
    {
        $this->expectException(AuthenticationException::class);
        new FilecheckClient('whatever');
    }

    public function testMaskKey(): void
    {
        $this->assertSame('sk_…cdef', FilecheckClient::maskKey(self::SK));
        $this->assertSame('sk_…', FilecheckClient::maskKey('sk_x'));
    }

    public function testSendsBearerAuthUserAgentAndBaseUrl(): void
    {
        $this->transport->queueFixture(200, 'job.full.json');
        $fc = $this->client(['base_url' => 'https://staging.api.filecheck.io/']);
        $fc->jobs->retrieve('job_1');

        $request = $this->transport->requests[0];
        $this->assertSame('https://staging.api.filecheck.io/jobs/job_1', $request['url']);
        $this->assertSame('Bearer ' . self::SK, $request['headers']['authorization']);
        $this->assertStringStartsWith('filecheck-php/', $request['headers']['user-agent']);
    }
}

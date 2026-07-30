<?php

declare(strict_types=1);

namespace Filecheck\Tests\Unit;

use Filecheck\Exception\ConnectionException;
use Filecheck\Exception\RateLimitException;
use Filecheck\Tests\Support\TestCase;

final class RetryTest extends TestCase
{
    public function testRetriesGetOn503ThenSucceeds(): void
    {
        $this->transport
            ->queue(503, '{"message":"Service Unavailable"}')
            ->queueFixture(200, 'job.full.json');

        $job = $this->client(['max_retries' => 2])->jobs->retrieve('job_1');
        $this->assertCount(2, $this->transport->requests);
        $this->assertSame('job_01jf8n2q4vxw9k3m5p7r9t1v3x', $job->id);
    }

    public function testRetriesGetOnConnectionFailure(): void
    {
        $this->transport
            ->queueThrow(new ConnectionException('socket hang up'))
            ->queueFixture(200, 'job.full.json');

        $this->client(['max_retries' => 1])->jobs->retrieve('job_1');
        $this->assertCount(2, $this->transport->requests);
    }

    public function testGivesUpAfterMaxRetries(): void
    {
        $this->transport->queue(429, '{}')->queue(429, '{}')->queue(429, '{}');

        try {
            $this->client(['max_retries' => 2])->jobs->retrieve('job_1');
            $this->fail('expected RateLimitException');
        } catch (RateLimitException) {
            $this->assertCount(3, $this->transport->requests);
        }
    }

    public function testNeverRetriesPostOn5xx(): void
    {
        $this->transport->queue(503, '{}');

        try {
            $this->client(['max_retries' => 5])->jobs->create([
                'sources' => [['url' => 'https://x.example/a.pdf', 'steps' => []]],
            ]);
            $this->fail('expected an exception');
        } catch (\Filecheck\Exception\FilecheckException) {
            $this->assertCount(1, $this->transport->requests);
        }
    }

    public function testNeverRetriesPostOnConnectionFailure(): void
    {
        $this->transport->queueThrow(new ConnectionException('socket hang up'));

        try {
            $this->client(['max_retries' => 5])->jobs->create([
                'sources' => [['url' => 'https://x.example/a.pdf', 'steps' => []]],
            ]);
            $this->fail('expected ConnectionException');
        } catch (ConnectionException) {
            $this->assertCount(1, $this->transport->requests);
        }
    }
}

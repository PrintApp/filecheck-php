<?php

declare(strict_types=1);

namespace Filecheck\Tests\Unit;

use Filecheck\Data\WebhookEvent;
use Filecheck\Exception\WebhookSignatureException;
use Filecheck\Tests\Support\MockTransport;
use Filecheck\Tests\Support\TestCase;
use Filecheck\Webhook\Webhooks;

final class WebhooksTest extends TestCase
{
    private const SECRET = 'whsec_test_secret';

    public function testThrowsWithoutSignatureUnlessVerifyFalse(): void
    {
        $raw = MockTransport::fixture('webhook.job-completed.json');
        try {
            Webhooks::constructEvent($raw);
            $this->fail('expected WebhookSignatureException');
        } catch (WebhookSignatureException $e) {
            $this->assertStringContainsString("'verify' => false", $e->getMessage());
        }
    }

    public function testParsesJobCompletedWithVerifyFalse(): void
    {
        $raw = MockTransport::fixture('webhook.job-completed.json');
        $event = Webhooks::constructEvent($raw, null, null, ['verify' => false]);

        $this->assertSame(WebhookEvent::TYPE_JOB_COMPLETED, $event->type);
        $this->assertFalse($event->verified);
        $this->assertSame('job_01jf8n2q4vxw9k3m5p7r9t1v3x', $event->payload['id']);
        $this->assertSame('pass', $event->payload['outcome']);
        $this->assertCount(2, $event->payload['tasks'][0]['steps']);
    }

    public function testVerifiesHmacSha256HexOverRawBody(): void
    {
        $raw = MockTransport::fixture('webhook.job-completed.json');
        $signature = Webhooks::computeSignature(self::SECRET, $raw);
        $event = Webhooks::constructEvent($raw, $signature, self::SECRET);

        $this->assertTrue($event->verified);
        $this->assertSame(WebhookEvent::TYPE_JOB_COMPLETED, $event->type);
    }

    public function testRejectsTamperedBody(): void
    {
        $raw = MockTransport::fixture('webhook.job-completed.json');
        $signature = Webhooks::computeSignature(self::SECRET, $raw);
        $tampered = str_replace('"pass"', '"fail"', $raw);

        $this->expectException(WebhookSignatureException::class);
        Webhooks::constructEvent($tampered, $signature, self::SECRET);
    }

    public function testRejectsWrongSignature(): void
    {
        $raw = MockTransport::fixture('webhook.job-completed.json');
        $this->expectException(WebhookSignatureException::class);
        Webhooks::constructEvent($raw, 'deadbeef', self::SECRET);
    }

    public function testDetectsJobCreated(): void
    {
        $raw = json_encode([
            'id' => 'job_1',
            'status' => 'pending',
            'taskCount' => 2,
            'created' => 1785308102000,
        ], JSON_THROW_ON_ERROR);
        $event = Webhooks::constructEvent($raw, null, null, ['verify' => false]);
        $this->assertSame(WebhookEvent::TYPE_JOB_CREATED, $event->type);
        $this->assertSame(2, $event->payload['taskCount']);
    }

    public function testUnknownPayloadFallsBack(): void
    {
        $event = Webhooks::constructEvent('{"hello":"world"}', null, null, ['verify' => false]);
        $this->assertSame(WebhookEvent::TYPE_UNKNOWN, $event->type);
    }

    public function testRejectsNonJsonBody(): void
    {
        $this->expectException(WebhookSignatureException::class);
        Webhooks::constructEvent('not json', null, null, ['verify' => false]);
    }
}

<?php

declare(strict_types=1);

namespace Filecheck\Tests\Unit;

use Filecheck\Tests\Support\MockTransport;
use Filecheck\Tests\Support\TestCase;

final class JobsTest extends TestCase
{
    public function testAsyncCreateDefault201LeanPendingTrueNoSyncFlag(): void
    {
        $this->transport->queueFixture(201, 'job.lean.json');
        $result = $this->client()->jobs->create([
            'sources' => [['url' => 'https://x.example/a.pdf', 'steps' => [['type' => 'preflight']]]],
        ]);

        $this->assertSame('https://api.filecheck.io/jobs', $this->transport->requests[0]['url']);
        $body = $this->transport->lastBody();
        $this->assertArrayNotHasKey('sync', $body);
        $this->assertArrayNotHasKey('wait', $body);
        $this->assertTrue($result->pending);
        $this->assertSame('pending', $result->job->status);
    }

    public function testWaitTrueCreateSendsSyncTrue200FullPendingFalse(): void
    {
        $this->transport->queueFixture(200, 'job.full.json');
        $result = $this->client()->jobs->create([
            'sources' => [['url' => 'https://x.example/a.pdf', 'steps' => [['type' => 'preflight']]]],
            'wait' => true,
        ]);

        $this->assertTrue($this->transport->lastBody()['sync']);
        $this->assertFalse($result->pending);
        $this->assertSame('reject', $result->job->onFailPolicy());
    }

    public function test202WithWaitContinuesPollingClientSide(): void
    {
        $running = MockTransport::fixtureJson('job.pending-202.json');
        $this->transport
            ->queueFixture(202, 'job.pending-202.json')
            ->queue(200, json_encode(['job' => $running['job']], JSON_THROW_ON_ERROR))
            ->queueFixture(200, 'job.full.json');

        $result = $this->client()->jobs->create([
            'sources' => [['url' => 'https://x.example/a.pdf', 'steps' => [['type' => 'preflight']]]],
            'wait' => true,
            'wait_timeout' => 30,
        ]);

        $this->assertCount(3, $this->transport->requests);
        $this->assertSame('GET', $this->transport->requests[1]['method']);
        $this->assertFalse($result->pending);
        $this->assertSame('done', $result->job->status);
    }

    public function test202WithZeroWaitTimeoutReturnsPendingWithoutPolling(): void
    {
        $this->transport->queueFixture(202, 'job.pending-202.json');
        $result = $this->client()->jobs->create([
            'sources' => [['url' => 'https://x.example/a.pdf', 'steps' => [['type' => 'preflight']]]],
            'wait' => true,
            'wait_timeout' => 0,
        ]);

        $this->assertCount(1, $this->transport->requests);
        $this->assertTrue($result->pending);
    }

    public function testValidateDefaultsToWaitAndInvertsAsyncFlag(): void
    {
        $this->transport->queueFixture(200, 'job.full.json');
        $this->client()->jobs->validate(['sources' => [['fileRef' => 'upload_1', 'profile' => ['1b']]]]);
        $this->assertArrayNotHasKey('async', $this->transport->lastBody());
        $this->assertSame('https://api.filecheck.io/jobs/validate', $this->transport->requests[0]['url']);

        $this->transport->queueFixture(201, 'job.lean.json');
        $this->client()->jobs->validate(['sources' => [['fileRef' => 'upload_1']], 'wait' => false]);
        $this->assertTrue($this->transport->lastBody()['async']);
    }

    public function testFixPreflightPreviewsDefaultToAsync(): void
    {
        foreach (['fix', 'preflight', 'previews'] as $method) {
            $this->transport->queueFixture(201, 'job.lean.json');
            $result = $this->client()->jobs->{$method}(['sources' => [['fileRef' => 'upload_1']]]);
            $request = end($this->transport->requests);
            $this->assertSame("https://api.filecheck.io/jobs/{$method}", $request['url']);
            $this->assertArrayNotHasKey('sync', $this->transport->lastBody());
            $this->assertTrue($result->pending);
        }
    }

    public function testRetrieveUnwrapsJobEnvelope(): void
    {
        $this->transport->queueFixture(200, 'job.full.json');
        $job = $this->client()->jobs->retrieve('job_01jf8n2q4vxw9k3m5p7r9t1v3x');
        $this->assertSame('job_01jf8n2q4vxw9k3m5p7r9t1v3x', $job->id);
        $this->assertSame('pass', $job->outcome);
        $this->assertCount(1, $job->tasks);
        $this->assertCount(3, $job->tasks[0]->steps);
    }

    public function testRetrieveRunsParsesUnwrappedEnvelope(): void
    {
        $this->transport->queueFixture(200, 'job.runs.json');
        $runs = $this->client()->jobs->retrieveRuns('job_01jf8n2q4vxw9k3m5p7r9t1v3x');
        $this->assertStringContainsString('expand=runs', $this->transport->requests[0]['url']);
        $this->assertSame('business-card.pdf', $runs->runs[0]->name);
        $this->assertTrue($runs->runs[0]->hasOutput);
        $this->assertStringContainsString('proof-1.png', $runs->runs[0]->proofUrls[0]);
    }

    public function testListAndIterate(): void
    {
        $this->transport->queueFixture(200, 'jobs.list.json');
        $page = $this->client()->jobs->list(['limit' => 20, 'next_key' => 'abc']);
        $this->assertStringContainsString('limit=20', $this->transport->requests[0]['url']);
        $this->assertStringContainsString('nextKey=abc', $this->transport->requests[0]['url']);
        $this->assertCount(2, $page->jobs);
        $this->assertNotNull($page->nextKey);

        $lastJob = MockTransport::fixtureJson('job.full.json')['job'];
        $lastJob['id'] = 'job_last';
        $this->transport
            ->queueFixture(200, 'jobs.list.json')
            ->queue(200, json_encode(['jobs' => [$lastJob], 'nextKey' => null], JSON_THROW_ON_ERROR));

        $ids = [];
        foreach ($this->client()->jobs->iterate() as $job) {
            $ids[] = $job->id;
        }
        $this->assertCount(3, $ids);
        $this->assertSame('job_last', $ids[2]);
    }

    public function testDeleteIssuesDelete(): void
    {
        $this->transport->queue(200, '{"id":"job_1","taskIds":["task_1"]}');
        $result = $this->client()->jobs->delete('job_1');
        $this->assertSame('DELETE', $this->transport->requests[0]['method']);
        $this->assertSame(['task_1'], $result['taskIds']);
    }

    public function testWaitUntilTerminalPolls(): void
    {
        $running = MockTransport::fixtureJson('job.pending-202.json');
        $this->transport
            ->queue(200, json_encode(['job' => $running['job']], JSON_THROW_ON_ERROR))
            ->queueFixture(200, 'job.full.json');

        $job = $this->client()->jobs->waitUntilTerminal('job_1');
        $this->assertSame('done', $job->status);
        $this->assertCount(2, $this->transport->requests);
    }

    public function testLibraryEnvelopeKeysIncludingPresets(): void
    {
        $this->transport->queue(200, '{"workflows":[{"id":"wf_1"}]}');
        $this->assertSame([['id' => 'wf_1']], $this->client()->workflows->all());

        $this->transport->queue(200, '{"presets":[{"id":"opt_1"}]}');
        $fc = $this->client();
        $this->assertSame([['id' => 'opt_1']], $fc->optimizePresets->all());
        $request = end($this->transport->requests);
        $this->assertSame('https://api.filecheck.io/optimize-presets', $request['url']);

        $this->transport->queue(200, '{"workflow":{"id":"wf_1"}}');
        $this->assertSame(['id' => 'wf_1'], $this->client()->workflows->get('wf_1'));
    }

    public function testOrdersPostsToOrdersId(): void
    {
        $this->transport->queue(200, '{"success":true,"affectedJobIds":["job_1"]}');
        $result = $this->client()->orders->create('order_55', ['status' => 'paid']);
        $this->assertSame('https://api.filecheck.io/orders/order_55', $this->transport->requests[0]['url']);
        $this->assertSame(['job_1'], $result['affectedJobIds']);
    }
}

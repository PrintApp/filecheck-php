<?php

declare(strict_types=1);

namespace Filecheck\Tests\Unit;

use Filecheck\Data\Job;
use Filecheck\Tests\Support\TestCase;
use Filecheck\VerifyResolver;

final class VerifyTest extends TestCase
{
    /**
     * Mirrors intakeStatusFor() in filecheck/packages/core/src/data/job/display.js.
     *
     * @return array<string, array{0: array<?string>, 1: ?string, 2: string, 3: bool}>
     */
    public static function truthTable(): array
    {
        return [
            'pass/reject → ready' => [['pass'], 'reject', 'ready', true],
            'all pass → ready' => [['pass', 'pass'], 'reject', 'ready', true],
            'warn/reject → partial' => [['warn'], 'reject', 'partial', true],
            'pass+warn → partial' => [['pass', 'warn'], 'reject', 'partial', true],
            'fail/reject → rejected' => [['fail'], 'reject', 'rejected', false],
            'mixed/reject → rejected' => [['mixed'], 'reject', 'rejected', false],
            'pass+fail/reject → rejected' => [['pass', 'fail'], 'reject', 'rejected', false],
            'fail/accept_with_warnings → partial' => [['fail'], 'accept_with_warnings', 'partial', true],
            'fail/manual_review → partial' => [['fail'], 'manual_review', 'partial', true],
            'mixed/accept → partial' => [['mixed'], 'accept_with_warnings', 'partial', true],
            'fixed+unchanged+na → ready' => [['fixed', 'unchanged', 'na'], 'reject', 'ready', true],
            'fail/no policy → rejected (default)' => [['fail'], null, 'rejected', false],
            'null outcomes → ready' => [[null], 'reject', 'ready', true],
        ];
    }

    /**
     * @dataProvider truthTable
     * @param array<?string> $outcomes
     */
    public function testTruthTable(array $outcomes, ?string $onFail, string $state, bool $ok): void
    {
        $body = json_decode(self::verifyJobBody($outcomes, $onFail), true);
        $result = VerifyResolver::resolve(Job::fromArray($body['job']));

        $this->assertSame($state, $result->state);
        $this->assertSame($ok, $result->ok);
        if (!$ok) {
            $this->assertSame('cannot_proceed', $result->reason);
        }
    }

    public function testPolicyOptionOverridesSummaryPolicy(): void
    {
        $body = json_decode(self::verifyJobBody(['fail'], 'reject'), true);
        $result = VerifyResolver::resolve(Job::fromArray($body['job']), ['policy' => 'accept_with_warnings']);
        $this->assertSame('partial', $result->state);
        $this->assertTrue($result->ok);
    }

    public function testNonTerminalJob(): void
    {
        $body = json_decode(self::verifyJobBody(['pass'], 'reject', ['status' => 'running']), true);
        $result = VerifyResolver::resolve(Job::fromArray($body['job']));
        $this->assertFalse($result->ok);
        $this->assertSame('not_terminal', $result->state);
        $this->assertSame('not_terminal', $result->reason);
    }

    public function testWorkflowMismatch(): void
    {
        $body = json_decode(self::verifyJobBody(['pass'], 'reject'), true);
        $result = VerifyResolver::resolve(Job::fromArray($body['job']), ['workflow_id' => 'wf_other']);
        $this->assertFalse($result->ok);
        $this->assertSame('workflow_mismatch', $result->reason);
        $this->assertSame('ready', $result->state);
    }

    public function testWorkflowMatchPasses(): void
    {
        $body = json_decode(self::verifyJobBody(['pass'], 'reject'), true);
        $result = VerifyResolver::resolve(Job::fromArray($body['job']), ['workflow_id' => 'wf_business_cards']);
        $this->assertTrue($result->ok);
    }

    public function testStrictModeFailsClosedOnErrorStatus(): void
    {
        $body = json_decode(self::verifyJobBody(['pass'], 'reject', ['status' => 'error']), true);
        $job = Job::fromArray($body['job']);

        $this->assertTrue(VerifyResolver::resolve($job)->ok);
        $strict = VerifyResolver::resolve($job, ['strict' => true]);
        $this->assertFalse($strict->ok);
        $this->assertSame('cannot_proceed', $strict->reason);
    }

    public function testVerifyIntegrationFetchesJob(): void
    {
        $this->transport->queueFixture(200, 'job.full.json');
        $result = $this->client()->jobs->verify('job_01jf8n2q4vxw9k3m5p7r9t1v3x', [
            'workflow_id' => 'wf_business_cards',
        ]);
        $this->assertTrue($result->ok);
        $this->assertSame('ready', $result->state);
        $this->assertSame('job_01jf8n2q4vxw9k3m5p7r9t1v3x', $result->job->id);
    }
}

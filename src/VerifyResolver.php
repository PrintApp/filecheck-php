<?php

declare(strict_types=1);

namespace Filecheck;

use Filecheck\Data\Job;
use Filecheck\Data\VerifyResult;

/**
 * Pure server-side port of the Element's intake-status resolver
 * (`filecheck/packages/core/src/data/job/display.js` — `intakeStatusFor`,
 * terminal branch). The browser Element's `canProceed` is true exactly for
 * the `ready` and `partial` states; this mirrors that gate over the REST
 * Job shape.
 *
 * Known approximation: the Element resolves `onFail` per task file-type
 * from the rule's accept flows; the REST response carries no rule snapshot,
 * so only the job-level policy (`summary.policy.onFail`, default `reject`)
 * applies here. For rules mixing per-file-type policies, pass
 * `$options['policy']` explicitly.
 */
final class VerifyResolver
{
    /**
     * @param array{workflow_id?: string, policy?: string, strict?: bool} $options
     */
    public static function resolve(Job $job, array $options = []): VerifyResult
    {
        if (!$job->isTerminal()) {
            return new VerifyResult(false, VerifyResult::STATE_NOT_TERMINAL, $job, VerifyResult::REASON_NOT_TERMINAL);
        }

        $onFail = $options['policy'] ?? $job->onFailPolicy() ?? 'reject';

        $hasFail = false;
        $hasWarn = false;
        foreach ($job->tasks as $task) {
            if ($task->outcome === 'fail' || $task->outcome === 'mixed') {
                $hasFail = true;
            } elseif ($task->outcome === 'warn') {
                $hasWarn = true;
            }
        }

        if ($hasFail) {
            $state = $onFail === 'reject' ? VerifyResult::STATE_REJECTED : VerifyResult::STATE_PARTIAL;
        } else {
            $state = $hasWarn ? VerifyResult::STATE_PARTIAL : VerifyResult::STATE_READY;
        }

        if (\array_key_exists('workflow_id', $options) && $job->workflowId !== $options['workflow_id']) {
            return new VerifyResult(false, $state, $job, VerifyResult::REASON_WORKFLOW_MISMATCH);
        }

        if (($options['strict'] ?? false) && $job->status === Job::STATUS_ERROR) {
            return new VerifyResult(false, $state, $job, VerifyResult::REASON_CANNOT_PROCEED);
        }

        $ok = $state === VerifyResult::STATE_READY || $state === VerifyResult::STATE_PARTIAL;

        return new VerifyResult($ok, $state, $job, $ok ? null : VerifyResult::REASON_CANNOT_PROCEED);
    }
}

<?php

declare(strict_types=1);

namespace Filecheck\Service;

use Filecheck\Data\Job;
use Filecheck\Data\JobList;
use Filecheck\Data\JobResult;
use Filecheck\Data\JobRuns;
use Filecheck\Data\VerifyResult;
use Filecheck\Exception\FilecheckException;
use Filecheck\Http\Requestor;
use Filecheck\VerifyResolver;

final class JobsService extends AbstractService
{
    private const DEFAULT_WAIT_TIMEOUT_S = 120.0;
    /** Mirrors the server's own submit-poll backoff (250 ms → 2 s). */
    private const POLL_MIN_MS = 250;
    private const POLL_MAX_MS = 2000;

    /** @var callable(int): void milliseconds sleeper, injectable for tests */
    private $sleeper;

    public function __construct(Requestor $requestor, ?callable $sleeper = null)
    {
        parent::__construct($requestor);
        $this->sleeper = $sleeper ?? static function (int $ms): void {
            usleep($ms * 1000);
        };
    }

    /**
     * Canonical `POST /jobs`. Async by default; pass `'wait' => true` to
     * resolve with a terminal job. Note the API does not accept a
     * `workflowId` here — workflow-driven jobs come from the browser Element.
     *
     * @param array<string, mixed> $params body params + wait/wait_timeout
     */
    public function create(array $params): JobResult
    {
        return $this->submit('/jobs', $params, 'sync-flag', false);
    }

    /**
     * @param array<string, mixed> $params
     */
    public function preflight(array $params): JobResult
    {
        return $this->submit('/jobs/preflight', $params, 'sync-flag', false);
    }

    /**
     * @param array<string, mixed> $params
     */
    public function previews(array $params): JobResult
    {
        return $this->submit('/jobs/previews', $params, 'sync-flag', false);
    }

    /**
     * @param array<string, mixed> $params
     */
    public function fix(array $params): JobResult
    {
        return $this->submit('/jobs/fix', $params, 'sync-flag', false);
    }

    /**
     * `POST /jobs/validate` — waits by default.
     *
     * @param array<string, mixed> $params
     */
    public function validate(array $params): JobResult
    {
        return $this->submit('/jobs/validate', $params, 'async-flag', true);
    }

    /**
     * `POST /jobs/optimize` — waits by default.
     *
     * @param array<string, mixed> $params
     */
    public function optimize(array $params): JobResult
    {
        return $this->submit('/jobs/optimize', $params, 'async-flag', true);
    }

    public function retrieve(string $id): Job
    {
        $result = $this->requestor->json('GET', '/jobs/' . rawurlencode($id));
        $job = $result['data']['job'] ?? null;

        return Job::fromArray(\is_array($job) ? $job : []);
    }

    /** `?expand=runs` — flattened per-file summary with proof + download URLs. */
    public function retrieveRuns(string $id): JobRuns
    {
        $result = $this->requestor->json('GET', '/jobs/' . rawurlencode($id), ['expand' => 'runs']);

        return JobRuns::fromArray($result['data']);
    }

    /**
     * @param array{limit?: int, next_key?: string, preview?: bool} $params
     */
    public function list(array $params = []): JobList
    {
        $result = $this->requestor->json('GET', '/jobs', [
            'limit' => $params['limit'] ?? null,
            'nextKey' => $params['next_key'] ?? null,
            'preview' => ($params['preview'] ?? false) ? 'true' : null,
        ]);

        $jobs = [];
        foreach (\is_array($result['data']['jobs'] ?? null) ? $result['data']['jobs'] : [] as $job) {
            if (\is_array($job)) {
                $jobs[] = Job::fromArray($job);
            }
        }
        $nextKey = $result['data']['nextKey'] ?? null;

        return new JobList($jobs, \is_string($nextKey) ? $nextKey : null);
    }

    /**
     * Auto-paginates over `list()` following `nextKey`.
     *
     * @param array{limit?: int, preview?: bool} $params
     * @return \Generator<int, Job>
     */
    public function iterate(array $params = []): \Generator
    {
        $nextKey = null;
        do {
            $page = $this->list($nextKey === null ? $params : $params + ['next_key' => $nextKey]);
            foreach ($page->jobs as $job) {
                yield $job;
            }
            $nextKey = $page->nextKey;
        } while ($nextKey !== null);
    }

    /**
     * @return array<mixed>
     */
    public function delete(string $id): array
    {
        $result = $this->requestor->json('DELETE', '/jobs/' . rawurlencode($id), [], null, false);

        return $result['data'];
    }

    /**
     * Poll `GET /jobs/{id}` until terminal. Blocks the PHP worker — mind
     * FPM/request time limits; prefer webhooks for long-running jobs.
     *
     * @param array{timeout?: float|int, poll_interval?: float|int} $options seconds
     */
    public function waitUntilTerminal(string $id, array $options = []): Job
    {
        $timeout = (float) ($options['timeout'] ?? self::DEFAULT_WAIT_TIMEOUT_S);
        $fixedIntervalMs = isset($options['poll_interval']) ? (int) ((float) $options['poll_interval'] * 1000) : null;

        [$job, $terminal] = $this->pollUntilTerminal($id, $timeout, $fixedIntervalMs);
        if (!$terminal) {
            throw new FilecheckException(
                "Timed out waiting for job {$id} to reach a terminal status (last: {$job->status})",
            );
        }

        return $job;
    }

    /**
     * The server-side fulfillment gate: fetch the job and check that it is
     * terminal and proceedable (the Element's `canProceed` equivalent), and —
     * when `workflow_id` is given — that it ran the expected workflow.
     *
     * @param array{workflow_id?: string, policy?: string, strict?: bool} $options
     */
    public function verify(string $jobId, array $options = []): VerifyResult
    {
        return VerifyResolver::resolve($this->retrieve($jobId), $options);
    }

    /**
     * @param array<string, mixed> $params
     */
    private function submit(string $path, array $params, string $flagStyle, bool $defaultWait): JobResult
    {
        $wait = (bool) ($params['wait'] ?? $defaultWait);
        $waitTimeout = (float) ($params['wait_timeout'] ?? self::DEFAULT_WAIT_TIMEOUT_S);
        unset($params['wait'], $params['wait_timeout']);

        // Normalize the API's inconsistent sync/async flags behind `wait`.
        if ($flagStyle === 'sync-flag') {
            if ($wait) {
                $params['sync'] = true;
            }
        } elseif (!$wait) {
            $params['async'] = true;
        }

        $result = $this->requestor->json('POST', $path, [], $params, false);
        $jobData = $result['data']['job'] ?? null;
        $job = Job::fromArray(\is_array($jobData) ? $jobData : []);

        // 202 = the server's ~27 s wait budget expired; keep waiting client-side.
        if ($result['status'] === 202 && $wait && $waitTimeout > 0) {
            [$job] = $this->pollUntilTerminal($job->id, $waitTimeout, null);
        }

        return new JobResult($job, !$job->isTerminal());
    }

    /**
     * @return array{0: Job, 1: bool}
     */
    private function pollUntilTerminal(string $id, float $timeoutSeconds, ?int $fixedIntervalMs): array
    {
        $deadline = microtime(true) + $timeoutSeconds;
        $delay = $fixedIntervalMs ?? self::POLL_MIN_MS;
        $job = $this->retrieve($id);

        while (!$job->isTerminal() && microtime(true) < $deadline) {
            $remainingMs = (int) max(0.0, ($deadline - microtime(true)) * 1000);
            ($this->sleeper)(min($delay, $remainingMs));
            if ($fixedIntervalMs === null) {
                $delay = min($delay * 2, self::POLL_MAX_MS);
            }
            $job = $this->retrieve($id);
        }

        return [$job, $job->isTerminal()];
    }
}

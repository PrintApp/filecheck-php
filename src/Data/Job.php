<?php

declare(strict_types=1);

namespace Filecheck\Data;

/**
 * Response job, aligned with the API's formatter (`formatJob`).
 *
 * Lean vs full: creation responses (201/202) and list entries are LEAN — no
 * `summary`, no `results`, truncated steps. Only a detail read
 * (`GET /jobs/{id}` or a 200 sync submit) carries the full shape.
 *
 * Unknown/extra fields are preserved in `$raw` for forward compatibility.
 */
final class Job
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_RUNNING = 'running';
    public const STATUS_DONE = 'done';
    public const STATUS_SKIPPED = 'skipped';
    public const STATUS_ERROR = 'error';

    public const TERMINAL_STATUSES = [self::STATUS_DONE, self::STATUS_SKIPPED, self::STATUS_ERROR];

    /**
     * @param array<mixed>|null $metaData
     * @param array<array<mixed>> $deliverables
     * @param Task[] $tasks
     * @param array<mixed>|null $summary
     * @param array<mixed>|null $results
     * @param array<mixed> $raw
     */
    public function __construct(
        public readonly string $id,
        public readonly ?string $createdAt,
        public readonly ?string $modifiedAt,
        public readonly ?string $expiresAt,
        public readonly string $status,
        public readonly ?string $outcome,
        public readonly ?string $channel,
        public readonly ?string $ruleId,
        public readonly ?string $workflowId,
        public readonly ?array $metaData,
        public readonly array $deliverables,
        public readonly array $tasks,
        public readonly ?string $orderId,
        public readonly ?string $customerId,
        public readonly ?string $customerEmail,
        public readonly ?array $summary,
        public readonly ?array $results,
        public readonly array $raw,
    ) {
    }

    /**
     * @param array<mixed> $raw
     */
    public static function fromArray(array $raw): self
    {
        $tasks = [];
        foreach (\is_array($raw['tasks'] ?? null) ? $raw['tasks'] : [] as $task) {
            if (\is_array($task)) {
                $tasks[] = Task::fromArray($task);
            }
        }

        return new self(
            id: (string) ($raw['id'] ?? ''),
            createdAt: isset($raw['createdAt']) ? (string) $raw['createdAt'] : null,
            modifiedAt: isset($raw['modifiedAt']) ? (string) $raw['modifiedAt'] : null,
            expiresAt: isset($raw['expiresAt']) ? (string) $raw['expiresAt'] : null,
            status: (string) ($raw['status'] ?? ''),
            outcome: isset($raw['outcome']) ? (string) $raw['outcome'] : null,
            channel: isset($raw['channel']) ? (string) $raw['channel'] : null,
            ruleId: isset($raw['ruleId']) ? (string) $raw['ruleId'] : null,
            workflowId: isset($raw['workflowId']) ? (string) $raw['workflowId'] : null,
            metaData: \is_array($raw['metaData'] ?? null) ? $raw['metaData'] : null,
            deliverables: \is_array($raw['deliverables'] ?? null) ? $raw['deliverables'] : [],
            tasks: $tasks,
            orderId: isset($raw['orderId']) ? (string) $raw['orderId'] : null,
            customerId: isset($raw['customerId']) ? (string) $raw['customerId'] : null,
            customerEmail: isset($raw['customerEmail']) ? (string) $raw['customerEmail'] : null,
            summary: \is_array($raw['summary'] ?? null) ? $raw['summary'] : null,
            results: \is_array($raw['results'] ?? null) ? $raw['results'] : null,
            raw: $raw,
        );
    }

    public function isTerminal(): bool
    {
        return \in_array($this->status, self::TERMINAL_STATUSES, true);
    }

    /** The job-level onFail policy, when known (terminal detail reads only). */
    public function onFailPolicy(): ?string
    {
        $policy = $this->summary['policy'] ?? null;
        if (\is_array($policy) && \is_string($policy['onFail'] ?? null)) {
            return $policy['onFail'];
        }

        return null;
    }
}

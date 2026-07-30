<?php

declare(strict_types=1);

namespace Filecheck\Data;

/** `GET /jobs/{id}?expand=runs` — a different envelope, no `job` wrapper. */
final class JobRuns
{
    /**
     * @param Run[] $runs
     * @param array<mixed> $raw
     */
    public function __construct(
        public readonly string $id,
        public readonly string $status,
        public readonly ?string $outcome,
        public readonly array $runs,
        public readonly array $raw,
    ) {
    }

    /**
     * @param array<mixed> $raw
     */
    public static function fromArray(array $raw): self
    {
        $runs = [];
        foreach (\is_array($raw['runs'] ?? null) ? $raw['runs'] : [] as $run) {
            if (\is_array($run)) {
                $runs[] = Run::fromArray($run);
            }
        }

        return new self(
            id: (string) ($raw['id'] ?? ''),
            status: (string) ($raw['status'] ?? ''),
            outcome: isset($raw['outcome']) ? (string) $raw['outcome'] : null,
            runs: $runs,
            raw: $raw,
        );
    }
}

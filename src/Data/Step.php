<?php

declare(strict_types=1);

namespace Filecheck\Data;

final class Step
{
    /**
     * @param array<mixed>|null $params
     * @param array<mixed> $outputs
     * @param array<mixed> $raw
     */
    public function __construct(
        public readonly string $id,
        public readonly string $type,
        public readonly string $status,
        public readonly ?string $outcome,
        public readonly ?string $reason,
        public readonly ?array $params,
        public readonly array $outputs,
        public readonly array $raw,
    ) {
    }

    /**
     * @param array<mixed> $raw
     */
    public static function fromArray(array $raw): self
    {
        return new self(
            id: (string) ($raw['id'] ?? ''),
            type: (string) ($raw['type'] ?? ''),
            status: (string) ($raw['status'] ?? ''),
            outcome: isset($raw['outcome']) ? (string) $raw['outcome'] : null,
            reason: isset($raw['reason']) ? (string) $raw['reason'] : null,
            params: \is_array($raw['params'] ?? null) ? $raw['params'] : null,
            outputs: \is_array($raw['outputs'] ?? null) ? $raw['outputs'] : [],
            raw: $raw,
        );
    }
}

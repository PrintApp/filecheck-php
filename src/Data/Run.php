<?php

declare(strict_types=1);

namespace Filecheck\Data;

final class Run
{
    /**
     * @param list<string> $proofUrls
     * @param array<mixed> $raw
     */
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly ?string $outcome,
        public readonly string $status,
        public readonly bool $hasOutput,
        public readonly array $proofUrls,
        public readonly ?string $downloadUrl,
        public readonly array $raw,
    ) {
    }

    /**
     * @param array<mixed> $raw
     */
    public static function fromArray(array $raw): self
    {
        $proofUrls = [];
        foreach (\is_array($raw['proofs'] ?? null) ? $raw['proofs'] : [] as $proof) {
            if (\is_array($proof) && \is_string($proof['url'] ?? null)) {
                $proofUrls[] = $proof['url'];
            }
        }

        return new self(
            id: (string) ($raw['id'] ?? ''),
            name: (string) ($raw['name'] ?? 'File'),
            outcome: isset($raw['outcome']) ? (string) $raw['outcome'] : null,
            status: (string) ($raw['status'] ?? ''),
            hasOutput: (bool) ($raw['hasOutput'] ?? false),
            proofUrls: $proofUrls,
            downloadUrl: isset($raw['downloadUrl']) ? (string) $raw['downloadUrl'] : null,
            raw: $raw,
        );
    }
}

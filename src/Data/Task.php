<?php

declare(strict_types=1);

namespace Filecheck\Data;

final class Task
{
    /**
     * @param array<mixed>|null $originalArtifact
     * @param array<array<mixed>> $outputArtifacts
     * @param Step[] $steps
     * @param array<mixed> $raw
     */
    public function __construct(
        public readonly string $id,
        public readonly string $status,
        public readonly ?string $outcome,
        public readonly ?string $fileType,
        public readonly ?string $mimeType,
        public readonly ?string $source,
        public readonly ?string $fileRef,
        public readonly ?string $clientRef,
        public readonly ?array $originalArtifact,
        public readonly array $outputArtifacts,
        public readonly array $steps,
        public readonly array $raw,
    ) {
    }

    /**
     * @param array<mixed> $raw
     */
    public static function fromArray(array $raw): self
    {
        $steps = [];
        foreach (\is_array($raw['steps'] ?? null) ? $raw['steps'] : [] as $step) {
            if (\is_array($step)) {
                $steps[] = Step::fromArray($step);
            }
        }

        return new self(
            id: (string) ($raw['id'] ?? ''),
            status: (string) ($raw['status'] ?? ''),
            outcome: isset($raw['outcome']) ? (string) $raw['outcome'] : null,
            fileType: isset($raw['fileType']) ? (string) $raw['fileType'] : null,
            mimeType: isset($raw['mimeType']) ? (string) $raw['mimeType'] : null,
            source: isset($raw['source']) ? (string) $raw['source'] : null,
            fileRef: isset($raw['fileRef']) ? (string) $raw['fileRef'] : null,
            clientRef: isset($raw['clientRef']) ? (string) $raw['clientRef'] : null,
            originalArtifact: \is_array($raw['originalArtifact'] ?? null) ? $raw['originalArtifact'] : null,
            outputArtifacts: \is_array($raw['outputArtifacts'] ?? null) ? $raw['outputArtifacts'] : [],
            steps: $steps,
            raw: $raw,
        );
    }
}

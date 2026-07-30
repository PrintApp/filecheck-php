<?php

declare(strict_types=1);

namespace Filecheck\Data;

final class WebhookEvent
{
    public const TYPE_JOB_COMPLETED = 'job.completed';
    public const TYPE_JOB_CREATED = 'job.created';
    public const TYPE_UNKNOWN = 'unknown';

    /**
     * @param array<mixed> $payload
     */
    public function __construct(
        public readonly string $type,
        public readonly array $payload,
        public readonly bool $verified,
    ) {
    }
}

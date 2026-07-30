<?php

declare(strict_types=1);

namespace Filecheck\Data;

/** Result of any submit method. `$pending` means the job is not terminal yet. */
final class JobResult
{
    public function __construct(
        public readonly Job $job,
        public readonly bool $pending,
    ) {
    }
}

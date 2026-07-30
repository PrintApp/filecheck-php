<?php

declare(strict_types=1);

namespace Filecheck\Data;

final class JobList
{
    /**
     * @param Job[] $jobs
     */
    public function __construct(
        public readonly array $jobs,
        public readonly ?string $nextKey,
    ) {
    }
}

<?php

declare(strict_types=1);

namespace Filecheck\Data;

final class VerifyResult
{
    public const STATE_READY = 'ready';
    public const STATE_PARTIAL = 'partial';
    public const STATE_REJECTED = 'rejected';
    public const STATE_NOT_TERMINAL = 'not_terminal';

    public const REASON_NOT_TERMINAL = 'not_terminal';
    public const REASON_CANNOT_PROCEED = 'cannot_proceed';
    public const REASON_WORKFLOW_MISMATCH = 'workflow_mismatch';

    public function __construct(
        public readonly bool $ok,
        public readonly string $state,
        public readonly Job $job,
        public readonly ?string $reason = null,
    ) {
    }
}

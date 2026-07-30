<?php

declare(strict_types=1);

namespace Filecheck\Exception;

/** 429 — throttled (not emitted by the app today; handled defensively). */
class RateLimitException extends FilecheckException
{
}

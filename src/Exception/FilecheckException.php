<?php

declare(strict_types=1);

namespace Filecheck\Exception;

/**
 * Base exception. The API has no machine-readable error codes — only an HTTP
 * status and a human message — so handle errors by class/status, never by
 * matching message text.
 */
class FilecheckException extends \RuntimeException
{
    /**
     * @param mixed $body Parsed response body, when it was JSON.
     */
    public function __construct(
        string $message,
        public readonly ?int $status = null,
        public readonly ?string $requestId = null,
        public readonly mixed $body = null,
    ) {
        parent::__construct($message);
    }
}

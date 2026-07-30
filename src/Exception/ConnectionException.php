<?php

declare(strict_types=1);

namespace Filecheck\Exception;

/** The request never produced an HTTP response (network failure, timeout). */
class ConnectionException extends FilecheckException
{
}

<?php

declare(strict_types=1);

namespace Filecheck\Service;

use Filecheck\Http\Requestor;

abstract class AbstractService
{
    public function __construct(protected readonly Requestor $requestor)
    {
    }
}

<?php

declare(strict_types=1);

namespace Kampilo\Contracts\Licensing;

use RuntimeException;

final class DocumentFailure extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }
}

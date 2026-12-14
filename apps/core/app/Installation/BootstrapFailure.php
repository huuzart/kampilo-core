<?php

namespace App\Installation;

use RuntimeException;

final class BootstrapFailure extends RuntimeException
{
    public function __construct(public readonly string $category)
    {
        parent::__construct('Installatie is niet beschikbaar.');
    }
}

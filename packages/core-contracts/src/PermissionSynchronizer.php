<?php

namespace Kampilo\Contracts;

interface PermissionSynchronizer
{
    public function synchronize(?string $appKey = null): void;
}

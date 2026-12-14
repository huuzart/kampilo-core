<?php

namespace Kampilo\Contracts;

interface PermissionRegistry
{
    /**
     * Trusted local provider declaration; never a public HTTP operation.
     *
     * @param  list<PermissionDefinition>  $definitions
     */
    public function register(string $appKey, array $definitions): void;
}

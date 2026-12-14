<?php

namespace Kampilo\Contracts;

interface Authorization
{
    public function require(ExecutionContext $context, string $appId, string $permission): void;

    public function allows(ExecutionContext $context, string $appId, string $permission): bool;

    /** @return list<int> */
    public function recipients(string $organisationId, string $appId, string $permission): array;
}

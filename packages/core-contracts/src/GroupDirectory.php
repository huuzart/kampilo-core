<?php

namespace Kampilo\Contracts;

interface GroupDirectory
{
    /** Active group public IDs for the authenticated actor only. */
    public function memberships(ExecutionContext $context, string $app, string $permission): array;

    /** Active public IDs mapped to labels, after checking management access. */
    public function options(ExecutionContext $context, string $app, string $managementPermission): array;
}

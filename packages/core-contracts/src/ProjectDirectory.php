<?php

namespace Kampilo\Contracts;

/** Tenant-scoped lookup for a caller with Projecten read access. */
interface ProjectDirectory
{
    public function find(ExecutionContext $context, string $id): ProjectRef;
}

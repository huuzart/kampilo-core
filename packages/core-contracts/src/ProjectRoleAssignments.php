<?php

namespace Kampilo\Contracts;

interface ProjectRoleAssignments
{
    /** Call under the same organisation lock that protects assignment changes. */
    public function hasEnabledAssignments(ExecutionContext $context, ProjectApp $app, string $key): bool;
}

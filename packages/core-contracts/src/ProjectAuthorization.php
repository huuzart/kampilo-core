<?php

namespace Kampilo\Contracts;

/** Project apps call this gate before reading or writing any business data. */
interface ProjectAuthorization
{
    public function requireProject(ExecutionContext $context, string $appId, string $projectId, string $action, bool $archive = false): ProjectRef;

    /** @return array{items:list<ProjectRef>,next:?string} */
    public function projects(ExecutionContext $context, string $appId, string $action, ?string $after = null, bool $archive = false): array;
}

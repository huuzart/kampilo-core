<?php

namespace Kampilo\Contracts;

/** Navigation shared by composed project apps. Always authorize the page before building its menu. */
interface ProjectWorkspace
{
    /** @return array<string,mixed> */
    public function menu(ExecutionContext $context, string $appId, ?ProjectRef $project, string $route): array;
}

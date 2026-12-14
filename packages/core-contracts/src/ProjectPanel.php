<?php

namespace Kampilo\Contracts;

interface ProjectPanel
{
    /** @return array{title:string,href:string,items:list<string>}|null */
    public function panel(ExecutionContext $context, ProjectRef $project): ?array;
}

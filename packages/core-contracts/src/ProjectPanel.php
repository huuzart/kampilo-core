<?php

namespace Kampilo\Contracts;

interface ProjectPanel
{
    /** @return array{title:string,href:string,items:list<string>,linkOnly?:true}|null */
    public function panel(ExecutionContext $context, ProjectRef $project): ?array;
}

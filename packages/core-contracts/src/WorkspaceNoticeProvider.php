<?php

namespace Kampilo\Contracts;

interface WorkspaceNoticeProvider
{
    /** @return array{title:string,href:string}|null */
    public function notice(ExecutionContext $context): ?array;
}

<?php

namespace Kampilo\Contracts;

/** Project names available to this caller for linking within the current organisation. */
interface ProjectLinkOptions
{
    /** @return list<array{id:string,name:string,active:bool,archived:bool}> */
    public function forLinks(ExecutionContext $context): array;
}

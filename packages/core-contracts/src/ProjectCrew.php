<?php

namespace Kampilo\Contracts;

/** Shared Crew read model for a consumer that authorised the project and app operation. */
interface ProjectCrew
{
    /**
     * Active participants in a registered, enabled project app. Supply only an authorised project reference.
     *
     * @return list<array{id:string,contactId:string,startsOn:?string,endsOn:?string}>
     */
    public function participants(ExecutionContext $context, ProjectRef $project, string $appId): array;
}

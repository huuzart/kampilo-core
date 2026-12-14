<?php

namespace Kampilo\Contracts;

interface ProjectAppAccess
{
    /** Check current identity, membership, availability, central access and credential scope. */
    public function enter(ExecutionContext $context, ProjectApp $app, string $permission): ProjectActor;

    /** @return array{items:list<array{id:string,kind:string,label:string}>,next:?string} */
    public function candidates(ExecutionContext $context, ProjectApp $app, string $kind, ?string $after = null): array;

    /** Internal label lookup after the calling operation authorized its tenant-scoped projection.
     * @return array{id:string,kind:string,label:string}|null
     */
    public function subject(string $organisationId, string $kind, string $id): ?array;

    /** Internal check for a subject selected in an already authorized tenant operation. */
    public function eligible(string $organisationId, string $appId, string $kind, string $id): bool;
}

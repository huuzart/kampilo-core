<?php

namespace Kampilo\Contracts;

/** Trusted app metadata. Management permissions never imply a project data action. */
final readonly class ProjectApp
{
    /** @param array<string,array{label:string,actions:array<string,string>}> $roles
     * @param  list<string>  $archiveActions
     * @param  array<string,array{label:string,action:string,group:string,requires?:list<string>}>  $destinations  Keyed by named web route.
     * @param  array<string,array{label:string,action:string,group?:string}>  $settings  Keyed by named organisation web route.
     * @param  array<string,string>  $menuGroups  Ordered labels keyed by destination group.
     * @param  array{read:string,add:string,participation:string}|null  $crew
     * @param  array<string,array{label:string,action:string}>  $referenceData  Keyed by named organisation web route.
     */
    public function __construct(
        public string $id,
        public string $slug,
        public string $name,
        public string $open,
        public string $manageRoles,
        public string $delegateAll,
        public string $archiveRead,
        public array $roles,
        public array $archiveActions = [],
        public array $destinations = [],
        public array $settings = [],
        public array $menuGroups = [],
        public ?array $crew = null,
        public array $referenceData = [],
    ) {}

    /** @return array<string,string> */
    public function rolePermissions(): array
    {
        return array_replace([], ...array_column($this->roles, 'actions'));
    }
}

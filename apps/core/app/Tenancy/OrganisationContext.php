<?php

namespace App\Tenancy;

final readonly class OrganisationContext
{
    /** @param list<string> $permissions */
    public function __construct(
        public string $id,
        public string $name,
        public array $permissions,
    ) {}

    public function allows(string $permission): bool
    {
        return in_array($permission, $this->permissions, true);
    }

    /** @return array{id: string, name: string} */
    public function organisation(): array
    {
        return ['id' => $this->id, 'name' => $this->name];
    }
}

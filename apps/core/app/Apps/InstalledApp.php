<?php

namespace App\Apps;

use Kampilo\Contracts\ContactExtensionDefinition;
use Kampilo\Contracts\RolePresetDefinition;

final readonly class InstalledApp
{
    /** @param array<string,string> $dependencies
     * @param  list<RolePresetDefinition>  $rolePresets
     * @param  list<ContactExtensionDefinition>  $contactExtensions
     */
    public function __construct(public string $id, public string $name, public string $version, public string $navigationPath = '', public string $navigationPermission = '', public string $navigationIcon = 'apps', public array $dependencies = [], public array $rolePresets = [], public array $contactExtensions = [], public bool $directAccess = false) {}

    public function displayName(): string
    {
        return (string) __($this->name, locale: 'nl');
    }
}

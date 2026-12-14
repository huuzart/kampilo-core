<?php

namespace App\Security;

use App\Apps\InstalledApps;
use Kampilo\Contracts\RolePresetDefinition;
use Kampilo\Contracts\RolePresetRegistry;
use LogicException;

/** Request-local declarations reconciled with composed metadata; never writes grants or SQL. */
final class CentralRolePresetRegistry implements RolePresetRegistry
{
    /** @var array<string,list<RolePresetDefinition>> */
    private array $definitions = [];

    public function __construct(private InstalledApps $apps, private CentralPermissionRegistry $permissions) {}

    public function register(string $appKey, array $definitions): void
    {
        $definitions = RolePresetDefinition::normalize($appKey, $definitions);
        $app = null;
        foreach ($this->apps->all() as $installed) {
            if ($installed->id === $appKey) {
                $app = $installed;
                break;
            }
        }
        if ($app === null || RolePresetDefinition::normalize($appKey, $app->rolePresets) != $definitions) {
            throw new LogicException('APP_ROLE_PRESET_DECLARATION_CONFLICT');
        }
        $owned = [];
        foreach ($this->permissions->declared() as $permission) {
            if ($permission->appKey === $appKey && $permission->status === 'active') {
                $owned[$permission->key] = true;
            }
        }
        foreach ($definitions as $definition) {
            foreach ($definition->permissions as $permission) {
                if (! isset($owned[$permission])) {
                    throw new LogicException('APP_ROLE_PRESET_PERMISSION_INVALID');
                }
            }
            foreach ($this->definitions as $otherApp => $known) {
                foreach ($known as $existing) {
                    if ($otherApp !== $appKey && $existing->id === $definition->id) {
                        throw new LogicException('APP_ROLE_PRESET_IDENTIFIER_REUSED');
                    }
                }
            }
        }
        if (isset($this->definitions[$appKey]) && $this->definitions[$appKey] != $definitions) {
            throw new LogicException('APP_ROLE_PRESET_DECLARATION_CONFLICT');
        }
        $this->definitions[$appKey] = $definitions;
    }

    public function presets(string $appKey): array
    {
        return $this->definitions[$appKey] ?? [];
    }
}

<?php

namespace Kampilo\Contracts;

interface RolePresetRegistry
{
    /** Trusted local declaration only; no assignment or permission expansion.
     * @param  list<RolePresetDefinition>  $definitions
     */
    public function register(string $appKey, array $definitions): void;

    /** @return list<RolePresetDefinition> */
    public function presets(string $appKey): array;
}

<?php

namespace Tests\Feature;

use App\Apps\InstalledApp;
use App\Apps\InstalledApps;
use App\Security\CentralPermissionRegistry;
use App\Security\CentralRolePresetRegistry;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Kampilo\Contracts\PermissionDefinition;
use Kampilo\Contracts\RolePresetDefinition;
use LogicException;
use ReflectionProperty;
use Tests\TestCase;

final class RolePresetRegistryTest extends TestCase
{
    use RefreshDatabase;

    /** @return list<RolePresetDefinition> */
    private function presets(string $app = 'kampilo.sample', string $prefix = 'sample'): array
    {
        return [
            new RolePresetDefinition('7bad067e-6761-44cc-9bbd-9303282a7771', $app, 'user', 'Gebruiker', 'View records.', 1, [$prefix.'.records.read']),
            new RolePresetDefinition('9bad067e-6761-44cc-9bbd-9303282a7771', $app, 'admin', 'Beheerder', 'Manage records.', 1, [$prefix.'.records.read', $prefix.'.records.create']),
        ];
    }

    /** @param array<string,list<RolePresetDefinition>> $presets */
    private function apps(array $presets): InstalledApps
    {
        $apps = new InstalledApps;
        $installed = [];
        foreach ($presets as $id => $definitions) {
            $installed[$id] = new InstalledApp($id, 'Synthetic '.$id, '1.0.0', rolePresets: $definitions);
        }
        (new ReflectionProperty($apps, 'apps'))->setValue($apps, $installed);

        return $apps;
    }

    private function permissions(string $app = 'kampilo.sample', string $prefix = 'sample', string $status = 'active'): CentralPermissionRegistry
    {
        $permissions = new CentralPermissionRegistry;
        $permissions->register($app, [
            new PermissionDefinition((string) Str::uuid7(), $app, $prefix.'.records.read', 'Records', 'View records', 'View records.', false, $status),
            new PermissionDefinition((string) Str::uuid7(), $app, $prefix.'.records.create', 'Records', 'Create records', 'Create records.'),
        ]);

        return $permissions;
    }

    public function test_presets_reconcile_exact_manifest_metadata_idempotently_without_sql_or_grants(): void
    {
        $definitions = $this->presets();
        $registry = new CentralRolePresetRegistry($this->apps(['kampilo.sample' => $definitions]), $this->permissions());
        $queries = [];
        DB::listen(function (QueryExecuted $event) use (&$queries): void {
            $queries[] = $event->sql;
        });
        $registry->register('kampilo.sample', $definitions);
        $registry->register('kampilo.sample', array_reverse($definitions));
        $this->assertSame([], $queries);
        $actual = $registry->presets('kampilo.sample');
        $this->assertSame(['admin', 'user'], array_map(fn ($preset) => $preset->key, $actual));
        $this->assertSame(['sample.records.create', 'sample.records.read'], $actual[0]->permissions);
        $this->assertSame([], $registry->presets('kampilo.uninstalled'));
        $this->assertDatabaseCount('organisation_roles', 0);
        $this->assertDatabaseCount('membership_roles', 0);
        $this->assertDatabaseCount('delegation_limits', 0);
    }

    public function test_undeclared_and_inactive_permission_ownership_never_becomes_an_app_role_preset(): void
    {
        foreach (['foreign', 'inactive'] as $case) {
            $permissions = $case === 'foreign' ? $this->permissions('kampilo.foreign') : $this->permissions(status: 'inactive');
            $definitions = $this->presets();
            $registry = new CentralRolePresetRegistry($this->apps(['kampilo.sample' => $definitions]), $permissions);
            try {
                $registry->register('kampilo.sample', $definitions);
                $this->fail('Unowned/inactive preset permissions must be refused.');
            } catch (LogicException $error) {
                $this->assertSame('APP_ROLE_PRESET_PERMISSION_INVALID', $error->getMessage());
            }
            $this->assertSame([], $registry->presets('kampilo.sample'));
        }
        $this->assertDatabaseCount('role_permissions', 0);
    }

    public function test_provider_metadata_drift_is_refused_before_exposing_a_preset(): void
    {
        $expected = $this->presets();
        $provider = $expected;
        $provider[0] = new RolePresetDefinition($expected[0]->id, 'kampilo.sample', 'user', 'Changed label', 'View records.', 1, ['sample.records.read']);
        $registry = new CentralRolePresetRegistry($this->apps(['kampilo.sample' => $expected]), $this->permissions());
        $this->expectExceptionMessage('APP_ROLE_PRESET_DECLARATION_CONFLICT');
        $registry->register('kampilo.sample', $provider);
    }

    public function test_preset_identifier_cannot_be_reused_by_another_app(): void
    {
        $first = $this->presets();
        $second = $this->presets('kampilo.second', 'second');
        $permissions = $this->permissions();
        $other = $this->permissions('kampilo.second', 'second');
        $permissions->register('kampilo.second', $other->declared());
        $registry = new CentralRolePresetRegistry($this->apps(['kampilo.sample' => $first, 'kampilo.second' => $second]), $permissions);
        $registry->register('kampilo.sample', $first);
        $this->expectExceptionMessage('APP_ROLE_PRESET_IDENTIFIER_REUSED');
        $registry->register('kampilo.second', $second);
    }

    public function test_manifest_without_named_presets_exposes_individual_groups_only(): void
    {
        $registry = new CentralRolePresetRegistry($this->apps(['kampilo.sample' => []]), $this->permissions());
        $registry->register('kampilo.sample', []);
        $this->assertSame([], $registry->presets('kampilo.sample'));
        $this->expectExceptionMessage('APP_ROLE_PRESET_DECLARATION_CONFLICT');
        $registry->register('kampilo.sample', $this->presets());
    }
}

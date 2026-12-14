<?php

namespace App\Security;

use Illuminate\Support\Facades\DB;
use Kampilo\Contracts\PermissionDefinition;
use Kampilo\Contracts\PermissionRegistry;
use Kampilo\Contracts\PermissionSynchronizer;

final class CentralPermissionRegistry implements PermissionRegistry, PermissionSynchronizer
{
    /** @var array<string,PermissionDefinition> */
    private array $definitions = [];

    /** @param list<PermissionDefinition> $definitions */
    public function register(string $appKey, array $definitions): void
    {
        if (! preg_match('/^[a-z][a-z0-9]*(?:[.-][a-z][a-z0-9]*)*$/D', $appKey) || count($definitions) > 200) {
            throw new \InvalidArgumentException('INVALID_PERMISSION_MANIFEST');
        }
        foreach ($definitions as $definition) {
            if ($definition->appKey !== $appKey || ! preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $definition->id)
                || ! preg_match('/^[a-z][a-z0-9_]*(?:\.[a-z][a-z0-9_]*){2,}$/D', $definition->key) || strlen($definition->key) > 100
                || ! in_array($definition->status, ['active', 'inactive', 'deprecated'], true) || $definition->version < 1
                || trim($definition->category) === '' || strlen($definition->category) > 80 || trim($definition->label) === '' || strlen($definition->label) > 120 || strlen($definition->description) > 1000) {
                throw new \InvalidArgumentException('INVALID_PERMISSION_DEFINITION');
            }
            $existing = $this->definitions[$definition->key] ?? null;
            foreach ($this->definitions as $known) {
                if ($known->id === $definition->id && $known->key !== $definition->key) {
                    throw new \LogicException('PERMISSION_IDENTIFIER_REUSED');
                }
            }
            if ($existing !== null && ($existing->id !== $definition->id || $existing->appKey !== $appKey || $existing != $definition)) {
                throw new \LogicException('PERMISSION_DECLARATION_CONFLICT');
            }
            $this->definitions[$definition->key] = $definition;
        }
    }

    /** @return list<PermissionDefinition> */
    public function declared(): array
    {
        return array_values($this->definitions);
    }

    /** Deployment/migration only. Does not grant permissions to any group. */
    public function synchronize(?string $appKey = null): void
    {
        $definitions = $appKey === null ? $this->definitions : array_filter($this->definitions, fn (PermissionDefinition $definition): bool => $definition->appKey === $appKey);
        if ($appKey !== null && $definitions === []) {
            throw new \LogicException('APP_PERMISSION_DECLARATIONS_MISSING');
        }
        DB::transaction(function () use ($definitions): void {
            foreach ($definitions as $definition) {
                $row = DB::table('permission_definitions')->where('permission_key', $definition->key)->lockForUpdate()->first();
                if ($row !== null && ($row->id !== $definition->id || $row->app_key !== $definition->appKey || $definition->version < (int) $row->version)) {
                    throw new \LogicException('PERMISSION_REGISTRATION_CONFLICT');
                }
                $data = ['app_key' => $definition->appKey, 'permission_key' => $definition->key, 'category' => $definition->category, 'label' => $definition->label, 'description' => $definition->description, 'sensitive' => $definition->sensitive, 'status' => $definition->status, 'version' => $definition->version];
                if ($row === null) {
                    DB::table('permission_definitions')->insert(['id' => $definition->id, ...$data, 'created_at' => now(), 'updated_at' => now()]);
                } else {
                    foreach ($data as $field => $value) {
                        if (($field === 'sensitive' ? (bool) $row->$field !== (bool) $value : (string) $row->$field !== (string) $value) && $definition->version === (int) $row->version) {
                            throw new \LogicException('PERMISSION_VERSION_REQUIRED');
                        }
                    }
                    if ($definition->version > (int) $row->version) {
                        DB::table('permission_definitions')->where('id', $row->id)->update([...$data, 'updated_at' => now()]);
                    }
                }
            }
        });
    }

    /** @return list<\stdClass> */
    public function definitions(): array
    {
        return array_values(DB::table('permission_definitions')->whereIn('permission_key', array_keys($this->definitions))->orderBy('app_key')->orderBy('category')->orderBy('permission_key')->get()->filter(fn ($row) => isset($this->definitions[$row->permission_key]) && $this->definitions[$row->permission_key]->id === $row->id && $this->definitions[$row->permission_key]->appKey === $row->app_key)->all());
    }

    public function definition(string $key): ?\stdClass
    {
        $declared = $this->definitions[$key] ?? null;
        if ($declared === null) {
            return null;
        }

        return DB::table('permission_definitions')->where('id', $declared->id)->where('permission_key', $key)->where('app_key', $declared->appKey)->first();
    }
}

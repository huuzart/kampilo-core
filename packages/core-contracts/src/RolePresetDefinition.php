<?php

namespace Kampilo\Contracts;

use InvalidArgumentException;

/** Finite trusted App metadata; a declaration never assigns rights to an actor. */
final readonly class RolePresetDefinition
{
    /** @var list<string> */
    public array $permissions;

    /** Raw metadata is validated into the typed immutable permission list.
     * @param  array<array-key,mixed>  $permissions
     */
    public function __construct(public string $id, public string $appKey, public string $key, public string $label, public string $description, public int $version, array $permissions)
    {
        if (! preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $id)
            || ! preg_match('/^[a-z][a-z0-9-]*(?:\.[a-z][a-z0-9-]*)+$/D', $appKey)
            || ! in_array($key, ['user', 'admin'], true) || trim($label) === '' || strlen($label) > 120 || strlen($description) > 1000
            || $version < 1 || $version > 2147483647 || ! array_is_list($permissions) || count($permissions) < 1 || count($permissions) > 200
            || count(array_unique($permissions, SORT_REGULAR)) !== count($permissions)) {
            throw new InvalidArgumentException('INVALID_APP_ROLE_PRESET');
        }
        $normalized = [];
        foreach ($permissions as $permission) {
            if (! is_string($permission) || strlen($permission) > 100 || ! preg_match('/^[a-z][a-z0-9_]*(?:\.[a-z][a-z0-9_]*){2,}$/D', $permission)) {
                throw new InvalidArgumentException('INVALID_APP_ROLE_PRESET');
            }
            $normalized[] = $permission;
        }
        sort($normalized, SORT_STRING);
        $this->permissions = $normalized;
    }

    /** @param array<string,mixed> $value */
    public static function fromManifest(string $appKey, array $value): self
    {
        $fields = ['id', 'key', 'label', 'description', 'version', 'permissions'];
        if (count($value) !== count($fields) || array_diff(array_keys($value), $fields) !== []
            || ! is_string($value['id'] ?? null) || ! is_string($value['key'] ?? null) || ! is_string($value['label'] ?? null)
            || ! is_string($value['description'] ?? null) || ! is_int($value['version'] ?? null) || ! is_array($value['permissions'] ?? null)) {
            throw new InvalidArgumentException('INVALID_APP_ROLE_PRESET');
        }

        return new self($value['id'], $appKey, $value['key'], $value['label'], $value['description'], $value['version'], $value['permissions']);
    }

    /** @param array<array-key,mixed> $definitions
     * @return list<self>
     */
    public static function normalize(string $appKey, array $definitions): array
    {
        if (! array_is_list($definitions) || count($definitions) > 2) {
            throw new InvalidArgumentException('INVALID_APP_ROLE_PRESET_SET');
        }
        if ($definitions === []) {
            return [];
        }
        $byKey = [];
        $ids = [];
        foreach ($definitions as $definition) {
            if (! $definition instanceof self || $definition->appKey !== $appKey || isset($byKey[$definition->key]) || in_array($definition->id, $ids, true)) {
                throw new InvalidArgumentException('INVALID_APP_ROLE_PRESET_SET');
            }
            $byKey[$definition->key] = $definition;
            $ids[] = $definition->id;
        }
        if (count($byKey) !== 2 || ! isset($byKey['user'], $byKey['admin']) || array_diff($byKey['user']->permissions, $byKey['admin']->permissions) !== []) {
            throw new InvalidArgumentException('INVALID_APP_ROLE_PRESET_SET');
        }
        ksort($byKey, SORT_STRING);

        return array_values($byKey);
    }

    /** @return array{id:string,key:string,label:string,description:string,version:int,permissions:list<string>} */
    public function toArray(): array
    {
        return ['id' => $this->id, 'key' => $this->key, 'label' => $this->label, 'description' => $this->description, 'version' => $this->version, 'permissions' => $this->permissions];
    }
}

<?php

namespace Kampilo\Contracts;

use InvalidArgumentException;

final class ProjectAppRegistry
{
    /** @var array<string,ProjectApp> */
    private array $apps = [];

    public function register(ProjectApp $app): void
    {
        if (count($this->apps) >= 50 || isset($this->apps[$app->id]) || $this->bySlug($app->slug) !== null || ! preg_match('/\A[a-z][a-z0-9-]*\z/', $app->slug)
            || ! preg_match('/\Akampilo\.[a-z][a-z0-9-]*\z/', $app->id) || trim($app->name) === '' || $app->roles === []
            || count(array_unique([$app->open, $app->manageRoles, $app->delegateAll, $app->archiveRead])) !== 4) {
            throw new InvalidArgumentException('INVALID_PROJECT_APP_REGISTRATION');
        }
        foreach ($app->roles as $key => $role) {
            if (! preg_match('/\A[a-z][a-z0-9_-]*\z/', $key) || trim($role['label']) === '' || $role['actions'] === []
                || array_intersect(array_keys($role['actions']), [$app->open, $app->manageRoles, $app->delegateAll]) !== []) {
                throw new InvalidArgumentException('INVALID_PROJECT_APP_ROLE');
            }
        }
        foreach ($app->menuGroups as $group => $label) {
            if (! preg_match('/\A[a-z][a-z0-9-]*\z/', $group) || $group === 'configuration' || trim($label) === '') {
                throw new InvalidArgumentException('INVALID_PROJECT_APP_MENU_GROUP');
            }
        }
        $groups = ['work', 'reports', ...array_keys($app->menuGroups)];
        foreach ($app->destinations as $route => $destination) {
            if (! preg_match('/\A[a-z][a-z0-9._-]*\z/', $route) || trim($destination['label']) === ''
                || ! array_any($app->roles, fn (array $role): bool => isset($role['actions'][$destination['action']]))
                || ! in_array($destination['group'], $groups, true)
                || $destination['action'] === $app->archiveRead) {
                throw new InvalidArgumentException('INVALID_PROJECT_APP_DESTINATION');
            }
        }
        if ($app->crew !== null && (array_diff(['read', 'add', 'participation'], array_keys($app->crew)) !== []
            || array_diff(array_values($app->crew), array_keys($app->rolePermissions())) !== [])) {
            throw new InvalidArgumentException('INVALID_PROJECT_APP_CREW');
        }
        foreach ($app->settings as $setting) {
            if (isset($setting['group']) && ! array_key_exists($setting['group'], $app->menuGroups)) {
                throw new InvalidArgumentException('INVALID_PROJECT_APP_SETTING_GROUP');
            }
        }
        $this->apps[$app->id] = $app;
    }

    public function get(string $id): ?ProjectApp
    {
        return $this->apps[$id] ?? null;
    }

    public function bySlug(string $slug): ?ProjectApp
    {
        foreach ($this->apps as $app) {
            if ($app->slug === $slug) {
                return $app;
            }
        }

        return null;
    }

    /** @return array<string,ProjectApp> */
    public function all(): array
    {
        return $this->apps;
    }
}

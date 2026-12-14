<?php

namespace App\Apps;

use App\Security\AccessPolicy;
use Composer\Autoload\ClassLoader;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\DB;
use Kampilo\Contracts\ContactExtensionDefinition;
use Kampilo\Contracts\RolePresetDefinition;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class InstalledApps
{
    /** @var array<string, InstalledApp> */
    private array $apps = [];

    public function load(Application $application): void
    {
        $root = $application->basePath('packages');
        $file = $root.'/installed.json';
        if (! file_exists($file)) {
            return;
        }
        if (is_link($file) || is_link($root) || filesize($file) > 65536) {
            throw new RuntimeException('INVALID_COMPOSITION');
        }
        $entries = json_decode((string) file_get_contents($file), true, 16, JSON_THROW_ON_ERROR);
        if (! is_array($entries) || ! array_is_list($entries) || count($entries) > 20) {
            throw new RuntimeException('INVALID_COMPOSITION');
        }
        $loader = new ClassLoader;
        $providers = [];
        foreach ($entries as $entry) {
            if (! is_array($entry) || ! in_array(count($entry), [7, 8, 9, 10], true) || count(array_diff(array_keys($entry), ['id', 'name', 'version', 'namespace', 'provider', 'directory', 'navigation', 'dependencies', 'role_presets', 'contact_extensions'])) !== 0
                || ! isset($entry['id'], $entry['name'], $entry['version'], $entry['namespace'], $entry['provider'], $entry['directory'])
                || count(array_filter($entry, 'is_string')) !== 6 || ! is_array($entry['navigation'] ?? null)
                || ! preg_match('/^[a-z][a-z0-9-]*(?:\.[a-z][a-z0-9-]*)+$/D', $entry['id'])
                || ! preg_match('/^[0-9]+\.[0-9]+\.[0-9]+$/D', $entry['version'])
                || ! preg_match('/^[a-z][a-z0-9-]*$/D', $entry['directory'])
                || ! preg_match('/^Kampilo\\\\[A-Z][A-Za-z0-9]*\\\\$/D', $entry['namespace'])
                || in_array($entry['namespace'], ['Kampilo\\Contracts\\', 'Kampilo\\Core\\', 'Kampilo\\Control\\'], true)
                || ! str_starts_with($entry['provider'], $entry['namespace'])
                || ! preg_match('/^[A-Za-z\\\\]+ServiceProvider$/D', $entry['provider'])
                || (array_key_exists('directAccess', $entry['navigation']) && $entry['navigation']['directAccess'] !== true)
                || isset($this->apps[$entry['id']])) {
                throw new RuntimeException('INVALID_COMPOSITION');
            }
            $presets = array_key_exists('role_presets', $entry) ? $entry['role_presets'] : [];
            if (! is_array($presets) || ! array_is_list($presets) || count($presets) > 2) {
                throw new RuntimeException('INVALID_APP_ROLE_PRESETS');
            }
            $rolePresets = [];
            foreach ($presets as $preset) {
                if (! is_array($preset)) {
                    throw new RuntimeException('INVALID_APP_ROLE_PRESETS');
                }
                $rolePresets[] = RolePresetDefinition::fromManifest($entry['id'], $preset);
            }
            $rolePresets = RolePresetDefinition::normalize($entry['id'], $rolePresets);
            $extensions = array_key_exists('contact_extensions', $entry) ? $entry['contact_extensions'] : [];
            if (! is_array($extensions) || ! array_is_list($extensions) || count($extensions) > 8) {
                throw new RuntimeException('INVALID_CONTACT_EXTENSIONS');
            }
            $contactExtensions = [];
            foreach ($extensions as $extension) {
                if (! is_array($extension)) {
                    throw new RuntimeException('INVALID_CONTACT_EXTENSIONS');
                }
                $definition = ContactExtensionDefinition::fromManifest($entry['id'], $extension);
                if (isset($contactExtensions[$definition->id])) {
                    throw new RuntimeException('DUPLICATE_CONTACT_EXTENSION');
                }
                $contactExtensions[$definition->id] = $definition;
            }
            $dependencies = $entry['dependencies'] ?? [];
            if (! is_array($dependencies) || count($dependencies) > 20) {
                throw new RuntimeException('INVALID_APP_DEPENDENCY');
            }
            foreach ($dependencies as $id => $range) {
                if (! is_string($id) || ! preg_match('/^[a-z][a-z0-9-]*(?:\.[a-z][a-z0-9-]*)+$/D', $id) || ! is_string($range) || ! self::validRange($range)) {
                    throw new RuntimeException('INVALID_APP_DEPENDENCY');
                }
            }
            $directory = $root.'/'.$entry['directory'];
            $source = realpath($directory.'/src');
            if (is_link($directory) || $source === false || ! str_starts_with($source, realpath($root).DIRECTORY_SEPARATOR)) {
                throw new RuntimeException('INVALID_COMPOSITION_PATH');
            }
            $loader->addPsr4($entry['namespace'], $source);
            $this->apps[$entry['id']] = new InstalledApp($entry['id'], $entry['name'], $entry['version'], (string) ($entry['navigation']['path'] ?? ''), (string) ($entry['navigation']['permission'] ?? ''), (string) ($entry['navigation']['icon'] ?? 'apps'), $dependencies, $rolePresets, array_values($contactExtensions), directAccess: ($entry['navigation']['directAccess'] ?? null) === true);
            $providers[] = $entry['provider'];
        }
        $this->validateDependencies();
        $loader->register(true);
        foreach ($providers as $provider) {
            // This is trusted, locally built server code; not an extension sandbox.
            $application->register($provider);
        }
    }

    public function get(string $appId): ?InstalledApp
    {
        return $this->apps[$appId] ?? null;
    }

    /** Runtime dependency availability is tenant-local and never grants or enables another App. */
    public function requireDependencies(string $organisationId, string $appId): void
    {
        abort_unless(isset($this->apps[$appId]), 404);
        $visited = [];
        $visit = function (string $id) use (&$visit, &$visited, $organisationId): void {
            if (isset($visited[$id])) {
                return;
            }
            $visited[$id] = true;
            abort_unless(isset($this->apps[$id]), 403, 'app_dependency_unavailable');
            foreach ($this->apps[$id]->dependencies as $dependency => $range) {
                abort_unless(isset($this->apps[$dependency]) && self::satisfies($this->apps[$dependency]->version, $range) && DB::table('organisation_apps')->where('organisation_id', $organisationId)->where('app_id', $dependency)->where('enabled', true)->exists() && app(AccessPolicy::class)->allows($organisationId, $dependency), 403, 'app_dependency_unavailable');
                $visit($dependency);
            }
        };
        $visit($appId);
    }

    public function dependenciesAvailable(string $organisationId, string $appId): bool
    {
        try {
            $this->requireDependencies($organisationId, $appId);

            return true;
        } catch (HttpException) {
            return false;
        }
    }

    private function validateDependencies(): void
    {
        $active = [];
        $visited = [];
        $visit = function (string $id) use (&$visit, &$active, &$visited): void {
            if (isset($active[$id])) {
                throw new RuntimeException('INVALID_APP_DEPENDENCY_CYCLE');
            }
            if (isset($visited[$id])) {
                return;
            }
            $active[$id] = true;
            foreach ($this->apps[$id]->dependencies as $dependency => $range) {
                if (! isset($this->apps[$dependency]) || ! self::satisfies($this->apps[$dependency]->version, $range)) {
                    throw new RuntimeException('INVALID_APP_DEPENDENCY');
                }
                $visit($dependency);
            }
            unset($active[$id]);
            $visited[$id] = true;
        };
        foreach (array_keys($this->apps) as $id) {
            $visit($id);
        }
    }

    private static function validRange(string $range): bool
    {
        if (strlen($range) > 100) {
            return false;
        }
        if (preg_match('/^[1-9][0-9]*$/D', $range)) {
            return true;
        }

        return preg_match('/^(?:(?:>=|<=|>|<|=)?(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)(?:-(?:alpha|beta|rc)\.[1-9][0-9]*)?)(?: (?:(?:>=|<=|>|<|=)?(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)(?:-(?:alpha|beta|rc)\.[1-9][0-9]*)?))*$/D', $range) === 1;
    }

    private static function satisfies(string $version, string $range): bool
    {
        if (! self::validRange($range)) {
            return false;
        }
        if (preg_match('/^[1-9][0-9]*$/D', $range)) {
            return explode('.', $version)[0] === $range;
        }
        foreach (explode(' ', $range) as $term) {
            if (! preg_match('/^(>=|<=|>|<|=)?(.+)$/D', $term, $match) || ! version_compare($version, $match[2], $match[1] === '' ? '=' : $match[1])) {
                return false;
            }
        }

        return true;
    }

    /** @return list<InstalledApp> */
    public function all(): array
    {
        return array_values($this->apps);
    }

    public function has(string $id): bool
    {
        return isset($this->apps[$id]);
    }
}

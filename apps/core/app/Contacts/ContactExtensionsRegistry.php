<?php

namespace App\Contacts;

use App\Apps\InstalledApp;
use App\Apps\InstalledApps;
use Kampilo\Contracts\ContactExtensionDefinition;
use Kampilo\Contracts\ContactExtensionProvider;
use Kampilo\Contracts\ContactExtensionRegistry;
use LogicException;

final class ContactExtensionsRegistry implements ContactExtensionRegistry
{
    /** @var array<string,ContactExtensionProvider> */
    private array $providers = [];

    public function __construct(private InstalledApps $apps) {}

    public function register(string $appId, string $extensionId, ContactExtensionProvider $provider): void
    {
        $entry = $this->definition($extensionId);
        if ($entry === null || $entry['definition']->appId !== $appId || isset($this->providers[$extensionId])) {
            throw new LogicException('CONTACT_EXTENSION_REGISTRATION_CONFLICT');
        }
        $this->providers[$extensionId] = $provider;
    }

    /** @return list<array{app:InstalledApp,definition:ContactExtensionDefinition,provider:ContactExtensionProvider}> */
    public function all(): array
    {
        $result = [];
        foreach ($this->providers as $id => $provider) {
            $entry = $this->definition($id);
            if ($entry !== null) {
                $result[] = [...$entry, 'provider' => $provider];
            }
        }
        usort($result, static fn (array $left, array $right): int => [$left['definition']->order, $left['definition']->id] <=> [$right['definition']->order, $right['definition']->id]);

        return $result;
    }

    /** @return array{app:InstalledApp,definition:ContactExtensionDefinition,provider:ContactExtensionProvider}|null */
    public function find(string $id): ?array
    {
        foreach ($this->all() as $entry) {
            if ($entry['definition']->id === $id) {
                return $entry;
            }
        }

        return null;
    }

    /** @return array{app:InstalledApp,definition:ContactExtensionDefinition}|null */
    private function definition(string $id): ?array
    {
        foreach ($this->apps->all() as $app) {
            foreach ($app->contactExtensions as $definition) {
                if ($definition->id === $id && $definition->appId === $app->id) {
                    return ['app' => $app, 'definition' => $definition];
                }
            }
        }

        return null;
    }
}

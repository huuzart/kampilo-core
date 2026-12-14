<?php

namespace Kampilo\Contracts;

use InvalidArgumentException;

/** Trusted, composed declarations only; registration never grants access. */
final readonly class ContactExtensionDefinition
{
    /** @param list<string> $kinds */
    public function __construct(public string $id, public string $appId, public string $label, public string $icon, public array $kinds, public string $permission, public string $component, public int $order = 100)
    {
        if (! preg_match('/^[a-z][a-z0-9-]*(?:\.[a-z][a-z0-9-]*)+$/D', $appId)
            || ! str_starts_with($id, $appId.'.contacts.') || ! preg_match('/^[a-z][a-z0-9.-]{1,149}$/D', $id)
            || trim($label) === '' || mb_strlen($label) > 80 || preg_match('/[\x00-\x1f\x7f]/', $label)
            || ! preg_match('/^[a-z][a-z0-9-]{0,39}$/D', $icon)
            || ! array_is_list($kinds) || $kinds === [] || count($kinds) > 3 || count(array_filter($kinds, 'is_string')) !== count($kinds) || count(array_unique($kinds)) !== count($kinds)
            || array_diff($kinds, ['person', 'company', 'branch']) !== []
            || ! preg_match('/^[a-z][a-z0-9_]*(?:\.[a-z][a-z0-9_]*){2,}$/D', $permission) || strlen($permission) > 100
            || ! preg_match('#^contact-panels/(?:[a-z][a-z0-9-]*/)*[a-z][a-z0-9-]*$#D', $component) || strlen($component) > 160
            || $order < 0 || $order > 1000) {
            throw new InvalidArgumentException('INVALID_CONTACT_EXTENSION');
        }
    }

    /** @param array<string,mixed> $entry */
    public static function fromManifest(string $appId, array $entry): self
    {
        $keys = array_keys($entry);
        sort($keys);
        if ($keys !== ['component', 'icon', 'id', 'kinds', 'label', 'order', 'permission']
            || ! is_string($entry['id']) || ! is_string($entry['label']) || ! is_string($entry['icon'])
            || ! is_string($entry['permission']) || ! is_string($entry['component']) || ! is_int($entry['order'])
            || ! is_array($entry['kinds']) || count(array_filter($entry['kinds'], 'is_string')) !== count($entry['kinds'])) {
            throw new InvalidArgumentException('INVALID_CONTACT_EXTENSION');
        }

        return new self($entry['id'], $appId, $entry['label'], $entry['icon'], $entry['kinds'], $entry['permission'], $entry['component'], $entry['order']);
    }
}

<?php

namespace App\Security;

use Kampilo\Contracts\PermissionDefinition;
use Symfony\Component\Uid\Uuid;

final class CorePermissions
{
    public const ACCESS = ['core.users.view', 'core.users.create', 'core.users.edit', 'core.users.suspend', 'core.users.archive', 'core.groups.view', 'core.groups.create', 'core.groups.edit', 'core.groups.delete', 'core.permissions.view', 'core.permissions.manage', 'core.audit.view'];

    // Metadata only: existing groups receive no implicit catalogue grants.
    public const CONTACTS = ['core.contacts.lookup', 'core.contacts.view', 'core.contacts.create', 'core.contacts.edit', 'core.contacts.relations.manage', 'core.contacts.addresses.manage', 'core.contacts.archive'];

    /** @return list<PermissionDefinition> */
    public static function definitions(): array
    {
        $labels = [
            'core.contacts.lookup' => 'Contacten opzoeken', 'core.contacts.view' => 'Contactgegevens bekijken', 'core.contacts.create' => 'Contacten aanmaken', 'core.contacts.edit' => 'Contactgegevens wijzigen', 'core.contacts.relations.manage' => 'Contactrelaties beheren', 'core.contacts.addresses.manage' => 'Contactadressen beheren', 'core.contacts.archive' => 'Contacten archiveren en herstellen',
            'core.apps.read' => 'Apps bekijken', 'core.apps.manage' => 'Apps beheren', 'core.notifications.read' => 'Meldingen bekijken', 'core.notifications.update' => 'Meldingen beheren', 'core.invitations.manage' => 'Uitnodigingen beheren', 'core.domains.manage' => 'Domeinen beheren', 'core.licenses.activate' => 'Licentie activeren', 'core.organisation.manage' => 'Organisatie beheren',
            'core.users.view' => 'Medewerkers bekijken', 'core.users.create' => 'Medewerkers uitnodigen', 'core.users.edit' => 'Medewerkers wijzigen', 'core.users.suspend' => 'Medewerkers schorsen', 'core.users.archive' => 'Medewerkers archiveren', 'core.groups.view' => 'Groepen bekijken', 'core.groups.create' => 'Groepen aanmaken', 'core.groups.edit' => 'Groepen wijzigen', 'core.groups.delete' => 'Groepen verwijderen', 'core.permissions.view' => 'Rechten bekijken', 'core.permissions.manage' => 'Groepsrechten beheren', 'core.audit.view' => 'Audit bekijken',
        ];
        $result = [];
        foreach ($labels as $key => $label) {
            $id = Uuid::v5(Uuid::fromString('6ba7b811-9dad-11d1-80b4-00c04fd430c8'), 'https://kampilo.be/contracts/core/permissions/'.$key)->toRfc4122();
            $result[] = new PermissionDefinition($id, 'core', $key, explode('.', $key)[1], $label, $label.' binnen de geselecteerde organisatie.', ! str_ends_with($key, '.view') && ! str_ends_with($key, '.read') && ! str_ends_with($key, '.lookup'));
        }

        return $result;
    }
}

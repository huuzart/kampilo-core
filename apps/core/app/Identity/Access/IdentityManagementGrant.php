<?php

namespace App\Identity\Access;

use App\Licensing\VerifiedLicenses;
use App\Security\CorePermissions;

/** Historical Control opt-in is retired; existing grant and receipt rows remain unchanged. */
final class IdentityManagementGrant
{
    /** @return list<string> */
    public static function permissions(): array
    {
        return [...CorePermissions::ACCESS, 'core.invitations.manage'];
    }

    /** @return array{organisation_id:string,status:string,revision:int,replayed:bool} */
    public function receive(string $signed): array
    {
        $document = app(VerifiedLicenses::class)->verifyForInstalledInstance($signed);
        abort_unless($document['document_type'] === 'grant_identity_management', 422, 'protocol_document_type');
        abort(410, 'capability_retired');
    }
}

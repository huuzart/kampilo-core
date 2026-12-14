<?php

namespace App\Domains;

use App\Licensing\VerifiedLicenses;

/** Historical Control opt-in is retired; no new or replayed document changes tenant rights. */
final class DomainManagementGrant
{
    /** @return array<string,mixed> */
    public function receive(string $signed): array
    {
        $document = app(VerifiedLicenses::class)->verifyForInstalledInstance($signed);
        abort_unless($document['document_type'] === 'grant_domain_management', 422, 'protocol_document_type');
        abort(410, 'capability_retired');
    }
}

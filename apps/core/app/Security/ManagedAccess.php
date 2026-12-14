<?php

namespace App\Security;

use App\Licensing\EntitlementAccess;
use App\Licensing\VerifiedLicenses;

final class ManagedAccess implements AccessPolicy
{
    public function __construct(
        private VerifiedLicenses $organisations,
        private EntitlementAccess $apps,
    ) {}

    public function organisationAllowed(string $organisationId): bool
    {
        return $this->organisations->organisationAllowed($organisationId);
    }

    public function allows(string $organisationId, string $appId): bool
    {
        return $this->apps->allows($organisationId, $appId);
    }

    public function source(string $organisationId, string $appId): ?string
    {
        return $this->apps->source($organisationId, $appId);
    }
}

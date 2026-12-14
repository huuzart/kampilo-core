<?php

namespace App\Security;

final class DenyAccess implements AccessPolicy
{
    public function organisationAllowed(string $organisationId): bool
    {
        return false;
    }

    public function allows(string $organisationId, string $appId): bool
    {
        return false;
    }

    public function source(string $organisationId, string $appId): ?string
    {
        return null;
    }
}

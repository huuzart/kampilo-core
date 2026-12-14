<?php

namespace App\Security;

interface AccessPolicy
{
    public function organisationAllowed(string $organisationId): bool;

    public function allows(string $organisationId, string $appId): bool;

    public function source(string $organisationId, string $appId): ?string;
}

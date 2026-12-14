<?php

namespace App\Organisations;

final readonly class ProvisioningContext
{
    public function __construct(public int $actorId, public string $requestId, public string $mfaConfiguration, public int $mfaVerifiedAt) {}
}

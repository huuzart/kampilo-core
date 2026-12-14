<?php

namespace Kampilo\Contracts;

final readonly class ExecutionContext
{
    public function __construct(
        public int $actorId,
        public string $organisationId,
        public string $requestId,
        public ?int $credentialId = null,
    ) {}
}

<?php

namespace Kampilo\Contracts;

final readonly class ContactRef
{
    public string $displayName;

    public function __construct(public string $id, public string $organisationId, public string $firstName, public string $lastName, public string $kind = 'person', ?string $displayName = null)
    {
        $this->displayName = $displayName ?? trim($firstName.' '.$lastName);
    }

    public function label(): string
    {
        return $this->displayName;
    }
}

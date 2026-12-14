<?php

namespace Kampilo\Contracts;

use JsonSerializable;

/** Stable reference to an operational project inside one organisation. */
final readonly class ProjectRef implements JsonSerializable
{
    public function __construct(
        public string $id,
        public string $organisationId,
        public string $name,
        public bool $archived,
        public ?string $startsOn = null,
        public ?string $endsOn = null,
    ) {}

    /** @return array{id:string,organisationId:string,name:string,archived:bool} */
    public function jsonSerialize(): array
    {
        return ['id' => $this->id, 'organisationId' => $this->organisationId, 'name' => $this->name, 'archived' => $this->archived];
    }
}

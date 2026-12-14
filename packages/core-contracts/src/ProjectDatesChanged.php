<?php

namespace Kampilo\Contracts;

/** Dispatched by the project owner within the same tenant-locked write. */
final readonly class ProjectDatesChanged
{
    public function __construct(public string $organisationId, public string $projectId, public string $endsOn) {}
}

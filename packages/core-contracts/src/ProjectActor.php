<?php

namespace Kampilo\Contracts;

final readonly class ProjectActor
{
    /** @param list<string> $groups */
    public function __construct(public string $member, public array $groups) {}
}

<?php

namespace Kampilo\Contracts;

final readonly class PermissionDefinition
{
    public function __construct(public string $id, public string $appKey, public string $key, public string $category, public string $label, public string $description, public bool $sensitive = false, public string $status = 'active', public int $version = 1) {}
}

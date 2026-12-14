<?php

namespace Kampilo\Contracts;

/** Current tenant-owned labels only; no account credentials or global directory. */
interface ContactDirectory
{
    public function find(ExecutionContext $context, string $id): ContactRef;

    /** @return array{contacts:list<ContactRef>,nextCursor:?string} */
    public function listing(ExecutionContext $context, string $search = '', ?string $cursor = null): array;
}

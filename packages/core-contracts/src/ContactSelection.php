<?php

namespace Kampilo\Contracts;

/** Minimal Connect projection for participants of an already authorised project. */
interface ContactSelection
{
    /** @param list<string> $ids
     * @return array<string,ContactRef> Active person references, keyed by their immutable Connect ID.
     */
    public function people(ExecutionContext $context, array $ids): array;

    /** @return list<ContactRef> */
    public function matches(ExecutionContext $context, string $name): array;

    /** @return array{items:list<array{id:string,name:string}>,next:?string} */
    public function groups(ExecutionContext $context, string $search = '', ?string $after = null): array;

    /** @return list<ContactRef> Current person membership of an authorised Connect group. */
    public function groupPeople(ExecutionContext $context, string $group): array;
}

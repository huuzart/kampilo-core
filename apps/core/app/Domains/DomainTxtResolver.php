<?php

namespace App\Domains;

interface DomainTxtResolver
{
    /** @return array{status:string,records:list<string>} */
    public function resolve(string $hostname): array;
}

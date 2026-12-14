<?php

namespace App\Identity\Access;

use Illuminate\Support\Facades\DB;

final class GroupCapacity
{
    public const LIMIT = 100;

    // Caller holds the organisation row lock for the complete creation transaction.
    public static function requireRoom(string $organisation): void
    {
        abort_if(DB::table('organisation_roles')->where('organisation_id', $organisation)->where('status', 'active')->count() >= self::LIMIT, 409, 'active_group_limit_reached');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * @property string|null $public_id
 * @property int $id
 * @property string $organisation_id
 * @property string $name
 * @property string $status
 */
#[Fillable(['organisation_id', 'name', 'status'])]
class OrganisationRole extends Model
{
    protected static function booted(): void
    {
        static::creating(function (OrganisationRole $role): void {
            if (Schema::hasColumn('organisation_roles', 'public_id')) {
                $role->public_id ??= (string) Str::uuid7();
            }
        });
    }
}

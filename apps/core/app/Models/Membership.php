<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * @property string|null $public_id
 * @property int $id
 * @property string $organisation_id
 * @property int $user_id
 * @property int|null $contact_id
 * @property string $status
 * @property-read Organisation $organisation
 */
#[Fillable(['organisation_id', 'user_id', 'status'])]
class Membership extends Model
{
    /** @return array<string,string> */
    protected function casts(): array
    {
        return ['contact_id' => 'integer'];
    }

    protected static function booted(): void
    {
        static::creating(function (Membership $membership): void {
            if (Schema::hasColumn('memberships', 'public_id')) {
                $membership->public_id ??= (string) Str::uuid7();
            }
        });
    }

    /** @return BelongsTo<Organisation, $this> */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }
}

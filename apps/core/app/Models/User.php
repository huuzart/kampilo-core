<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Sanctum\HasApiTokens;

/**
 * @property Carbon|null $last_login_at
 * @property Carbon|null $identity_activated_at
 * @property string|null $identity_activation_method
 * @property int $api_auth_version
 * @property int $id
 * @property string $name
 * @property string|null $first_name
 * @property string|null $address_street
 * @property string|null $address_number
 * @property string|null $address_postal_code
 * @property string|null $address_city
 * @property string|null $address_country
 * @property string|null $phone
 * @property bool $profile_incomplete
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'first_name', 'address_street', 'address_number', 'address_postal_code', 'address_city', 'address_country', 'phone', 'email', 'password'])]
#[Hidden(['address_street', 'address_number', 'address_postal_code', 'address_city', 'address_country', 'phone', 'password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token', 'api_auth_version'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, TwoFactorAuthenticatable;

    protected static function booted(): void
    {
        static::saving(function (User $user): void {
            $user->profile_incomplete = ! $user->hasCompleteProfile();
        });
        static::updating(function (User $user): void {
            if ($user->isDirty('email')) {
                $user->identity_activated_at = null;
                $user->identity_activation_method = null;
            }
            if ($user->isDirty(['password', 'two_factor_secret', 'two_factor_confirmed_at'])) {
                $user->api_auth_version = max(1, (int) $user->getOriginal('api_auth_version')) + 1;
            }
        });
    }

    public function hasConfirmedIdentity(): bool
    {
        return $this->hasVerifiedEmail() || ($this->identity_activated_at !== null && $this->identity_activated_at->lte(now())
            && $this->identity_activation_method === 'controlled_invitation');
    }

    public function hasCompleteProfile(): bool
    {
        foreach (['name', 'first_name', 'email', 'address_street', 'address_number', 'address_postal_code', 'address_city', 'address_country', 'phone'] as $field) {
            $value = $this->getAttribute($field);
            if (! is_string($value) || trim($value) === '') {
                return false;
            }
        }

        return true;
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'last_login_at' => 'datetime',
            'api_auth_version' => 'integer',
            'profile_incomplete' => 'boolean',
            'identity_activated_at' => 'datetime',
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }
}

<?php

namespace App\Models;

use Laravel\Sanctum\PersonalAccessToken;

/** @property string $organisation_id @property string $api_client_id */
class CoreAccessToken extends PersonalAccessToken
{
    protected $table = 'personal_access_tokens';
}

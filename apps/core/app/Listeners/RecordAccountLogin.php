<?php

namespace App\Listeners;

use App\Models\User;
use Illuminate\Auth\Events\Login;

final class RecordAccountLogin
{
    public function handle(Login $event): void
    {
        if ($event->user instanceof User) {
            User::query()->whereKey($event->user->id)->update(['last_login_at' => now()]);
        }
    }
}

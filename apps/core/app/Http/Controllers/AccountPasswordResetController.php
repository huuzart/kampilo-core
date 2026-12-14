<?php

namespace App\Http\Controllers;

use App\Http\Responses\PasswordResetLinkResponse;
use App\Identity\PasswordResetSmtp;
use App\Models\User;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Support\Str;
use Laravel\Fortify\Http\Controllers\PasswordResetLinkController;
use Laravel\Fortify\Http\Requests\SendPasswordResetLinkRequest;
use Throwable;

final class AccountPasswordResetController extends PasswordResetLinkController
{
    public function store(SendPasswordResetLinkRequest $request): Responsable
    {
        $email = Str::lower(trim($request->validated('email')));
        $user = User::query()->where('email', $email)->first();
        if ($user === null) {
            return new PasswordResetLinkResponse('account_unknown');
        }
        if (! $user->hasConfirmedIdentity()) {
            return new PasswordResetLinkResponse('account_pending');
        }
        if (app()->environment('production') && ! app(PasswordResetSmtp::class)->configured()) {
            return new PasswordResetLinkResponse('mail_unavailable');
        }
        $request->merge(['email' => $email]);
        try {
            return parent::store($request);
        } catch (Throwable) {
            return new PasswordResetLinkResponse('mail_unavailable');
        }
    }
}

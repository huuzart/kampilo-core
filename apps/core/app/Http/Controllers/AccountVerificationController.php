<?php

namespace App\Http\Controllers;

use App\Identity\VerificationMailFailure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Http\Controllers\EmailVerificationNotificationController;

final class AccountVerificationController extends EmailVerificationNotificationController
{
    public function store(Request $request)
    {
        if ($request->except('_token') !== [] || $request->query() !== []) {
            throw ValidationException::withMessages(['verification' => 'Deze aanvraag geldt uitsluitend voor je eigen accountadres.']);
        }
        $request->session()->forget('status');
        try {
            return parent::store($request);
        } catch (VerificationMailFailure) {
            $message = 'We konden de verzending niet bevestigen. Probeer later opnieuw of neem contact op met Kampilo.';
            if ($request->expectsJson()) {
                return new JsonResponse(['message' => $message, 'code' => 'verification_mail_unavailable'], 503, ['Cache-Control' => 'private, no-store']);
            }

            return back()->withErrors(['verification' => $message]);
        }
    }
}

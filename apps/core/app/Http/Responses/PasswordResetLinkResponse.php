<?php

namespace App\Http\Responses;

use App\Security\AuthenticationEvents;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Password;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\SuccessfulPasswordResetLinkRequestResponse;

class PasswordResetLinkResponse implements FailedPasswordResetLinkRequestResponse, SuccessfulPasswordResetLinkRequestResponse
{
    public function __construct(private readonly string $status = '') {}

    private function message(): string
    {
        return match ($this->status) {
            'account_unknown' => 'Dit e-mailadres is niet gekend bij Kampilo.',
            'account_pending' => 'Dit account is nog niet geactiveerd. Neem contact op met Kampilo.',
            'mail_unavailable' => 'De resetmail kon nog niet worden bevestigd. Neem contact op met Kampilo of probeer later opnieuw.',
            Password::RESET_THROTTLED => 'Er is onlangs al een resetmail aangevraagd. Controleer je mailbox of probeer later opnieuw.',
            default => 'De resetmail is aangevraagd. Controleer je mailbox om je wachtwoord opnieuw in te stellen.',
        };
    }

    public function toResponse($request): JsonResponse|RedirectResponse
    {
        // User-selected public feedback exposes only account status, never tenant memberships.
        AuthenticationEvents::mark($this->status === Password::RESET_THROTTLED ? 'throttled' : 'requested');

        return $request->wantsJson()
            ? response()->json(['message' => $this->message()])
            : back()->with('status', $this->message());
    }
}

<?php

namespace App\Http\Requests\Settings;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\ViewErrorBag;
use Laravel\Fortify\InteractsWithTwoFactorState;

class TwoFactorAuthenticationRequest extends FormRequest
{
    use InteractsWithTwoFactorState {
        neverFinishedConfirmingTwoFactorAuthentication as private frameworkNeverFinishedConfirmingTwoFactorAuthentication;
    }

    protected function neverFinishedConfirmingTwoFactorAuthentication(int $currentTime): bool
    {
        $errors = $this->session()->get('errors');
        // Preserve Fortify's one-response setup retry using the non-secret error bag.
        // Authenticator codes are excluded from old input; confirmation still uses Fortify.
        $retry = $errors instanceof ViewErrorBag && $errors->getBag('confirmTwoFactorAuthentication')->has('code');

        return ! $retry && $this->frameworkNeverFinishedConfirmingTwoFactorAuthentication($currentTime);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [];
    }
}

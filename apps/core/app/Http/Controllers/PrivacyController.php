<?php

namespace App\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

final class PrivacyController
{
    public function privacy(): Response
    {
        return $this->page('legal/privacy');
    }

    public function cookies(): Response
    {
        return $this->page('legal/cookies');
    }

    private function page(string $component): Response
    {
        $contact = config('privacy.contact');
        $operator = config('privacy.operator');

        // Only operator-supplied public details. Never infer contact from a signed-in user or SMTP settings.
        return Inertia::render($component, ['legal' => [
            'retention' => config('security_alerts.environment') === 'dev' && config('access_audit.enabled') === true
                && config('access_audit.prune_approved') === true && (string) config('access_audit.retention_days') === '90',
            'operator' => is_string($operator) && trim($operator) !== '' ? trim($operator) : 'huuzart',
            'address' => is_string($address = config('privacy.address')) && strlen($address) <= 250 ? trim($address) : null,
            'contact' => is_string($contact) && strlen($contact) <= 254
                && filter_var($contact, FILTER_VALIDATE_EMAIL) !== false ? $contact : null,
            'sessionMinutes' => (int) config('session.lifetime'),
            'closeOnExit' => (bool) config('session.expire_on_close'),
            'sessionCookie' => (string) config('session.cookie'),
            // Laravel SessionGuard's default is 576000 minutes when the guard has no override.
            'rememberDays' => (int) ceil((int) config('auth.guards.web.remember', 576000) / 1440),
        ]]);
    }
}

<?php

namespace App\Http;

use Illuminate\Support\Str;

final class AppAccessLocation
{
    public static function forSubject(mixed $organisation, mixed $app, mixed $kind, mixed $subject, ?string $change = null): ?string
    {
        if (! is_string($organisation) || ! Str::isUuid($organisation) || ! is_string($subject) || ! Str::isUuid($subject)
            || ! is_string($app) || preg_match('/\Akampilo\.[a-z][a-z0-9-]{0,90}\z/D', $app) !== 1
            || ! in_array($kind, ['user', 'group'], true) || ! in_array($change, [null, 'grant', 'revoke'], true)) {
            return null;
        }

        return route('organisation-navigation.web.app-access', compact('organisation', 'app', 'kind', 'subject') + ($change === null ? [] : ['change' => $change]), false);
    }

    public static function allowed(mixed $path): ?string
    {
        if (! is_string($path) || strlen($path) > 250
            || preg_match('~\A/organisations/([^/]+)/settings/app-access\?app=([^&]+)&kind=(user|group)&subject=([^&]+)(?:&change=(grant|revoke))?\z~D', $path, $parts) !== 1) {
            return null;
        }

        return self::forSubject($parts[1], $parts[2], $parts[3], $parts[4], $parts[5] ?? null) === $path ? $path : null;
    }
}

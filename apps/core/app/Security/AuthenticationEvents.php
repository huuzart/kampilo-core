<?php

namespace App\Security;

use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Laravel\Fortify\Events\TwoFactorAuthenticationChallenged;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;
use Throwable;

/** One outcome per explicit authentication request, after redirects and throttles have been rendered. */
final class AuthenticationEvents
{
    private const MARK = 'kampilo.authentication.result';
    private const ROUTES = [
        'login.store' => 'login',
        'two-factor.login.store' => 'mfa',
        'core.mfa.store' => 'privileged_mfa',
        'password.email' => 'reset',
    ];

    public static function register(): void
    {
        Event::listen(Login::class, static function (Login $event): void {
            if ($event->user instanceof User && request()->routeIs('login.store', 'two-factor.login.store')) {
                self::mark('success', $event->user);
            }
        });
        Event::listen(Failed::class, static function (): void {
            if (request()->routeIs('login.store')) {
                self::mark('failed');
            }
        });
        Event::listen(TwoFactorAuthenticationChallenged::class, static fn () => self::mark('challenged'));
        Event::listen(TwoFactorAuthenticationFailed::class, static fn () => self::mark('failed'));
        Event::listen(RequestHandled::class, static function (RequestHandled $event): void {
            try {
                self::finish($event);
            } catch (Throwable) {
                // A failed observation must never change a login response or log request/SQL details.
                try {
                    // Outside the database and mail service. Store only a failure time.
                    @touch(storage_path('framework/kampilo-authentication-unavailable'));
                } catch (Throwable) {
                    // Authentication must still complete if storage is unavailable.
                }
                error_log('KAMPILO_AUTHENTICATION_LOG_UNAVAILABLE');
            }
        });
    }

    /** Fortify uses form-request copies. Mark the original HTTP request, never the credentials. */
    public static function mark(string $outcome, ?User $actor = null): void
    {
        request()->attributes->set(self::MARK, [$outcome, $actor?->getKey()]);
    }

    private static function finish(RequestHandled $event): void
    {
        $request = $event->request;
        $stage = self::ROUTES[$request->route()?->getName()] ?? null;
        if ($stage === null || ! $request->isMethod('POST')) {
            return;
        }

        [$marked, $actor] = $request->attributes->get(self::MARK, [null, null]);
        $status = $event->response->getStatusCode();
        $outcome = match (true) {
            $status >= 500 => 'unavailable',
            $status === 429, $marked === 'throttled' => 'throttled',
            $marked === 'failed' => 'failed',
            $status >= 400 => 'invalid',
            in_array($marked, ['success', 'challenged', 'requested'], true) => $marked,
            default => 'invalid',
        };

        // Do not turn arbitrary usernames into new rows after the source limiter has fired.
        $account = null;
        if (in_array($stage, ['login', 'reset'], true) && ($outcome !== 'throttled' || $marked === 'throttled')) {
            $email = $request->input('email');
            if (is_string($email) && strlen($email) <= 255 && filter_var(trim($email), FILTER_VALIDATE_EMAIL)) {
                $account = self::tag('account', strtolower(trim($email)));
            }
        }
        $ip = $request->ip();
        $source = is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP) ? self::tag('source', inet_pton($ip)) : null;
        $now = now('UTC');
        $row = [
            'id' => (string) Str::uuid7(), 'stage' => $stage, 'outcome' => $outcome,
            'actor_id' => $outcome === 'success' ? $actor : null,
            'account_tag' => $account, 'source_tag' => $source, 'attempts' => 1,
            'first_at' => $now, 'last_at' => $now,
        ];
        $table = DB::table('authentication_events');
        if ($outcome !== 'throttled') {
            $table->insert($row);
            return;
        }

        // Group simultaneous blocks per second without counting older attempts across a five-minute boundary.
        $row['bucket_tag'] = self::tag('bucket', implode('|', [$now->format('YmdHis'), $stage, $account, $source]));
        $table->upsert([$row], ['bucket_tag'], ['attempts' => DB::raw('attempts + 1'), 'last_at']);
    }

    private static function tag(string $purpose, string $value): string
    {
        $key = config('app.key');
        if (! is_string($key) || $key === '') {
            throw new \LogicException('MISSING_AUTHENTICATION_LOG_KEY');
        }

        return hash_hmac('sha256', "kampilo.auth.v1\0".$purpose."\0".$value, $key);
    }
}

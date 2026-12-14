<?php

namespace App\Providers;

use App\Actions\Fortify\ResetUserPassword;
use App\Http\Controllers\AccountPasswordResetController;
use App\Http\Controllers\AccountVerificationController;
use App\Http\Middleware\ProgressiveAccountThrottle;
use App\Http\Responses\PasswordResetLinkResponse;
use App\Identity\PasswordResetSmtp;
use App\Models\User;
use App\Security\PasswordRequirements;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\SuccessfulPasswordResetLinkRequestResponse;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\Http\Controllers\EmailVerificationNotificationController;
use Laravel\Fortify\Http\Controllers\PasswordResetLinkController;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(PasswordResetLinkController::class, AccountPasswordResetController::class);
        $this->app->bind(EmailVerificationNotificationController::class, AccountVerificationController::class);
        $this->app->bind(SuccessfulPasswordResetLinkRequestResponse::class, PasswordResetLinkResponse::class);
        $this->app->bind(FailedPasswordResetLinkRequestResponse::class, PasswordResetLinkResponse::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        VerifyEmail::toMailUsing(static function ($user, string $url): MailMessage {
            abort_unless($user instanceof User, 403);

            return (new MailMessage)->subject('Bevestig je Kampilo-accountadres')
                ->greeting('Bevestig je e-mailadres')
                ->line('Klik hieronder om het e-mailadres van je Kampilo-account te bevestigen. Deze bevestiging geldt voor je account bij al je organisaties.')
                ->action('E-mailadres bevestigen', $url)
                ->line('De link is één uur geldig. Heb je dit niet aangevraagd? Dan hoef je niets te doen.');
        });
        ResetPassword::toMailUsing(function ($user, string $token) {
            abort_unless($user instanceof User && $user->hasConfirmedIdentity(), 403);
            $message = (new MailMessage)->subject('Stel je Kampilo-wachtwoord opnieuw in')
                ->greeting('Je wachtwoord herstellen')->line('Je hebt gevraagd om je Kampilo-wachtwoord opnieuw in te stellen.')
                ->action('Nieuw wachtwoord kiezen', url(route('password.reset', ['token' => $token, 'email' => $user->getEmailForPasswordReset()], false)))
                ->line('Heb je dit niet aangevraagd? Je hoeft niets te doen. Deze link verloopt binnen één uur.');

            return app(PasswordResetSmtp::class)->prepare($message, $user->email);
        });
        $this->configureActions();
        $this->configureViews();
        $this->configureRateLimiting();
    }

    /**
     * Configure Fortify actions.
     */
    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(fn (Request $request) => Inertia::render('auth/login', [
            'canResetPassword' => Features::enabled(Features::resetPasswords()),
            'status' => $request->session()->get('status'),
        ]));

        Fortify::resetPasswordView(fn (Request $request) => Inertia::render('auth/reset-password', [
            'email' => $request->email,
            'token' => $request->route('token'),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
            'passwordRequirements' => PasswordRequirements::labels(),
        ]));

        Fortify::requestPasswordResetLinkView(fn (Request $request) => Inertia::render('auth/forgot-password', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::verifyEmailView(fn (Request $request) => Inertia::render('auth/verify-email', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::twoFactorChallengeView(fn () => Inertia::render('auth/two-factor-challenge'));

        Fortify::confirmPasswordView(fn () => Inertia::render('auth/confirm-password'));
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('core-mfa', function (Request $request) {
            return [Limit::perMinute(6)->by('core-mfa-account:'.($request->user()->id ?? 'guest')), Limit::perMinute(12)->by('core-mfa-address:'.$request->ip())];
        });

        RateLimiter::for('password-confirmation', function (Request $request) {
            return Limit::perMinute(5)->by(($request->user()?->getAuthIdentifier() ?? 'anonymous').'|'.$request->ip());
        });

        $this->app->booted(function (): void {
            $router = $this->app->make(Router::class);
            $routes = $router->getRoutes();
            $routes->refreshNameLookups();
            $reset = $routes->getByName('password.email');
            if ($reset !== null) {
                $reset->middleware(['throttle:30,1', ProgressiveAccountThrottle::class]);
            }
            $login = $routes->getByName('login.store');
            if ($login !== null) {
                $login->middleware(ProgressiveAccountThrottle::class);
            }
            $confirmation = $routes->getByName('password.confirm.store');
            if ($confirmation !== null && ! in_array('throttle:password-confirmation', (array) $confirmation->getAction('middleware'), true)) {
                $confirmation->middleware('throttle:password-confirmation');
            }

            // Cached routes can load after this provider's boot callback.
            // Match only the framework confirmation route before middleware is gathered.
            $router->matched(static function (RouteMatched $event): void {
                if (in_array($event->route->getName(), ['password.email', 'login.store'], true) && ! in_array(ProgressiveAccountThrottle::class, (array) $event->route->getAction('middleware'), true)) {
                    $event->route->middleware(['throttle:30,1', ProgressiveAccountThrottle::class]);
                }
                if ($event->route->getName() === 'password.confirm.store'
                    && ! in_array('throttle:password-confirmation', (array) $event->route->getAction('middleware'), true)) {
                    $event->route->middleware('throttle:password-confirmation');
                }
            });
        });

        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute(30)->by($request->ip());
        });

    }
}

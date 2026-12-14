<?php

namespace App\Providers;

use App\Database\CombellMySqlConnector;
use App\Domains\DomainTxtResolver;
use App\Domains\ProcessDnsTxtResolver;
use App\Http\Middleware\CanonicalHost;
use App\Identity\VerificationMailChannel;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\Channels\MailChannel;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(DomainTxtResolver::class, ProcessDnsTxtResolver::class);
        $this->app->bind('db.connector.mysql', CombellMySqlConnector::class);
        $this->app->bind(MailChannel::class, VerificationMailChannel::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureCanonicalUrls();
        $this->configureDefaults();
    }

    /**
     * Bind generated identity links to the validated configured origin.
     */
    private function configureCanonicalUrls(): void
    {
        $root = CanonicalHost::configuredRootUrl();
        if ($root === null) {
            throw new \LogicException('CANONICAL_URL_CONFIGURATION_INVALID');
        }
        // Bind runtime identity URLs without embedding the build host in Wayfinder browser routes.
        URL::formatHostUsing(static fn (string $host): string => $root);
        URL::forceScheme((string) parse_url($root, PHP_URL_SCHEME));
    }

    /** Configure the normal framework defaults. */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}

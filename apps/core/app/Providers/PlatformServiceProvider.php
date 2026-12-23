<?php

namespace App\Providers;

use App\Apps\InstalledApps;
use App\Apps\OrganisationProjectAppAccess;
use App\Apps\OrganisationProjectRoles;
use App\Contacts\ContactExtensionsRegistry;
use App\Contacts\ScopedContactDirectory;
use App\Contacts\ScopedContactSelection;
use App\Http\Middleware\ProtectMfaConfiguration;
use App\Identity\Invitations\InvitationStatusRegistration;
use App\Models\CoreAccessToken;
use App\Notifications\AuditedMutations;
use App\Notifications\BoundedMailSender;
use App\Notifications\NotificationMailSender;
use App\Notifications\RegisteredNotifications;
use App\Security\AccessPolicy;
use App\Security\AuthenticationEvents;
use App\Security\CentralPermissionRegistry;
use App\Security\CentralRolePresetRegistry;
use App\Security\CorePermissions;
use App\Security\CurrentAuthorization;
use App\Security\DenyAccess;
use App\Security\ManagedAccess;
use App\Security\PrivilegedMfa;
use Illuminate\Auth\Events\Logout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Http\Kernel as HttpKernelContract;
use Illuminate\Foundation\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Kampilo\Contracts\Authorization;
use Kampilo\Contracts\ContactDirectory;
use Kampilo\Contracts\ContactSelection;
use Kampilo\Contracts\ContactExtensionRegistry;
use Kampilo\Contracts\MutationRecorder;
use Kampilo\Contracts\NotificationRegistry;
use Kampilo\Contracts\PermissionRegistry;
use Kampilo\Contracts\PermissionSynchronizer;
use Kampilo\Contracts\ProjectAppAccess;
use Kampilo\Contracts\ProjectAppRegistry;
use Kampilo\Contracts\ProjectRoleDefinitions;
use Kampilo\Contracts\RolePresetRegistry;
use Kampilo\Contracts\WorkspaceNotices;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationEvent;
use Laravel\Fortify\Events\ValidTwoFactorAuthenticationCodeProvided;
use Laravel\Sanctum\Sanctum;

class PlatformServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(AccessPolicy::class, function (): AccessPolicy {
            if (config('control_onboarding.management') === 'control'
                && app(\App\Licensing\VerifiedLicenses::class)->trustedKeys() === []) {
                return new DenyAccess;
            }

            return app(ManagedAccess::class);
        });
        $this->app->singleton(InstalledApps::class);
        $this->app->singleton(ProjectAppRegistry::class);
        $this->app->singleton(WorkspaceNotices::class);
        $this->app->bind(ProjectAppAccess::class, OrganisationProjectAppAccess::class);
        $this->app->bind(ProjectRoleDefinitions::class, OrganisationProjectRoles::class);
        // Declarations are in-memory only; database synchronization is a release operation.
        $this->app->singleton(CentralPermissionRegistry::class);
        $this->app->alias(CentralPermissionRegistry::class, PermissionSynchronizer::class);
        $this->app->singleton(PermissionRegistry::class, fn () => $this->app->make(CentralPermissionRegistry::class));
        $this->app->make(PermissionRegistry::class)->register('core', CorePermissions::definitions());
        $this->app->singleton(CentralRolePresetRegistry::class);
        $this->app->singleton(RolePresetRegistry::class, fn () => $this->app->make(CentralRolePresetRegistry::class));
        $this->app->singleton(RegisteredNotifications::class);
        $this->app->bind(Authorization::class, CurrentAuthorization::class);
        $this->app->bind(\Kampilo\Contracts\GroupDirectory::class, \App\Security\OrganisationGroups::class);
        $this->app->bind(ContactDirectory::class, ScopedContactDirectory::class);
        $this->app->bind(ContactSelection::class, ScopedContactSelection::class);
        $this->app->singleton(ContactExtensionsRegistry::class);
        $this->app->singleton(ContactExtensionRegistry::class, fn () => $this->app->make(ContactExtensionsRegistry::class));
        $this->app->bind(MutationRecorder::class, AuditedMutations::class);
        $this->app->singleton(NotificationRegistry::class, fn () => $this->app->make(RegisteredNotifications::class));
        $this->app->bind(NotificationMailSender::class, BoundedMailSender::class);
        $this->app->make(InstalledApps::class)->load($this->app);
    }

    public function boot(): void
    {
        $this->callAfterResolving(HttpKernelContract::class, function (Kernel $kernel): void {
            $kernel->appendMiddlewareToGroup('web', ProtectMfaConfiguration::class);
        });
        AuthenticationEvents::register();
        Event::listen(Logout::class, static function (Logout $event): void {
            if ($event->user instanceof \App\Models\User) {
                request()->attributes->set('kampilo.audit_actor', $event->user->getKey());
            }
        });
        InvitationStatusRegistration::register($this->app->make(NotificationRegistry::class));
        Sanctum::usePersonalAccessTokenModel(CoreAccessToken::class);
        RateLimiter::for('core-api', fn (Request $request) => Limit::perMinute(120)->by(hash('sha256', $request->bearerToken() ?? (string) $request->ip())));
        Event::listen([ValidTwoFactorAuthenticationCodeProvided::class, TwoFactorAuthenticationConfirmed::class], function (TwoFactorAuthenticationEvent $event): void {
            app(PrivilegedMfa::class)->record(request(), $event->user);
        });
        Event::listen([Logout::class, TwoFactorAuthenticationDisabled::class], function (): void {
            if (request()->hasSession()) {
                request()->session()->forget(PrivilegedMfa::SESSION_KEY);
            }
        });
    }
}

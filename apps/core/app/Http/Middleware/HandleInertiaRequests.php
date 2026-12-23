<?php

namespace App\Http\Middleware;

use App\Apps\WorkspaceNavigation;
use App\Http\ProjectRoleConfirmation;
use App\Models\User;
use App\Organisations\OrganisationProvisioning;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'projectRoleMfa' => fn () => $request->isMethod('GET') && $request->routeIs('core-project-roles.web.index', 'project-roles.web.configuration')
                ? app(ProjectRoleConfirmation::class)->resume($request) : null,
            'name' => config('app.name'),
            'navigation' => fn () => app(WorkspaceNavigation::class)->forRequest($request),
            'navigationSection' => fn () => app(WorkspaceNavigation::class)->selectionForRequest($request),
            'provisioning' => fn () => ['canCreate' => $request->user() instanceof User && app(OrganisationProvisioning::class)->canCreate($request->user())],
            'organisationContext' => fn () => $request->attributes->get('kampilo.organisation'),
            'release' => $request->user() || ($request->isMethod('GET') && $request->routeIs('login')) ? [
                'application' => config('version.application'),
                'version' => config('version.version'),
                'commit' => config('version.commit'),
            ] : null,
            'auth' => [
                'user' => $request->user() instanceof User ? [...$request->user()->only(['id', 'name', 'first_name', 'email', 'email_verified_at', 'profile_incomplete']), 'identityConfirmed' => $request->user()->hasConfirmedIdentity()] : null,
            ],
            'sidebarOpen' => ! in_array($request->cookie('kampilo_choice'), ['v1.preferences', 'v1.d', 'v1.dn', 'v1.di'], true) || $request->cookie('sidebar_state') !== 'false',
        ];
    }
}

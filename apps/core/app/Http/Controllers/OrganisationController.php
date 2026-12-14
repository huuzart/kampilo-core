<?php

namespace App\Http\Controllers;

use App\Identity\Access\OriginalOwnerBootstrap;
use App\Licensing\VerifiedLicenses;
use App\Models\User;
use App\Tenancy\OrganisationAccess;
use App\Tenancy\TestTenantHosts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class OrganisationController extends Controller
{
    public function index(Request $request, OrganisationAccess $access): Response
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $selected = $request->attributes->get('kampilo.host_organisation_id');
        if (is_string($selected) && $request->is('dashboard')) {
            $access->resolve($actor, $selected);

            return redirect('/organisations/'.$selected);
        }
        $organisations = $access->organisations($actor);
        foreach ($organisations as &$organisation) {
            $url = app(TestTenantHosts::class)->workspace($organisation['id']);
            if ($url !== null && ! isset($organisation['status'])) {
                $organisation['workspaceUrl'] = $url;
            }
        }
        unset($organisation);

        return $this->respond($request, 'dashboard', ['organisations' => $organisations]);
    }

    public function show(Request $request, string $organisation, OrganisationAccess $access): Response
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        if ($request->bearerToken() === null) {
            app(OriginalOwnerBootstrap::class)->initialize($actor, $organisation);
        }
        if (DB::table('control_organisation_profiles')->where('organisation_id', $organisation)->exists()
            && DB::table('memberships')->where('organisation_id', $organisation)->where('user_id', $actor->id)->where('status', 'active')->exists()
            && (! app(VerifiedLicenses::class)->organisationAllowed($organisation)
                || DB::table('organisations')->where('id', $organisation)->value('status') !== 'active')) {
            return redirect('/organisations/'.$organisation.'/onboarding');
        }
        $context = $access->resolve($actor, $organisation);

        $request->attributes->set('kampilo.organisation', $context->organisation());

        return $this->respond($request, 'workspace', [
            'organisation' => $context->organisation(),
            'permissions' => $context->permissions,
            'apps' => [],
        ]);
    }

    /** @param array<string, mixed> $props */
    private function respond(Request $request, string $component, array $props): Response
    {
        // JSON uses the same cookie-authenticated web route and operations, not OAuth.
        $response = $request->expectsJson() && ! $request->header('X-Inertia')
            ? response()->json($props)
            : Inertia::render($component, $props)->toResponse($request);

        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}

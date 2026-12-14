<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Tenancy\OrganisationAccess;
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
        return $this->respond($request, 'dashboard', ['organisations' => $organisations]);
    }

    public function show(Request $request, string $organisation, OrganisationAccess $access): Response
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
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

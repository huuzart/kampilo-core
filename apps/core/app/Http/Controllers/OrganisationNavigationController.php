<?php

namespace App\Http\Controllers;

use App\Apps\WorkspaceNavigation;
use App\Contacts\CatalogService;
use App\Security\PermissionDecisions;
use App\Settings\OrganisationSettings;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Kampilo\Contracts\Authorization;
use Kampilo\Contracts\ExecutionContext;
use Symfony\Component\HttpFoundation\Response;

final class OrganisationNavigationController extends Controller
{
    public function settings(Request $request, OrganisationSettings $settings): Response
    {
        $context = $this->context($request);
        abort_unless($settings->canView($context), 403);

        return $this->respond($request, 'organisation-settings', $settings->listing($context, $request->attributes->get('kampilo.organisation')));
    }

    public function personalRelations(Request $request, CatalogService $catalog): Response
    {
        $context = $this->context($request);

        return $this->respond($request, 'organisation-settings', [
            'organisation' => $request->attributes->get('kampilo.organisation'),
            'cards' => [],
            'personalRelations' => $catalog->personalRelations($context),
        ]);
    }

    public function apps(Request $request, WorkspaceNavigation $navigation): Response
    {
        $context = $this->context($request);

        return $this->respond($request, 'app-launcher', ['organisation' => $request->attributes->get('kampilo.organisation'), 'apps' => $navigation->appLinks($context)]);
    }

    public function rights(Request $request, Authorization $authorization, PermissionDecisions $decisions): Response
    {
        $context = $this->context($request);
        $authorization->require($context, 'core', 'core.permissions.view');

        return $this->respond($request, 'access-rights', ['organisation' => $request->attributes->get('kampilo.organisation'), 'permissions' => $decisions->listing($context), 'groupsUrl' => $authorization->allows($context, 'core', 'core.groups.view') ? '/organisations/'.$context->organisationId.'/groups' : null]);
    }

    private function context(Request $request): ExecutionContext
    {
        abort_unless($request->query() === [] && $request->all() === [], 422);
        $context = $request->attributes->get('kampilo.context');
        abort_unless($context instanceof ExecutionContext, 404);

        return $context;
    }

    /** @param array<string,mixed> $props */
    private function respond(Request $request, string $page, array $props): Response
    {
        $response = $request->is('api/*') || ($request->expectsJson() && ! $request->header('X-Inertia')) ? response()->json($props) : Inertia::render($page, $props)->toResponse($request);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}

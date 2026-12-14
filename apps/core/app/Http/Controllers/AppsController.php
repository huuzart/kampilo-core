<?php

namespace App\Http\Controllers;

use App\Apps\AppLifecycle;
use App\Apps\AppManagementGrant;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Kampilo\Contracts\Authorization;
use Kampilo\Contracts\ExecutionContext;
use Symfony\Component\HttpFoundation\Response;

class AppsController extends Controller
{
    public function index(Request $request, AppLifecycle $apps, Authorization $authorization): Response
    {
        $context = $this->context($request);
        $props = ['organisation' => $request->attributes->get('kampilo.organisation'), 'apps' => $apps->listing($context), 'canManage' => $authorization->allows($context, 'core', 'core.apps.manage')];

        return $request->is('api/*') ? response()->json($props) : Inertia::render('apps', [...$props, 'canManageRights' => $authorization->allows($context, 'core', 'core.apps.manage') && $authorization->allows($context, 'core', 'core.permissions.manage')])->toResponse($request);
    }

    public function update(Request $request, string $organisation, string $appId, AppLifecycle $apps): Response
    {
        abort_unless(count(array_diff(array_keys($request->all()), ($request->is('api/*') ? ['enabled', 'activationVersion'] : ['enabled', 'activationVersion', '_token']))) === 0, 422);
        $input = $request->validate(['enabled' => ['required', 'boolean:strict'], 'activationVersion' => ['required', 'integer', 'min:0']]);
        $apps->setEnabled($this->context($request), $appId, (bool) $input['enabled'], (int) $input['activationVersion'], $request);

        return $request->is('api/*') ? response()->json(['data' => $apps->listing($this->context($request))]) : redirect('/organisations/'.$organisation.'/apps');
    }

    public function managementPreview(Request $request, string $organisation, string $appId, AppManagementGrant $grants): Response
    {
        return response()->json($grants->preview($this->context($request), $appId));
    }

    public function grantManagement(Request $request, string $organisation, string $appId, AppManagementGrant $grants): Response
    {
        abort_unless(count(array_diff(array_keys($request->all()), $request->is('api/*') ? ['permissionsHash', 'idempotencyKey'] : ['permissionsHash', 'idempotencyKey', '_token'])) === 0, 422);
        $input = $request->validate(['permissionsHash' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/D'], 'idempotencyKey' => ['required', 'uuid']]);
        $result = $grants->grant($this->context($request), $appId, $input, $request);

        return $request->is('api/*') ? response()->json(['data' => $result]) : redirect('/organisations/'.$organisation.'/apps')->with('status', 'App-beheerrechten expliciet toegekend. Verdeel gebruikersrechten via Groepen.');
    }

    private function context(Request $request): ExecutionContext
    {
        $context = $request->attributes->get('kampilo.context');
        abort_unless($context instanceof ExecutionContext, 404);

        return $context;
    }
}

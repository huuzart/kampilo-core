<?php

namespace App\Http\Controllers;

use App\Apps\OrganisationProjectAppAccess;
use App\Http\AppAccessLocation;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Kampilo\Contracts\ExecutionContext;
use Symfony\Component\HttpFoundation\Response;

final class OrganisationAppAccessController extends Controller
{
    public function index(Request $request, OrganisationProjectAppAccess $access): Response
    {
        $context = $request->attributes->get('kampilo.context');
        abort_unless($context instanceof ExecutionContext, 404);
        $api = $request->is('api/*');
        $input = $request->validate([
            'app' => ['nullable', 'string', 'max:100'], 'kind' => ['nullable', 'in:user,group'], 'after' => ['nullable', 'uuid'],
            ...($api ? [] : ['subject' => ['nullable', 'uuid'], 'change' => ['nullable', 'in:grant,revoke']]),
        ]);
        $app = $input['app'] ?? null;
        $kind = $input['kind'] ?? 'user';
        $focus = $input['subject'] ?? null;
        $data = $access->settings($context, $app, $kind, $input['after'] ?? null, $focus) + [
            'organisation' => $request->attributes->get('kampilo.organisation'), 'selectedApp' => $app, 'kind' => $kind,
        ];

        if ($api) {
            return response()->json($data);
        }

        $opening = $app === null ? null : $access->openingRequirements($context, $app);

        $status = $request->session()->get('appAccessStatus');
        if ($status === 'confirm' && isset($input['change'], $data['items'][0]) && $data['items'][0]['enabled'] === ($input['change'] === 'grant')) {
            $status = 'already';
        }

        return Inertia::render('organisation-app-access', $data + [
            'opening' => $opening,
            'openingStatus' => $app !== null && $opening !== null && $focus !== null && $kind === 'user' ? $access->openingStatus($context, $app, $focus, $opening['permission']) : null,
            'focusedSubject' => $focus, 'accessStatus' => $status,
        ])->toResponse($request);
    }

    public function update(Request $request, string $organisation, OrganisationProjectAppAccess $access): Response
    {
        $context = $request->attributes->get('kampilo.context');
        abort_unless($context instanceof ExecutionContext, 404);
        $data = $request->validate([
            'app' => ['required', 'string', 'max:100'], 'kind' => ['required', 'in:user,group'],
            'subject' => ['required', 'uuid'], 'enabled' => ['required', 'boolean'], 'version' => ['required', 'integer', 'min:0'],
        ]);
        $access->set($context, $data['app'], $data['kind'], $data['subject'], $request->boolean('enabled'), (int) $data['version'], $request);

        if ($request->is('api/*')) {
            return response()->noContent();
        }
        $return = AppAccessLocation::forSubject($organisation, $data['app'], $data['kind'], $data['subject']);
        abort_unless($return !== null, 422);

        return redirect($return, 303)->with('appAccessStatus', $request->boolean('enabled') ? 'granted' : 'revoked');
    }
}

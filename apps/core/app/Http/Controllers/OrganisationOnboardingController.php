<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Organisations\OrganisationProvisioning;
use App\Organisations\ProvisioningContext;
use App\Security\PrivilegedMfa;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class OrganisationOnboardingController extends Controller
{
    private function context(Request $request, OrganisationProvisioning $service): ProvisioningContext|Response
    {
        $actor = $request->user();
        abort_unless($actor instanceof User && $service->canCreate($actor), 403);
        if (! app(PrivilegedMfa::class)->verified($request, $actor)) {
            if ($request->expectsJson()) {
                abort(403, 'Recente MFA is vereist.');
            }

            return redirect()->route('security.edit')->with('status', 'Bevestig MFA vóór het aanmaken van een organisatie.');
        }
        $proof = $request->session()->get(PrivilegedMfa::SESSION_KEY);
        abort_unless(is_array($proof) && is_string($proof['configuration'] ?? null) && is_int($proof['verified_at'] ?? null), 403);

        return new ProvisioningContext($actor->id, (string) Str::uuid7(), $proof['configuration'], $proof['verified_at']);
    }

    public function create(Request $request, OrganisationProvisioning $service): Response
    {
        $context = $this->context($request, $service);
        if ($context instanceof Response) {
            return $context;
        }

        return Inertia::render('organisations/create')->toResponse($request);
    }

    public function store(Request $request, OrganisationProvisioning $service): Response
    {
        $context = $this->context($request, $service);
        if ($context instanceof Response) {
            return $context;
        }
        abort_if(array_diff(array_keys($request->except('_token')), ['name', 'idempotency_key']) !== [], 422, 'Onbekende velden.');
        $input = $request->validate(['name' => ['required', 'string', 'max:120'], 'idempotency_key' => ['required', 'uuid']]);
        $result = $service->create($context, $input['name'], $input['idempotency_key']);

        return $request->expectsJson() ? response()->json($result, $result['replayed'] ? 200 : 201)
            : redirect('/organisations/'.$result['organisation']['id']);
    }
}

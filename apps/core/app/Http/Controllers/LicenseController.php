<?php

namespace App\Http\Controllers;

use App\Licensing\VerifiedLicenses;
use App\Models\User;
use App\Organisations\OrganisationProvisioning;
use App\Organisations\ProvisioningContext;
use App\Security\PrivilegedMfa;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Kampilo\Contracts\Licensing\DocumentFailure;
use Symfony\Component\HttpFoundation\Response;

final class LicenseController extends Controller
{
    private function context(Request $request): ProvisioningContext|Response
    {
        $actor = $request->user();
        abort_unless($actor instanceof User && app(OrganisationProvisioning::class)->canCreate($actor), 403);
        if (! app(PrivilegedMfa::class)->verified($request, $actor)) {
            if ($request->expectsJson()) {
                abort(403, 'Recente MFA is vereist.');
            }

            return redirect()->route('security.edit')->with('status', 'Bevestig MFA vóór licentiebeheer.');
        }
        $proof = $request->session()->get(PrivilegedMfa::SESSION_KEY);
        abort_unless(is_array($proof) && is_string($proof['configuration'] ?? null) && is_int($proof['verified_at'] ?? null), 403);

        return new ProvisioningContext($actor->id, (string) Str::uuid7(), $proof['configuration'], $proof['verified_at']);
    }

    public function index(Request $request, VerifiedLicenses $licenses): Response
    {
        $context = $this->context($request);
        if ($context instanceof Response) {
            return $context;
        }
        abort_if(array_diff(array_keys($request->query()), ['includeAppScope']) !== [], 422, 'Onbekende queryvelden.');
        $request->validate(['includeAppScope' => ['sometimes', 'string', 'in:0,1']]);
        $data = $licenses->listing($context, ! $request->expectsJson() || $request->query('includeAppScope') === '1');

        return $request->expectsJson() ? response()->json($data) : Inertia::render('installation/licenses', $data)->toResponse($request);
    }

    public function store(Request $request, VerifiedLicenses $licenses): Response
    {
        $context = $this->context($request);
        if ($context instanceof Response) {
            return $context;
        }
        abort_if(array_diff(array_keys($request->except('_token')), ['bundle', 'allow_provisioning']) !== [], 422, 'Onbekende velden.');
        $input = $request->validate(['bundle' => ['required', 'string', 'max:65536'], 'allow_provisioning' => ['required', 'boolean']]);
        try {
            $result = $licenses->import($context, $input['bundle'], (bool) $input['allow_provisioning']);
        } catch (DocumentFailure $error) {
            throw ValidationException::withMessages(['bundle' => $error->reason]);
        }

        return $request->expectsJson() ? response()->json($result, $result['replayed'] ? 200 : 201)
            : redirect('/installation/licenses')->with('status', 'Ondertekende licentie gecontroleerd en opgeslagen.');
    }
}

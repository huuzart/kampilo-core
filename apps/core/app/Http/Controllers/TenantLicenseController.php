<?php

namespace App\Http\Controllers;

use App\Licensing\VerifiedLicenses;
use App\Models\User;
use App\Organisations\ProvisioningContext;
use App\Security\PrivilegedMfa;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Kampilo\Contracts\Licensing\DocumentFailure;
use Symfony\Component\HttpFoundation\Response;

final class TenantLicenseController extends Controller
{
    public function show(Request $request, string $organisation, VerifiedLicenses $licenses): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $props = [...$licenses->tenantListing($user, $organisation), 'mfaReady' => app(PrivilegedMfa::class)->verified($request, $user)];
        $request->attributes->set('kampilo.organisation', $props['organisation']);

        return $request->expectsJson() ? response()->json($props) : Inertia::render('organisations/onboarding', $props)->toResponse($request);
    }

    public function store(Request $request, string $organisation, VerifiedLicenses $licenses): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $licenses->tenantAuthority($user, $organisation);
        if (! app(PrivilegedMfa::class)->verified($request, $user)) {
            return $request->expectsJson() ? abort(403, 'recent_mfa_required') : redirect()->route('security.edit')->with('status', 'Stel MFA in en bevestig deze vóór de licentie-upload.');
        }
        abort_if(array_diff(array_keys($request->except('_token')), ['bundle']) !== [], 422, 'license_input_invalid');
        $input = $request->validate(['bundle' => ['required', 'string', 'max:65536']]);
        $proof = $request->session()->get(PrivilegedMfa::SESSION_KEY);
        abort_unless(is_array($proof) && is_string($proof['configuration'] ?? null) && is_int($proof['verified_at'] ?? null), 403);
        try {
            $result = $licenses->importForTenant(new ProvisioningContext($user->id, (string) Str::uuid7(), $proof['configuration'], $proof['verified_at']), $organisation, $input['bundle']);
        } catch (DocumentFailure $error) {
            throw ValidationException::withMessages(['bundle' => $error->reason]);
        }

        return $request->expectsJson() ? response()->json($result, $result['replayed'] ? 200 : 201) : redirect('/organisations/'.$organisation.'/onboarding')->with('status', 'Licentie gecontroleerd. Je vereniging is nu bruikbaar.');
    }
}

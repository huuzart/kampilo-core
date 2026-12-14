<?php

namespace App\Http\Controllers;

use App\Identity\AccountActivation;
use App\Models\User;
use App\Security\PasswordRequirements;
use App\Security\PrivilegedMfa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

final class WelcomeController extends Controller
{
    public function show(Request $request, string $activation, AccountActivation $service): Response
    {
        $token = $request->query('token');
        abort_unless(is_string($token) && strlen($token) <= 256, 404);
        $props = $service->preview($activation, $token, $request->user() instanceof User ? $request->user() : null);
        if ($props['accountMode'] === 'existing' && $request->user() === null) {
            $request->session()->put('url.intended', route('welcome.show', ['activation' => $activation, 'token' => $token]));
        }

        return $request->expectsJson() ? response()->json($props) : Inertia::render('auth/welcome', $props + ['passwordRequirements' => PasswordRequirements::labels()])->toResponse($request);
    }

    public function store(Request $request, string $activation, AccountActivation $service): Response
    {
        $actor = $request->user();
        $user = $service->accept($activation, $request->except('_token'), $actor instanceof User ? $actor : null);
        Auth::login($user);
        $request->session()->regenerate();
        // No MFA proof is fabricated by onboarding; normal framework enrollment follows.
        $request->session()->forget(PrivilegedMfa::SESSION_KEY);
        $id = DB::table('control_onboardings')->where('id', $activation)->value('organisation_id');

        return $request->expectsJson() ? response()->json(['organisation_id' => $id, 'identity_method' => 'controlled_invitation', 'email_verified' => $user->hasVerifiedEmail()]) : redirect('/organisations/'.$id.'/onboarding');
    }
}

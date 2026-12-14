<?php

namespace App\Http\Controllers;

use App\Identity\Access\EmployeeInvitations;
use App\Models\User;
use App\Security\PasswordRequirements;
use App\Security\PrivilegedMfa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

final class EmployeeActivationController extends Controller
{
    public function show(Request $r, string $activation, EmployeeInvitations $service): Response
    {
        $token = $r->query('token');
        abort_unless(is_string($token) && strlen($token) <= 256, 404);
        if ($r->user() === null && ! $r->expectsJson()) {
            $pending = DB::table('employee_activations')->where('id', $activation)->where('status', 'pending')->where('expires_at', '>', now())->first();
            $recipient = $pending === null ? null : User::query()->whereKey($pending->user_id)->first();
            if ($recipient !== null && $recipient->hasConfirmedIdentity()) {
                $r->session()->put('url.intended', $r->fullUrl());

                return redirect('/login');
            }
        }
        $props = $service->preview($activation, $token, $r->user() instanceof User ? $r->user() : null);
        $props += ['submitUrl' => $r->fullUrl(), 'invitationKind' => 'employee'];

        return $r->expectsJson() ? response()->json($props) : Inertia::render('auth/welcome', $props + ['passwordRequirements' => PasswordRequirements::labels()])->toResponse($r);
    }

    public function store(Request $r, string $activation, EmployeeInvitations $service): Response
    {
        $actor = $r->user();
        $user = $service->accept($activation, array_diff_key($r->request->all(), ['_token' => true]), $actor instanceof User ? $actor : null);
        Auth::login($user);
        $r->session()->regenerate();
        $r->session()->forget(PrivilegedMfa::SESSION_KEY);
        $org = DB::table('employee_activations')->where('id', $activation)->value('organisation_id');

        return $r->expectsJson() ? response()->json(['organisationId' => $org]) : redirect('/organisations/'.$org);
    }
}

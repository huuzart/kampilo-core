<?php

namespace App\Http\Controllers;

use App\Contacts\ContactInvitations;
use App\Models\User;
use App\Security\PasswordRequirements;
use App\Security\PrivilegedMfa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

final class ContactActivationController extends Controller
{
    public function show(Request $request, string $invitation, ContactInvitations $service): Response
    {
        $props = $service->preview($invitation, $request);
        if ($request->hasSession()) {
            $request->session()->put('url.intended', $request->fullUrl());
        }
        $props += ['submitUrl' => $request->fullUrl(), 'invitationKind' => 'contact'];

        return $request->expectsJson() ? response()->json($props) : Inertia::render('auth/welcome', $props + ['passwordRequirements' => PasswordRequirements::labels()])->toResponse($request);
    }

    public function store(Request $request, string $invitation, ContactInvitations $service): Response
    {
        $actor = $request->user();
        $user = $service->accept($invitation, $request, array_diff_key($request->request->all(), ['_token' => true]), $actor instanceof User ? $actor : null);
        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->forget(PrivilegedMfa::SESSION_KEY);
        $request->session()->forget('url.intended');
        $organisation = DB::table('contact_invitations')->where('id', $invitation)->value('organisation_id');

        return $request->expectsJson() ? response()->json(['organisationId' => $organisation]) : redirect('/organisations/'.$organisation);
    }
}

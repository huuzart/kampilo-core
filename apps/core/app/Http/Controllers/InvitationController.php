<?php

namespace App\Http\Controllers;

use App\Http\Middleware\VerifyInvitationLink;
use App\Identity\Invitations\InvitationService;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Kampilo\Contracts\ExecutionContext;
use Symfony\Component\HttpFoundation\Response;

final class InvitationController extends Controller
{
    public function index(Request $request, InvitationService $invitations): Response
    {
        $request->validate(['cursor' => ['nullable', 'uuid']]);
        $this->only($request, ['cursor']);
        $props = ['organisation' => $request->attributes->get('kampilo.organisation'), ...$invitations->listing($this->context($request), $request->string('cursor')->isEmpty() ? null : (string) $request->string('cursor'))];

        return $request->is('api/*') ? response()->json($props) : Inertia::render('invitations/index', $props)->toResponse($request);
    }

    public function store(Request $request, string $organisation, InvitationService $invitations): Response
    {
        $this->only($request, ['email', 'roleId', 'expiresInHours', 'idempotencyKey']);
        $input = $request->validate([
            'email' => ['required', 'string', 'email:rfc', 'max:254'],
            'roleId' => ['required', 'integer', 'min:1'],
            'expiresInHours' => ['required', 'integer', 'min:1', 'max:168'],
            'idempotencyKey' => ['required', 'uuid'],
        ]);
        $item = $invitations->issue($this->context($request), (string) $input['email'], (int) $input['roleId'], (int) $input['expiresInHours'], (string) $input['idempotencyKey']);

        return $request->is('api/*') ? response()->json(['data' => $item], 201) : redirect('/organisations/'.$organisation.'/invitations');
    }

    public function destroy(Request $request, string $organisation, string $invitation, InvitationService $invitations): Response
    {
        $this->only($request, []);
        $invitations->revoke($this->context($request), $invitation);

        return $request->is('api/*') ? response()->noContent() : redirect('/organisations/'.$organisation.'/invitations');
    }

    public function showAcceptance(Request $request, string $invitation, InvitationService $invitations): Response
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 404);
        $props = ['invitation' => $invitations->preview($actor, $invitation), 'acceptUrl' => '/invitations/'.$invitation.'/accept'];

        return $request->expectsJson() ? response()->json($props) : Inertia::render('invitations/accept', $props)->toResponse($request);
    }

    public function accept(Request $request, string $invitation, InvitationService $invitations): Response
    {
        $this->only($request, []);
        $actor = $request->user();
        abort_unless($actor instanceof User, 404);
        $organisationId = $invitations->accept($actor, $invitation, (string) Str::uuid());
        $request->session()->forget(VerifyInvitationLink::SESSION_PREFIX.$invitation);

        return $request->expectsJson() ? response()->json(['organisationId' => $organisationId]) : redirect('/organisations/'.$organisationId);
    }

    /** @param list<string> $fields */
    private function only(Request $request, array $fields): void
    {
        $allowed = $request->is('api/*') ? $fields : [...$fields, '_token'];
        if (count(array_diff(array_keys($request->all()), $allowed)) !== 0) {
            throw ValidationException::withMessages(['invitation' => 'De invoer bevat niet-toegestane velden.']);
        }
    }

    private function context(Request $request): ExecutionContext
    {
        $context = $request->attributes->get('kampilo.context');
        abort_unless($context instanceof ExecutionContext, 404);

        return $context;
    }
}

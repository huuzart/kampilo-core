<?php

namespace App\Http\Controllers;

use App\Domains\DomainRequests;
use App\Models\User;
use App\Security\PrivilegedMfa;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Kampilo\Contracts\ExecutionContext;
use Symfony\Component\HttpFoundation\Response;

final class DomainsController extends Controller
{
    private function context(Request $request): ExecutionContext
    {
        $context = $request->attributes->get('kampilo.context');
        abort_unless($context instanceof ExecutionContext, 404);

        return $context;
    }

    public function index(Request $request, DomainRequests $domains): Response
    {
        $props = ['organisation' => $request->attributes->get('kampilo.organisation'), 'domains' => $domains->listing($this->context($request)), 'canManage' => true, 'help' => ['verification' => 'De achtergrondtaak controleert het TXT-record. Daarna moeten hosting en HTTPS afzonderlijk worden gecontroleerd.', 'activation' => 'Het adres wordt pas actief na geverifieerde DNS, hosting en HTTPS.', 'control' => 'Control haalt de status afzonderlijk op; synchronisatie is hier nog niet bevestigd.']];

        if (! $request->is('api/*')) {
            $actor = $request->user();
            $props['mfaReady'] = $actor instanceof User && $request->hasSession() && app(PrivilegedMfa::class)->verified($request, $actor);
        }

        return $request->is('api/*') ? response()->json($props) : Inertia::render('organisations/domains', $props)->toResponse($request);
    }

    public function store(Request $request, string $organisation, DomainRequests $domains): Response
    {
        abort_if(array_diff(array_keys($request->all()), $request->is('api/*') ? ['hostname', 'idempotency_key'] : ['hostname', 'idempotency_key', '_token']) !== [], 422);
        $input = $request->validate(['hostname' => ['required', 'string', 'max:253'], 'idempotency_key' => ['required', 'uuid']]);
        $result = $domains->create($this->context($request), $input['hostname'], $input['idempotency_key'], $request);

        return $request->is('api/*') ? response()->json(['data' => $result], 201) : redirect('/organisations/'.$organisation.'/domains');
    }

    public function destroy(Request $request, string $organisation, string $domain, DomainRequests $domains): Response
    {
        abort_if(array_diff(array_keys($request->all()), $request->is('api/*') ? ['revision', 'idempotency_key'] : ['revision', 'idempotency_key', '_token']) !== [], 422);
        $input = $request->validate(['revision' => ['required', 'integer', 'min:1'], 'idempotency_key' => ['required', 'uuid']]);
        $result = $domains->withdraw($this->context($request), $domain, (int) $input['revision'], $input['idempotency_key'], $request);

        return $request->is('api/*') ? response()->json(['data' => $result]) : redirect('/organisations/'.$organisation.'/domains');
    }

    public function verify(Request $request, string $organisation, string $domain, DomainRequests $domains): Response
    {
        abort_if(array_diff(array_keys($request->all()), $request->is('api/*') ? ['revision', 'idempotency_key'] : ['revision', 'idempotency_key', '_token']) !== [], 422);
        $input = $request->validate(['revision' => ['required', 'integer', 'min:1'], 'idempotency_key' => ['required', 'uuid']]);
        $result = $domains->requestVerification($this->context($request), $domain, (int) $input['revision'], $input['idempotency_key'], $request);

        return $request->is('api/*') ? response()->json(['data' => $result], 202) : redirect('/organisations/'.$organisation.'/domains');
    }
}

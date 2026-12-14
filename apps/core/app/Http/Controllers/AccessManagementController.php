<?php

namespace App\Http\Controllers;

use App\Identity\Access\AccessManagement;
use App\Identity\Access\AccessMutationInput;
use App\Security\PermissionDecisions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Kampilo\Contracts\Authorization;
use Kampilo\Contracts\ExecutionContext;
use Symfony\Component\HttpFoundation\Response;

final class AccessManagementController extends Controller
{
    public function index(Request $r, string $organisation, AccessManagement $service): Response
    {
        $kind = $r->route('kind');
        if ($kind === 'employees' && ! $r->is('api/*')) {
            app(Authorization::class)->require($this->context($r), 'core', 'core.contacts.view');

            return redirect('/organisations/'.$organisation.'/contacts');
        }
        $queryKeys = ['cursor', 'search', 'status'];
        if ($kind === 'employees') {
            $queryKeys[] = 'includeAccount';
            $r->validate(['includeAccount' => ['sometimes', 'boolean']]);
        }
        if ($kind === 'groups' && $r->is('api/*')) {
            $queryKeys[] = 'includeCapacity';
            $queryKeys[] = 'includeRichText';
            $r->validate(['includeCapacity' => ['sometimes', 'boolean'], 'includeRichText' => ['sometimes', 'boolean']]);
        }
        abort_if(array_diff(array_keys($r->query()), $queryKeys) !== [], 422);
        $r->validate(['cursor' => ['nullable', 'uuid'], 'search' => ['nullable', 'string', 'max:100'], 'status' => ['nullable', 'in:invited,active,suspended,archived']]);
        $props = ['organisation' => $r->attributes->get('kampilo.organisation'), ...($kind === 'employees' ? $service->employees($this->context($r), $r->query('cursor'), $r->string('search')->toString(), $r->query('status'), ! $r->is('api/*') || $r->boolean('includeAccount')) : $service->groups($this->context($r), $r->is('api/*') && $r->boolean('includeRichText')))];

        if ($kind === 'groups' && $r->is('api/*') && ! $r->boolean('includeCapacity')) {
            unset($props['capacity']);
        }

        return $r->is('api/*') ? response()->json($props) : Inertia::render($kind.'/index', $props)->toResponse($r);
    }

    public function show(Request $r, string $organisation, string $resource, AccessManagement $service): Response
    {
        $kind = $r->route('kind');
        if ($kind === 'employees' && ! $r->is('api/*')) {
            app(Authorization::class)->require($this->context($r), 'core', 'core.contacts.view');
            $contact = DB::table('memberships as member')->join('contacts as contact', fn ($join) => $join->on('contact.organisation_id', '=', 'member.organisation_id')->on('contact.id', '=', 'member.contact_id'))
                ->where('member.organisation_id', $organisation)->where('member.public_id', $resource)->value('contact.public_id');
            abort_unless(is_string($contact), 404, 'legacy_contact_link_required');

            return redirect('/organisations/'.$organisation.'/contacts/'.$contact);
        }
        $allowed = $kind === 'employees' ? ['includeAccount'] : ['includeAssignmentEffects', 'includeRichText'];
        abort_if($r->request->all() !== [], 422);
        abort_if(array_diff(array_keys($r->query()), $allowed) !== [], 422);
        $r->validate(['includeAccount' => ['sometimes', 'boolean'], 'includeAssignmentEffects' => ['sometimes', 'boolean'], 'includeRichText' => ['sometimes', 'boolean']]);
        $includeAccount = ! $r->is('api/*') || $r->boolean('includeAccount');
        $props = ['organisation' => $r->attributes->get('kampilo.organisation'), ...($kind === 'employees' ? $service->employeeDetail($this->context($r), $resource, $includeAccount) : $service->groupDetail($this->context($r), $resource, ! $r->is('api/*') || $r->boolean('includeAssignmentEffects'), ! $r->is('api/*') || $r->boolean('includeRichText')))];
        $response = $r->is('api/*') ? response()->json($props) : Inertia::render($kind.'/show', $props)->toResponse($r);
        $response->headers->set('ETag', '"'.$props[$kind === 'employees' ? 'employee' : 'group']['version'].'"');

        return $response;
    }

    public function write(Request $r, string $organisation, AccessManagement $service): Response
    {
        $op = $r->route('operation');
        $input = AccessMutationInput::validate($op, $r->route('resource'), array_diff_key($r->all(), ! $r->is('api/*') ? ['_token' => true] : []));
        if ($r->is('api/*') && isset($input['version'])) {
            abort_unless($r->hasHeader('If-Match'), 428);
            abort_unless($r->header('If-Match') === '"'.$input['version'].'"', 412);
        }
        $result = $service->mutate($this->context($r), $op, $r->route('resource'), $input);
        $kind = str_starts_with($op, 'employees.') ? 'employees' : 'groups';

        return $r->is('api/*') ? response()->json(['data' => $result], str_ends_with($op, '.create') ? 201 : 200) : redirect('/organisations/'.$organisation.'/'.$kind.($op === 'groups.delete' ? '' : '/'.$result['id']));
    }

    public function destroy(Request $r, string $organisation, AccessManagement $service): Response
    {
        return $this->write($r, $organisation, $service);
    }

    public function ownPermissions(Request $r): Response
    {
        abort_unless($r->all() === [], 422);
        $data = app(PermissionDecisions::class)->listing($this->context($r));

        return response()->json(['data' => $data]);
    }

    private function context(Request $r): ExecutionContext
    {
        $c = $r->attributes->get('kampilo.context');
        abort_unless($c instanceof ExecutionContext, 404);

        return $c;
    }
}

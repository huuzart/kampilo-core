<?php

namespace App\Http\Controllers;

use App\Contacts\CatalogService;
use App\Contacts\ContactExtensions;
use App\Contacts\ContactService;
use App\Http\CatalogFormLocation;
use App\Models\User;
use App\Security\PrivilegedMfa;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Kampilo\Contracts\Authorization;
use Kampilo\Contracts\ExecutionContext;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class CatalogController extends Controller
{
    public function index(Request $request, CatalogService $service): Response
    {
        return $this->respond($request, 'contacts/catalog-index', ['organisation' => $request->attributes->get('kampilo.organisation'), ...$service->listing($this->context($request), $request->query(), overview: ! $request->is('api/*'))]);
    }

    public function lookup(Request $request, CatalogService $service): Response
    {
        return response()->json($service->listing($this->context($request), $request->query(), true))->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, string $organisation, string $resource, CatalogService $service): Response
    {
        abort_if(array_diff(array_keys($request->query()), ['section', 'address', 'returnTo', 'addressCursor', 'relationCursor']) !== [], 422);
        $request->validate(['section' => ['sometimes', 'in:overview,relations,addresses,access'], 'address' => ['sometimes', 'uuid'], 'returnTo' => ['sometimes', 'string', 'max:2048']]);
        $context = $this->context($request);
        $props = ['organisation' => $request->attributes->get('kampilo.organisation'), ...$service->detail($context, $resource, $request->only(['address', 'addressCursor', 'relationCursor']))];
        // Omit no sensitive prop: an explicit null clears earlier Inertia state after revocation.
        $props['accessData'] = null;
        $props['extensions'] = [];
        if ($props['contact']['archivedAt'] === null) {
            if ($props['contact']['kind'] === 'person' && app(Authorization::class)->allows($context, 'core', 'core.users.view')) {
                $access = app(ContactService::class)->detail($context, $resource, true);
                unset($access['contact']);
                $props['accessData'] = $access;
            }
            $props['extensions'] = app(ContactExtensions::class)->listing($context, $resource, $request->is('api/*'));
        }

        return $this->respond($request, 'contacts/catalog-show', $props);
    }

    // Separate HTTP action keeps PATCH and DELETE on the same URI distinct for Wayfinder.
    public function destroyAddress(Request $request, string $organisation, CatalogService $service): Response
    {
        return $this->write($request, $organisation, $service);
    }

    public function write(Request $request, string $organisation, CatalogService $service): Response
    {
        $operation = $request->route('operation');
        abort_unless(is_string($operation), 404);
        $input = array_diff_key($request->all(), $request->is('api/*') ? [] : ['_token' => true]);
        if ($request->is('api/*') && ! in_array($operation, ['create', 'related-create', 'address-create', 'relation-create'], true)) {
            abort_unless($request->hasHeader('If-Match'), 428);
            abort_unless($request->header('If-Match') === '"'.($input['version'] ?? '').'"', 412);
        }
        try {
            $nameOnly = $request->routeIs('catalog.*.create-name-only', 'catalog.*.update-name-only');
            $result = $service->mutate($this->context($request), $operation, $request->route('resource'), $request->route('child'), $input, $request, $nameOnly);
        } catch (ValidationException $error) {
            if (! $request->is('api/*')) {
                $error->redirectTo(app(CatalogFormLocation::class)->validation($request));
            }
            throw $error;
        } catch (HttpExceptionInterface $error) {
            if (! $request->is('api/*') && in_array($error->getStatusCode(), [409, 412], true)) {
                throw ValidationException::withMessages(['contact' => match ($error->getMessage()) {
                    'catalog_version_conflict' => 'Deze gegevens zijn intussen aangepast. Laad de nieuwste versie en controleer je wijziging.',
                    'contact_relation_exists', 'branch_parent_already_assigned' => 'Deze relatie bestaat al. Open de bestaande relatie om ze aan te passen.',
                    'contact_has_active_access' => 'Handel eerst de actieve toegang van dit contact af.',
                    'contact_has_pending_invitation' => 'Handel eerst de open uitnodiging van dit contact af.',
                    'primary_address_cannot_be_removed' => 'Kies eerst een ander primair adres.',
                    'active_branch_requires_parent' => 'Een actieve vestiging moet verbonden blijven met haar bedrijf.',
                    'branch_parent_change_required' => 'Wijzig het moederbedrijf via Bedrijf wijzigen. Een vestiging behoudt haar bedrijf.',
                    'company_has_active_branches' => 'Dit bedrijf heeft actieve vestigingen. Archiveer of verplaats die eerst.',
                    'contact_archived' => 'Dit contact is gearchiveerd. Herstel het voordat je het wijzigt.',
                    default => 'De wijziging kon niet worden uitgevoerd. Vernieuw de fiche en controleer de gegevens.',
                }])->redirectTo(app(CatalogFormLocation::class)->validation($request));
            }
            throw $error;
        }

        if ($request->is('api/*')) {
            return response()->json(['data' => $result], in_array($operation, ['create', 'related-create', 'address-create', 'relation-create'], true) ? 201 : 200);
        }

        if ($request->routeIs('catalog.web.create', 'catalog.web.create-name-only') && $request->expectsJson() && ! $request->hasHeader('X-Inertia')) {
            return response()->json(['id' => $result['id']], 201, ['Cache-Control' => 'private, no-store']);
        }

        return redirect(app(CatalogFormLocation::class)->saved($request, $organisation, $result['contactId'], $operation));
    }

    private function context(Request $request): ExecutionContext
    {
        $context = $request->attributes->get('kampilo.context');
        abort_unless($context instanceof ExecutionContext, 404);

        return $context;
    }

    /** @param array<string,mixed> $props */
    private function respond(Request $request, string $component, array $props): Response
    {
        if (! $request->is('api/*') && $request->user() instanceof User) {
            $props['catalogMfaUntil'] = app(PrivilegedMfa::class)->browserExpiry($request, $request->user());
        }
        $response = $request->is('api/*') ? response()->json($props) : Inertia::render($component, $props)->toResponse($request);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}

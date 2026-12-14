<?php

namespace App\Http\Controllers;

use App\Contacts\ContactService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Kampilo\Contracts\ExecutionContext;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class ContactsController extends Controller
{
    public function index(Request $request, ContactService $service): Response
    {
        abort_if(array_diff(array_keys($request->query()), ['search', 'cursor']) !== [], 422);
        $input = $request->validate(['search' => ['sometimes', 'string', 'max:100'], 'cursor' => ['nullable', 'uuid']]);

        return $this->respond($request, 'contacts/index', ['organisation' => $request->attributes->get('kampilo.organisation'), ...$service->listing($this->context($request), $input['search'] ?? '', $input['cursor'] ?? null)]);
    }

    public function show(Request $request, string $organisation, string $resource, ContactService $service): Response
    {
        abort_if($request->all() !== [], 422);
        $props = ['organisation' => $request->attributes->get('kampilo.organisation'), ...$service->detail($this->context($request), $resource, ! $request->is('api/*'))];
        $response = $this->respond($request, 'contacts/show', $props);
        $response->headers->set('ETag', '"'.$props['contact']['version'].'"');

        return $response;
    }

    public function write(Request $request, string $organisation, ContactService $service): Response
    {
        $operation = $request->route('operation');
        $input = array_diff_key($request->all(), ! $request->is('api/*') ? ['_token' => true] : []);
        if ($request->is('api/*') && $operation !== 'create') {
            abort_unless($request->hasHeader('If-Match'), 428);
            abort_unless($request->header('If-Match') === '"'.($input['version'] ?? '').'"', 412);
        }
        try {
            $result = $service->mutate($this->context($request), $operation, $request->route('resource'), $input, $request);
        } catch (HttpExceptionInterface $error) {
            if (! $request->is('api/*') && $error->getStatusCode() === 409 && $error->getMessage() === 'last_super_admin_protected') {
                return back()->withErrors(['superAdmin' => 'last_super_admin_protected']);
            }
            throw $error;
        }

        return $request->is('api/*') ? response()->json(['data' => $result], $operation === 'create' ? 201 : 200) : redirect($result['exitUrl'] ?? '/organisations/'.$organisation.'/contacts/'.$result['id']);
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
        return $request->is('api/*') ? response()->json($props) : Inertia::render($component, $props)->toResponse($request);
    }
}

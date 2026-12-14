<?php

namespace App\Http\Controllers;

use App\Apps\OrganisationProjectRoles;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Kampilo\Contracts\ExecutionContext;
use Kampilo\Contracts\ProjectApp;
use Kampilo\Contracts\ProjectAppRegistry;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class ProjectRoleDefinitionsController extends Controller
{
    public function __construct(private OrganisationProjectRoles $definitions, private ProjectAppRegistry $registry) {}

    public function index(Request $request, string $organisation, string $app): Response
    {
        $definition = $this->app($app);
        $context = $this->context($request);
        $query = $request->validate(['role' => ['nullable', 'string', 'regex:/\A[a-z0-9][a-z0-9_-]{0,99}\z/D']]);
        $catalogue = $this->definitions->catalogue($context, $definition);
        $selected = $query['role'] ?? null;
        abort_if($selected !== null && ! in_array($selected, array_column($catalogue['roles'], 'key'), true), 404);
        $data = ['app' => ['slug' => $definition->slug, 'name' => $definition->name], ...$catalogue, 'rights' => (object) $catalogue['rights'], 'selected' => $selected];

        if ($request->is('api/*')) {
            return response()->json($data);
        }

        return Inertia::render('project-role-definitions', $data + [
            'organisation' => $request->attributes->get('kampilo.organisation'),
            'base' => route('core-project-roles.web.index', compact('organisation', 'app'), false),
        ])->toResponse($request);
    }

    public function save(Request $request, string $organisation, string $app, ?string $role = null): Response
    {
        $input = $request->validate([
            'label' => ['required', 'string', 'max:120'],
            'actions' => ['present', 'array', 'list', 'max:100'],
            'actions.*' => ['required', 'string', 'max:100', 'distinct'],
            'version' => ['required', 'integer', 'min:0'],
        ]);
        $api = $request->is('api/*');
        try {
            $key = $this->definitions->save($this->context($request), $this->app($app), $role, $input['label'], $input['actions'], (int) $input['version'], $request);
        } catch (HttpExceptionInterface $error) {
            if ($api || $error->getStatusCode() !== 409) {
                throw $error;
            }

            return back()->withErrors(['version' => 'De rol is intussen gewijzigd. Vernieuw de pagina.']);
        }

        return $api ? response()->json(['key' => $key], $role === null ? 201 : 200) : redirect()->route('core-project-roles.web.index', [
            'organisation' => $organisation, 'app' => $app, 'role' => $key,
        ]);
    }

    public function setArchived(Request $request, string $organisation, string $app, string $role): Response
    {
        $input = $request->validate(['archived' => ['required', 'boolean'], 'version' => ['required', 'integer', 'min:0']]);
        $api = $request->is('api/*');
        $return = route('core-project-roles.web.index', compact('organisation', 'app', 'role'), false);
        try {
            $this->definitions->setArchived($this->context($request), $this->app($app), $role, (bool) $input['archived'], (int) $input['version'], $request);
        } catch (HttpExceptionInterface $error) {
            if ($api || $error->getStatusCode() !== 409) {
                throw $error;
            }
            $message = $error->getMessage() === 'project_role_in_use'
                ? 'Deze rol is nog toegewezen. Trek de toewijzingen in of kies daar een andere projectrol.'
                : 'De rol is intussen gewijzigd. Vernieuw de pagina.';

            return redirect($return, 303)->withErrors(['archived' => $message]);
        }

        return $api ? response()->noContent() : redirect($return, 303);
    }

    public function deleteArchived(Request $request, string $organisation, string $app, string $role): Response
    {
        $input = $request->validate(['confirmed' => ['accepted'], 'version' => ['required', 'integer', 'min:0']]);
        $api = $request->is('api/*');
        try {
            $this->definitions->deleteArchived($this->context($request), $this->app($app), $role, (int) $input['version'], $request);
        } catch (HttpExceptionInterface $error) {
            if ($api || $error->getStatusCode() !== 409) {
                throw $error;
            }
            $message = match ($error->getMessage()) {
                'project_role_archive_required' => 'Archiveer deze rol voordat je ze definitief wist.',
                'project_role_in_use' => 'Deze rol is nog toegewezen. Trek de toewijzingen in of kies daar een andere projectrol.',
                default => 'De rol is intussen gewijzigd. Vernieuw de pagina.',
            };
            $return = route('core-project-roles.web.index', compact('organisation', 'app', 'role'), false);

            return redirect($return, 303)->withErrors(['confirmed' => $message]);
        }

        return $api ? response()->noContent() : redirect()->route('core-project-roles.web.index', compact('organisation', 'app'));
    }

    private function app(string $slug): ProjectApp
    {
        $app = $this->registry->bySlug($slug);
        abort_if($app === null, 404);

        return $app;
    }

    private function context(Request $request): ExecutionContext
    {
        $context = $request->attributes->get('kampilo.context');
        abort_unless($context instanceof ExecutionContext, 404);

        return $context;
    }
}

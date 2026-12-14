<?php

namespace App\Http;

use App\Models\User;
use App\Security\PrivilegedMfa;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class ProjectRoleConfirmation
{
    private const DRAFTS = 'core.project_role_drafts';

    public function challenge(Request $request, User $actor, string $organisation): RedirectResponse
    {
        $route = ['organisation' => $organisation, 'app' => $request->route('app')];
        $operation = 'definition';
        if ($request->routeIs('project-roles.web.update')) {
            $operation = 'assignment';
            $input = $request->validate([
                'kind' => ['required', 'in:user,group'],
                'subject' => ['required', 'uuid'],
                'role' => ['present', 'nullable', 'string', 'max:100'],
                'version' => ['required', 'integer', 'min:0'],
            ]);
            $return = route('project-roles.web.configuration', $route + [
                'project' => $request->route('project'), 'kind' => $input['kind'], 'subject' => $input['subject'],
            ], false);
            $draft = ['role' => $input['role'], 'version' => (int) $input['version']];
        } elseif ($request->routeIs('core-project-roles.web.archive')) {
            $operation = 'archive';
            $input = $request->validate(['archived' => ['required', 'boolean'], 'version' => ['required', 'integer', 'min:0']]);
            $return = route('core-project-roles.web.index', $route + ['role' => $request->route('role')], false);
            $draft = ['archived' => (bool) $input['archived'], 'version' => (int) $input['version']];
        } elseif ($request->routeIs('core-project-roles.web.delete')) {
            $operation = 'delete';
            $input = $request->validate(['confirmed' => ['accepted'], 'version' => ['required', 'integer', 'min:0']]);
            $return = route('core-project-roles.web.index', $route + ['role' => $request->route('role')], false);
            $draft = ['version' => (int) $input['version']];
        } else {
            $input = $request->validate([
                'label' => ['required', 'string', 'max:120'],
                'actions' => ['present', 'array', 'list', 'max:100'],
                'actions.*' => ['required', 'string', 'max:100', 'distinct'],
                'version' => ['required', 'integer', 'min:0'],
            ]);
            $return = route('core-project-roles.web.index', $route + ['role' => $request->route('role')], false);
            $draft = ['label' => $input['label'], 'actions' => $input['actions'], 'version' => (int) $input['version']];
        }

        $drafts = $request->session()->get(self::DRAFTS, []);
        $key = $this->key($actor, $return);
        unset($drafts[$key]);
        $drafts[$key] = ['expires' => now()->addMinutes(15)->timestamp, 'operation' => $operation, 'input' => $draft];
        $request->session()->put(self::DRAFTS, array_slice($drafts, -8, preserve_keys: true));

        return redirect(route('core.mfa.show', ['return_to' => $return], false), 303);
    }

    /** @return array{operation: string, input: array<string, mixed>, verified: bool}|null */
    public function resume(Request $request): ?array
    {
        $actor = $request->user();
        $path = $request->getRequestUri();
        if (! $actor instanceof User || self::allowed($path) === null) {
            return null;
        }

        $draft = $request->session()->pull(self::DRAFTS.'.'.$this->key($actor, $path));
        if (! is_array($draft) || now()->timestamp >= $draft['expires']) {
            return null;
        }

        $operation = $draft['operation'] ?? ($request->routeIs('project-roles.web.configuration') ? 'assignment' : 'definition');

        return ['operation' => $operation, 'input' => $draft['input'], 'verified' => app(PrivilegedMfa::class)->verified($request, $actor)];
    }

    public static function allowed(mixed $path): ?string
    {
        $uuid = '[a-fA-F0-9]{8}(?:-[a-fA-F0-9]{4}){3}-[a-fA-F0-9]{12}';
        $app = '[a-z][a-z0-9-]*';
        $editor = 'settings/project-roles/'.$app.'(?:\?role=[a-z0-9][a-z0-9_-]{0,99})?';
        $assignment = $app.'/configuration/project-roles/'.$uuid.'\?kind=(?:user|group)&subject='.$uuid;

        return is_string($path) && strlen($path) <= 512
            && preg_match('~\A/organisations/'.$uuid.'/(?:'.$editor.'|'.$assignment.')\z~D', $path) === 1 ? $path : null;
    }

    private function key(User $actor, string $path): string
    {
        return hash('sha256', $actor->id.'|'.$path);
    }
}

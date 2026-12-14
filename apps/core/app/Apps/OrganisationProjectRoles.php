<?php

namespace App\Apps;

use App\Security\CentralPermissionRegistry;
use App\Security\PrivilegedMfa;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Kampilo\Contracts\Authorization;
use Kampilo\Contracts\ExecutionContext;
use Kampilo\Contracts\MutationRecorder;
use Kampilo\Contracts\ProjectApp;
use Kampilo\Contracts\ProjectAppAccess;
use Kampilo\Contracts\ProjectRoleAssignments;
use Kampilo\Contracts\ProjectRoleDefinitions;
use stdClass;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class OrganisationProjectRoles implements ProjectRoleDefinitions
{
    public function __construct(
        private Authorization $authorization,
        private ProjectAppAccess $access,
        private CentralPermissionRegistry $permissions,
        private PrivilegedMfa $mfa,
        private MutationRecorder $audit,
    ) {}

    public function roles(ExecutionContext $context, ProjectApp $app): array
    {
        return $this->projectDefinitions($app, $this->stored($context, $app));
    }

    public function labels(ExecutionContext $context, ProjectApp $app): array
    {
        return array_map(fn (array $role): string => $role['label'], $this->projectDefinitions($app, $this->stored($context, $app), includeArchived: true));
    }

    public function retainPreset(ExecutionContext $context, ProjectApp $app, string $key): void
    {
        if ($this->query($context, $app)->where('role_key', $key)->exists()) {
            return;
        }

        $preset = $app->roles[$key] ?? null;
        abort_if($preset === null, 404);
        $this->query($context, $app)->insert([
            'organisation_id' => $context->organisationId, 'app_id' => $app->id, 'role_key' => $key, 'public_id' => (string) Str::uuid7(),
            'name' => $preset['label'], 'permissions' => json_encode(array_keys($preset['actions']), JSON_THROW_ON_ERROR),
            'version' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function managementUrl(ExecutionContext $context, ProjectApp $app): ?string
    {
        try {
            $this->requireManager($context, $app);
        } catch (HttpExceptionInterface $error) {
            if (! in_array($error->getStatusCode(), [403, 404], true)) {
                throw $error;
            }

            return null;
        }

        return route('core-project-roles.web.index', ['organisation' => $context->organisationId, 'app' => $app->slug], false);
    }

    /**
     * @return array{rights:array<string,string>,roles:list<array{key:string,label:string,actions:list<string>,version:int,proposal:bool,archived:bool}>}
     */
    public function catalogue(ExecutionContext $context, ProjectApp $app): array
    {
        $this->requireManager($context, $app);
        $stored = $this->stored($context, $app);
        $roles = [];
        foreach ($this->projectDefinitions($app, $stored, includeArchived: true) as $key => $role) {
            $roles[] = [
                'key' => $key, 'label' => $role['label'], 'actions' => array_keys($role['actions']),
                'version' => (int) ($stored->get($key)->version ?? 0), 'proposal' => ! $stored->has($key),
                'archived' => ($stored->get($key)->archived_at ?? null) !== null,
            ];
        }

        return ['rights' => $this->editableRights($context, $app), 'roles' => $roles];
    }

    /** @param list<string> $actions */
    public function save(ExecutionContext $context, ProjectApp $app, ?string $key, string $label, array $actions, int $version, Request $request): string
    {
        $this->requireManager($context, $app);
        $label = trim($label);
        if ($label === '') {
            throw ValidationException::withMessages(['label' => 'Vul een naam in voor deze rol.']);
        }

        return DB::transaction(function () use ($context, $app, $key, $label, $actions, $version, $request): string {
            abort_unless(DB::table('organisations')->where('id', $context->organisationId)->where('status', 'active')->lockForUpdate()->first() !== null, 404);
            $this->requireManager($context, $app);
            $this->mfa->requireCurrent($context, $request);
            $stored = $this->stored($context, $app);
            $roles = $this->projectDefinitions($app, $stored);
            abort_if($key !== null && ($stored->get($key)->removed_at ?? null) !== null, 404);
            abort_if($key !== null && ($stored->get($key)->archived_at ?? null) !== null, 409, 'project_role_archived');
            abort_if($key !== null && ! isset($roles[$key]), 404);
            abort_unless($version === (int) ($stored->get($key ?? '')->version ?? 0), 409, 'project_role_definition_version_conflict');

            $before = $key === null ? [] : array_keys($roles[$key]['actions']);
            $editable = $this->editableRights($context, $app);
            foreach (array_diff($actions, $before) as $permission) {
                abort_unless(isset($editable[$permission]), 403, 'project_role_definition_permission_forbidden');
            }
            foreach (array_diff($before, $actions) as $permission) {
                abort_unless(isset($editable[$permission]), 403, 'project_role_definition_permission_forbidden');
            }
            foreach ($roles as $other => $role) {
                if ($other !== $key && mb_strtolower($role['label']) === mb_strtolower($label)) {
                    throw ValidationException::withMessages(['label' => 'Binnen deze app bestaat al een rol met die naam.']);
                }
            }

            sort($actions, SORT_STRING);
            sort($before, SORT_STRING);
            if ($key !== null && $label === $roles[$key]['label'] && $before === $actions) {
                return $key;
            }

            $id = $key ?? (string) Str::uuid7();
            $current = $stored->get($id);
            $publicId = $current->public_id ?? ($key === null ? $id : (string) Str::uuid7());
            $encoded = json_encode($actions, JSON_THROW_ON_ERROR);
            $this->query($context, $app)->updateOrInsert(['organisation_id' => $context->organisationId, 'app_id' => $app->id, 'role_key' => $id],
                ['public_id' => $publicId, 'name' => $label, 'permissions' => $encoded, 'version' => $version + 1, 'updated_at' => now(), 'created_at' => $current->created_at ?? now()]);
            $this->audit->record($context, 'core.project_role_definition.saved', $publicId, $version + 1, ['name', 'permissions']);

            return $id;
        }, 3);
    }

    public function setArchived(ExecutionContext $context, ProjectApp $app, string $key, bool $archived, int $version, Request $request): void
    {
        $this->requireManager($context, $app);
        DB::transaction(function () use ($context, $app, $key, $archived, $version, $request): void {
            abort_unless(DB::table('organisations')->where('id', $context->organisationId)->where('status', 'active')->lockForUpdate()->first() !== null, 404);
            $this->requireManager($context, $app);
            $this->mfa->requireCurrent($context, $request);
            $stored = $this->stored($context, $app);
            $current = $stored->get($key);
            $preset = $app->roles[$key] ?? null;
            abort_if(($current === null && $preset === null) || ($current->removed_at ?? null) !== null, 404);
            abort_unless($version === (int) ($current->version ?? 0), 409, 'project_role_definition_version_conflict');
            if ($archived === (($current->archived_at ?? null) !== null)) {
                return;
            }

            if ($archived) {
                abort_if(app(ProjectRoleAssignments::class)->hasEnabledAssignments($context, $app, $key), 409, 'project_role_in_use');
            } elseif ($current !== null) {
                foreach ($this->projectDefinitions($app, $stored) as $role) {
                    if (mb_strtolower($role['label']) === mb_strtolower($current->name)) {
                        throw ValidationException::withMessages(['archived' => 'Er is al een actieve rol met deze naam. Hernoem die rol voor je deze herstelt.']);
                    }
                }
            }

            $id = $current->public_id ?? (string) Str::uuid7();
            $this->query($context, $app)->updateOrInsert(['organisation_id' => $context->organisationId, 'app_id' => $app->id, 'role_key' => $key], [
                'public_id' => $id,
                'name' => $current->name ?? $preset['label'],
                'permissions' => $current->permissions ?? json_encode(array_keys($preset['actions']), JSON_THROW_ON_ERROR),
                'archived_at' => $archived ? now() : null,
                'version' => $version + 1,
                'updated_at' => now(),
                'created_at' => $current->created_at ?? now(),
            ]);
            $this->audit->record($context, $archived ? 'core.project_role_definition.archived' : 'core.project_role_definition.restored', $id, $version + 1, ['archived_at']);
        }, 3);
    }

    public function deleteArchived(ExecutionContext $context, ProjectApp $app, string $key, int $version, Request $request): void
    {
        $this->requireManager($context, $app);
        DB::transaction(function () use ($context, $app, $key, $version, $request): void {
            abort_unless(DB::table('organisations')->where('id', $context->organisationId)->where('status', 'active')->lockForUpdate()->first() !== null, 404);
            $this->requireManager($context, $app);
            $this->mfa->requireCurrent($context, $request);
            $query = $this->query($context, $app)->where('role_key', $key);
            $current = $query->first();
            abort_if($current === null || $current->removed_at !== null, 404);
            abort_unless($version === (int) $current->version, 409, 'project_role_definition_version_conflict');
            abort_if($current->archived_at === null, 409, 'project_role_archive_required');
            abort_if(app(ProjectRoleAssignments::class)->hasEnabledAssignments($context, $app, $key), 409, 'project_role_in_use');

            if (isset($app->roles[$key])) {
                // Keep only the marker needed to suppress the app's original proposal.
                $query->update(['name' => '', 'permissions' => '[]', 'removed_at' => now(), 'version' => $version + 1, 'updated_at' => now()]);
            } else {
                $query->delete();
            }
            $this->audit->record($context, 'core.project_role_definition.deleted', $current->public_id, $version + 1, ['definition']);
        }, 3);
    }

    private function requireManager(ExecutionContext $context, ProjectApp $app): void
    {
        $this->authorization->require($context, 'core', 'core.permissions.manage');
        $this->authorization->require($context, $app->id, $app->manageRoles);
        $this->authorization->require($context, $app->id, $app->delegateAll);
        $this->access->enter($context, $app, $app->open);
    }

    /** @return array<string,string> */
    private function editableRights(ExecutionContext $context, ProjectApp $app): array
    {
        return array_filter($app->rolePermissions(), function (string $permission) use ($context, $app): bool {
            $definition = $this->permissions->definition($permission);
            if ($definition === null || $definition->app_key !== $app->id || $definition->status !== 'active') {
                return false;
            }
            try {
                $this->access->enter($context, $app, $permission);

                return true;
            } catch (HttpExceptionInterface $error) {
                if (! in_array($error->getStatusCode(), [403, 404], true)) {
                    throw $error;
                }

                return false;
            }
        }, ARRAY_FILTER_USE_KEY);
    }

    /** @param Collection<string,stdClass> $stored
     * @return array<string,array{label:string,actions:array<string,string>}>
     */
    private function projectDefinitions(ProjectApp $app, Collection $stored, bool $includeArchived = false): array
    {
        $roles = $app->roles;
        foreach ($stored as $key => $row) {
            if ($row->removed_at !== null || (! $includeArchived && $row->archived_at !== null)) {
                unset($roles[$key]);

                continue;
            }
            $permissions = json_decode((string) $row->permissions, true, 16, JSON_THROW_ON_ERROR);
            $rights = is_array($permissions) ? array_filter($permissions, is_string(...)) : [];
            $roles[$key] = ['label' => (string) $row->name, 'actions' => array_intersect_key($app->rolePermissions(), array_fill_keys($rights, true))];
        }

        return $roles;
    }

    /** @return Collection<string,stdClass> */
    private function stored(ExecutionContext $context, ProjectApp $app): Collection
    {
        return $this->query($context, $app)->orderBy('role_key')->get()->keyBy(fn (stdClass $row): string => (string) $row->role_key);
    }

    private function query(ExecutionContext $context, ProjectApp $app): Builder
    {
        return DB::table('project_role_definitions')->where('organisation_id', $context->organisationId)->where('app_id', $app->id);
    }
}

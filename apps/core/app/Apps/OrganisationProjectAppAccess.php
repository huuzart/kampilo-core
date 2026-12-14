<?php

namespace App\Apps;

use App\Identity\Access\AccessManagement;
use App\Security\AccessPolicy;
use App\Security\CentralPermissionRegistry;
use App\Security\CurrentAuthorization;
use App\Security\GroupPermissions;
use App\Security\PrivilegedMfa;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Kampilo\Contracts\Authorization;
use Kampilo\Contracts\ExecutionContext;
use Kampilo\Contracts\MutationRecorder;
use Kampilo\Contracts\ProjectActor;
use Kampilo\Contracts\ProjectApp;
use Kampilo\Contracts\ProjectAppAccess;
use Kampilo\Contracts\ProjectAppRegistry;
use stdClass;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class OrganisationProjectAppAccess implements ProjectAppAccess
{
    public const MANAGE = 'core.permissions.manage';

    public function __construct(
        private ProjectAppRegistry $registry,
        private InstalledApps $installed,
        private AccessPolicy $entitlements,
        private Authorization $authorization,
        private MutationRecorder $audit,
    ) {}

    public function enter(ExecutionContext $context, ProjectApp $app, string $permission): ProjectActor
    {
        abort_unless($this->registry->get($app->id) === $app, 404);

        return app(CurrentAuthorization::class)->forProjectApp($context, $app->id, $permission);
    }

    /** Access for the current actor, with tenant identity already verified by CurrentAuthorization. */
    public function principal(ExecutionContext $context, string $appId): ProjectActor
    {
        $member = DB::table('memberships')->where('organisation_id', $context->organisationId)
            ->where('user_id', $context->actorId)->where('status', 'active')->first(['id', 'public_id']);
        abort_unless($member !== null && is_string($member->public_id), 403);
        $groups = array_values($this->grantQuery($context->organisationId, $appId)->where('subject_kind', 'group')
            ->whereIn('subject_id', $this->groups($context->organisationId, (int) $member->id))->where('enabled', true)->pluck('subject_id')->all());
        abort_unless($groups !== [] || $this->hasGrant($context->organisationId, $appId, 'user', $member->public_id), 403, 'central_app_access_required');

        return new ProjectActor($member->public_id, $groups);
    }

    public function allowsOpen(ExecutionContext $context, ProjectApp $app): bool
    {
        try {
            $this->enter($context, $app, $app->open);

            return true;
        } catch (HttpExceptionInterface) {
            return false;
        }
    }

    /** @return array{items:list<array{id:string,kind:string,label:string}>,next:?string} */
    public function candidates(ExecutionContext $context, ProjectApp $app, string $kind, ?string $after = null): array
    {
        $this->authorization->require($context, $app->id, $app->manageRoles);

        return $this->selectSubjects($context->organisationId, $app->id, $kind, $after, admittedOnly: true);
    }

    public function eligible(string $organisationId, string $appId, string $kind, string $id): bool
    {
        if ($kind === 'group') {
            return $this->subject($organisationId, $kind, $id) !== null && $this->hasGrant($organisationId, $appId, $kind, $id);
        }
        $member = $this->subjects($organisationId, $kind, activeOnly: true)->where('s.public_id', $id)->select('s.id')->first();
        if ($member === null) {
            return false;
        }

        return $this->hasGrant($organisationId, $appId, 'user', $id)
            || $this->grantQuery($organisationId, $appId)->where('subject_kind', 'group')
                ->whereIn('subject_id', $this->groups($organisationId, (int) $member->id))->where('enabled', true)->exists();
    }

    /** @return array{id:string,kind:string,label:string}|null */
    public function subject(string $organisationId, string $kind, string $id): ?array
    {
        $row = $this->subjects($organisationId, $kind, activeOnly: true)->where('s.public_id', $id)->first();

        return $row === null ? null : $this->card($row, $kind);
    }

    public function hasManagedApps(): bool
    {
        return array_any($this->installed->all(), fn (InstalledApp $app): bool => $this->manages($app));
    }

    private function manages(InstalledApp $app): bool
    {
        return $app->directAccess || $this->registry->get($app->id) !== null;
    }

    public function hasOpeningGrant(ExecutionContext $context, string $appId, string $permission): bool
    {
        $app = $this->installed->get($appId);
        if ($app === null || ! $app->directAccess || $app->navigationPermission !== $permission) {
            return false;
        }
        $member = DB::table('memberships')->where('organisation_id', $context->organisationId)
            ->where('user_id', $context->actorId)->where('status', 'active')->first(['id', 'public_id']);

        return $member !== null && is_string($member->public_id)
            && app(GroupPermissions::class)->explain($context->organisationId, (int) $member->id, $permission)['reason'] !== 'explicit_deny'
            && $this->eligible($context->organisationId, $appId, 'user', $member->public_id);
    }

    /** @return array{permission:string,label:?string,projectRoles:?string} */
    public function openingRequirements(ExecutionContext $context, string $appId): array
    {
        $app = $this->installed->get($appId);
        abort_unless($app !== null && $this->manages($app), 404);
        $projectApp = $this->registry->get($appId);
        $permission = $projectApp->open ?? $app->navigationPermission;
        $definition = app(CentralPermissionRegistry::class)->definition($permission);

        return [
            'permission' => $permission,
            'label' => $definition?->status === 'active' ? (string) $definition->label : null,
            'projectRoles' => $projectApp === null ? null : route('project-roles.web.projects', ['organisation' => $context->organisationId, 'app' => $projectApp->slug], false),
        ];
    }

    public function openingStatus(ExecutionContext $context, string $appId, string $subject, string $permission): string
    {
        $member = DB::table('memberships')->where('organisation_id', $context->organisationId)
            ->where('public_id', $subject)->where('status', 'active')->first(['id', 'user_id']);
        if ($member === null) {
            return 'inactive';
        }
        if (! $this->available($context->organisationId, $appId)) {
            return 'unavailable';
        }
        if (app(CentralPermissionRegistry::class)->definition($permission)?->status !== 'active') {
            return 'unregistered';
        }
        if (app(GroupPermissions::class)->explain($context->organisationId, (int) $member->id, $permission)['reason'] === 'explicit_deny') {
            return 'denied';
        }
        $target = new ExecutionContext((int) $member->user_id, $context->organisationId, $context->requestId);
        $projectApp = $this->registry->get($appId);
        $allowed = $projectApp === null ? $this->authorization->allows($target, $appId, $permission) : $this->allowsOpen($target, $projectApp);

        return $allowed ? 'allowed' : 'missing';
    }

    /** @return array{apps:list<array{id:string,name:string,available:bool}>,items:list<array{id:string,kind:string,label:string,enabled:bool,version:int}>,next:?string} */
    public function settings(ExecutionContext $context, ?string $appId, string $kind, ?string $after, ?string $focusedSubject = null): array
    {
        $this->authorization->require($context, 'core', self::MANAGE);
        $apps = [];
        foreach ($this->installed->all() as $app) {
            if ($this->manages($app)) {
                $apps[] = ['id' => $app->id, 'name' => $app->displayName(), 'available' => $this->available($context->organisationId, $app->id)];
            }
        }
        if ($appId === null) {
            return ['apps' => $apps, 'items' => [], 'next' => null];
        }
        $app = $this->installed->get($appId);
        abort_unless($app !== null && $this->manages($app), 404);
        if ($focusedSubject === null) {
            $selection = $this->selectSubjects($context->organisationId, $appId, $kind, $after, admittedOnly: false);
        } else {
            $row = $this->subjects($context->organisationId, $kind, activeOnly: false)->where('s.public_id', $focusedSubject)->first();
            $selection = ['items' => $row === null ? [] : [$this->card($row, $kind)], 'next' => null];
        }
        $states = $this->grantQuery($context->organisationId, $appId)->where('subject_kind', $kind)->whereIn('subject_id', array_column($selection['items'], 'id'))->get()->keyBy('subject_id');
        $items = [];
        foreach ($selection['items'] as $item) {
            $state = $states->get($item['id']);
            $items[] = $item + ['enabled' => (bool) ($state->enabled ?? false), 'version' => (int) ($state->version ?? 0)];
        }

        return ['apps' => $apps, 'items' => $items, 'next' => $selection['next']];
    }

    public function set(ExecutionContext $context, string $appId, string $kind, string $id, bool $enabled, int $version, ?Request $request = null): void
    {
        $this->authorization->require($context, 'core', self::MANAGE);
        $app = $this->installed->get($appId);
        abort_unless($app !== null && $this->manages($app), 404);
        DB::transaction(function () use ($context, $app, $appId, $kind, $id, $enabled, $version, $request): void {
            DB::table('organisations')->where('id', $context->organisationId)->lockForUpdate()->first();
            $this->authorization->require($context, 'core', self::MANAGE);
            if ($request !== null) {
                app(PrivilegedMfa::class)->requireCurrent($context, $request);
            }
            if ($enabled && $app->directAccess) {
                app(AccessManagement::class)->requireDelegablePermission($context, $app->navigationPermission);
            }
            $query = $this->grantQuery($context->organisationId, $appId)->where('subject_kind', $kind)->where('subject_id', $id);
            $current = $query->first();
            abort_unless($version === (int) ($current->version ?? 0), 409, 'app_access_version_conflict');
            if ($enabled) {
                abort_unless($this->available($context->organisationId, $appId), 403);
                abort_unless($this->subject($context->organisationId, $kind, $id) !== null, 404);
            }
            if ($enabled === (bool) ($current->enabled ?? false)) {
                return;
            }
            $publicId = $current->public_id ?? (string) Str::uuid7();
            $values = ['enabled' => $enabled, 'version' => $version + 1, 'updated_at' => now()];
            if ($current === null) {
                $query->insert($values + ['public_id' => $publicId, 'organisation_id' => $context->organisationId, 'app_id' => $appId, 'subject_kind' => $kind, 'subject_id' => $id, 'created_at' => now()]);
            } else {
                $query->update($values);
            }
            $this->audit->record($context, 'core.apps.access_changed', $publicId, $version + 1, ['enabled']);
        });
    }

    private function available(string $organisationId, string $appId): bool
    {
        return $this->installed->has($appId)
            && DB::table('organisation_apps')->where('organisation_id', $organisationId)->where('app_id', $appId)->where('enabled', true)->exists()
            && $this->entitlements->allows($organisationId, $appId)
            && $this->installed->dependenciesAvailable($organisationId, $appId);
    }

    /** @return list<string> */
    private function groups(string $organisationId, int $membershipId): array
    {
        return array_values(DB::table('membership_roles as mr')->join('organisation_roles as r', fn ($j) => $j
            ->on('r.organisation_id', '=', 'mr.organisation_id')->on('r.id', '=', 'mr.role_id'))
            ->where('mr.organisation_id', $organisationId)->where('mr.membership_id', $membershipId)
            ->where('r.status', 'active')->whereNotNull('r.public_id')->pluck('r.public_id')->all());
    }

    private function hasGrant(string $organisationId, string $appId, string $kind, string $id): bool
    {
        return $this->grantQuery($organisationId, $appId)->where('subject_kind', $kind)->where('subject_id', $id)->where('enabled', true)->exists();
    }

    private function grantQuery(string $organisationId, string $appId): Builder
    {
        return DB::table('organisation_app_access')->where('organisation_id', $organisationId)->where('app_id', $appId);
    }

    /** @return array{items:list<array{id:string,kind:string,label:string}>,next:?string} */
    private function selectSubjects(string $organisationId, string $appId, string $kind, ?string $after, bool $admittedOnly): array
    {
        $query = $this->subjects($organisationId, $kind, $admittedOnly);
        if ($after !== null) {
            $query->where('s.public_id', '>', $after);
        }
        if ($admittedOnly) {
            $query->where(function (Builder $allowed) use ($organisationId, $appId, $kind): void {
                $direct = $this->grantQuery($organisationId, $appId)->selectRaw('1')->where('enabled', true)
                    ->where('subject_kind', $kind)->whereColumn('subject_id', 's.public_id');
                $allowed->whereExists($direct);
                if ($kind === 'user') {
                    $allowed->orWhereExists(DB::table('membership_roles as mr')->selectRaw('1')
                        ->join('organisation_roles as r', fn ($j) => $j->on('r.organisation_id', '=', 'mr.organisation_id')->on('r.id', '=', 'mr.role_id'))
                        ->join('organisation_app_access as grant', fn ($j) => $j->on('grant.organisation_id', '=', 'r.organisation_id')->on('grant.subject_id', '=', 'r.public_id'))
                        ->where('mr.organisation_id', $organisationId)->whereColumn('mr.membership_id', 's.id')->where('r.status', 'active')
                        ->where('grant.app_id', $appId)->where('grant.subject_kind', 'group')->where('grant.enabled', true));
                }
            });
        }
        $rows = $query->orderBy('s.public_id')->limit(51)->get();

        return [
            'items' => array_values($rows->take(50)->map(fn (stdClass $row): array => $this->card($row, $kind))->all()),
            'next' => $rows->count() > 50 ? $rows[49]->public_id : null,
        ];
    }

    private function subjects(string $organisationId, string $kind, bool $activeOnly): Builder
    {
        abort_unless(in_array($kind, ['user', 'group'], true), 422);
        if ($kind === 'group') {
            return DB::table('organisation_roles as s')->where('s.organisation_id', $organisationId)->whereNotNull('s.public_id')
                ->when($activeOnly, fn (Builder $query) => $query->where('s.status', 'active'))->select(['s.public_id', 's.name']);
        }

        return DB::table('memberships as s')->leftJoin('contacts as c', fn ($j) => $j->on('c.organisation_id', '=', 's.organisation_id')->on('c.id', '=', 's.contact_id'))
            ->where('s.organisation_id', $organisationId)->whereNotNull('s.public_id')
            ->when($activeOnly, fn (Builder $query) => $query->where('s.status', 'active')->where(fn (Builder $q) => $q
                ->whereNull('s.contact_id')->orWhereExists(DB::table('contact_profiles as cp')->selectRaw('1')->whereColumn('cp.contact_id', 's.contact_id')
                ->whereColumn('cp.organisation_id', 's.organisation_id')->where('cp.kind', 'person')->whereNull('cp.archived_at'))))
            ->select(['s.public_id', 's.first_name', 's.last_name', 'c.first_name as contact_first', 'c.last_name as contact_last']);
    }

    /** @return array{id:string,kind:string,label:string} */
    private function card(stdClass $row, string $kind): array
    {
        $label = $kind === 'group' ? (string) $row->name : trim(($row->contact_first ?? $row->first_name ?? '').' '.($row->contact_last ?? $row->last_name ?? ''));

        return ['id' => $row->public_id, 'kind' => $kind, 'label' => $label !== '' ? $label : 'Gebruiker '.$row->public_id];
    }
}

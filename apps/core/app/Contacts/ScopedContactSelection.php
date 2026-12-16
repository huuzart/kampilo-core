<?php

namespace App\Contacts;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Kampilo\Contracts\Authorization;
use Kampilo\Contracts\ContactRef;
use Kampilo\Contracts\ContactSelection;
use Kampilo\Contracts\ExecutionContext;
use stdClass;

final class ScopedContactSelection implements ContactSelection
{
    public function __construct(private Authorization $authorization) {}

    public function people(ExecutionContext $context, array $ids): array
    {
        $people = [];
        foreach (array_chunk(array_unique($ids), 250) as $chunk) {
            foreach ($this->personQuery($context)->whereIn('c.public_id', $chunk)->get() as $row) {
                $people[$row->public_id] = $this->reference($context, $row);
            }
        }

        return $people;
    }

    public function matches(ExecutionContext $context, string $name): array
    {
        $this->authorization->require($context, 'core', 'core.contacts.lookup');
        $fullName = DB::connection()->getDriverName() === 'sqlite'
            ? "coalesce(c.first_name, '') || ' ' || coalesce(c.last_name, '')"
            : "concat(coalesce(c.first_name, ''), ' ', coalesce(c.last_name, ''))";
        $rows = $this->personQuery($context)->whereRaw("lower(trim($fullName)) = ?", [mb_strtolower(trim($name))])
            ->orderBy('c.public_id')->limit(26)->get();

        return array_values($rows->map(fn (stdClass $row): ContactRef => $this->reference($context, $row))->all());
    }

    public function groups(ExecutionContext $context, string $search = '', ?string $after = null): array
    {
        $this->requireGroupLookup($context);
        $query = $this->groupQuery($context);
        if ($search !== '') {
            $query->where('name', 'like', '%'.addcslashes($search, '%_\\').'%');
        }
        if ($after !== null) {
            $query->where('public_id', '>', $after);
        }
        $rows = $query->orderBy('public_id')->limit(26)->get(['public_id', 'name']);

        return [
            'items' => array_values($rows->take(25)->map(static fn (stdClass $row): array => ['id' => $row->public_id, 'name' => $row->name])->all()),
            'next' => $rows->count() > 25 ? $rows[24]->public_id : null,
        ];
    }

    public function groupPeople(ExecutionContext $context, string $group): array
    {
        $this->requireGroupLookup($context);
        $role = $this->groupQuery($context)->where('public_id', $group)->value('id');
        abort_if($role === null, 404);
        $configured = DB::table('contact_group_assignments as a')->selectRaw('1')->where('a.organisation_id', $context->organisationId)
            ->where('a.role_id', $role)->whereColumn('a.contact_id', 'c.id');
        $linked = DB::table('memberships as m')->join('membership_roles as r', fn ($join) => $join
            ->on('r.organisation_id', '=', 'm.organisation_id')->on('r.membership_id', '=', 'm.id'))
            ->selectRaw('1')->where('m.organisation_id', $context->organisationId)->where('r.role_id', $role)->whereColumn('m.contact_id', 'c.id');
        $rows = $this->personQuery($context)->where(fn (Builder $query) => $query->whereExists($configured)->orWhereExists($linked))
            ->orderBy('c.public_id')->limit(501)->get();
        abort_if($rows->count() > 500, 422, 'crew_group_too_large');

        return array_values($rows->map(fn (stdClass $row): ContactRef => $this->reference($context, $row))->all());
    }

    private function requireGroupLookup(ExecutionContext $context): void
    {
        $this->authorization->require($context, 'core', 'core.contacts.lookup');
        $this->authorization->require($context, 'core', 'core.groups.view');
    }

    private function groupQuery(ExecutionContext $context): Builder
    {
        return DB::table('organisation_roles')->where('organisation_id', $context->organisationId)
            ->where('status', 'active')->whereNotNull('public_id');
    }

    private function personQuery(ExecutionContext $context): Builder
    {
        return DB::table('contacts as c')->join('contact_profiles as profile', fn ($join) => $join
            ->on('profile.organisation_id', '=', 'c.organisation_id')->on('profile.contact_id', '=', 'c.id'))
            ->where('c.organisation_id', $context->organisationId)->where('profile.kind', 'person')->whereNull('profile.archived_at')
            ->whereExists(DB::table('memberships')->selectRaw('1')->where('organisation_id', $context->organisationId)
                ->where('user_id', $context->actorId)->where('status', 'active'))
            ->select(['c.public_id', 'c.first_name', 'c.last_name']);
    }

    private function reference(ExecutionContext $context, stdClass $row): ContactRef
    {
        return new ContactRef($row->public_id, $context->organisationId, $row->first_name ?? '', $row->last_name ?? '');
    }
}

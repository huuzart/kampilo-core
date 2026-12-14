<?php

namespace App\Contacts;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Kampilo\Contracts\Authorization;
use Kampilo\Contracts\ContactDirectory;
use Kampilo\Contracts\ContactRef;
use Kampilo\Contracts\ExecutionContext;

final class ScopedContactDirectory implements ContactDirectory
{
    public function __construct(private Authorization $authorization) {}

    public function find(ExecutionContext $context, string $id): ContactRef
    {
        $this->authorization->require($context, 'core', 'core.contacts.lookup');
        abort_unless(Str::isUuid($id), 422);
        $row = $this->query($context)->where('c.public_id', $id)->first();
        abort_unless($row !== null, 404);

        return $this->reference($context, $row);
    }

    public function listing(ExecutionContext $context, string $search = '', ?string $cursor = null): array
    {
        $this->authorization->require($context, 'core', 'core.contacts.lookup');
        abort_unless(mb_strlen($search) <= 100 && ($cursor === null || Str::isUuid($cursor)), 422);
        $query = $this->query($context)->orderBy('c.public_id');
        if ($cursor !== null) {
            $query->where('c.public_id', '>', $cursor);
        }
        if ($search !== '') {
            $query->where(fn ($q) => $q->where('c.first_name', 'like', '%'.addcslashes($search, '%_\\').'%')->orWhere('c.last_name', 'like', '%'.addcslashes($search, '%_\\').'%')->orWhere('profile.name', 'like', '%'.addcslashes($search, '%_\\').'%'));
        }
        $rows = $query->limit(26)->get();

        return ['contacts' => array_values($rows->take(25)->map(fn ($row) => $this->reference($context, $row))->all()), 'nextCursor' => $rows->count() > 25 ? $rows[24]->public_id : null];
    }

    private function query(ExecutionContext $context): Builder
    {
        return DB::table('contacts as c')->join('contact_profiles as profile', fn ($join) => $join->on('profile.organisation_id', '=', 'c.organisation_id')->on('profile.contact_id', '=', 'c.id'))
            ->where('c.organisation_id', $context->organisationId)->whereNull('profile.archived_at')->select(['c.public_id', 'c.first_name', 'c.last_name', 'profile.kind', 'profile.name']);
    }

    private function reference(ExecutionContext $context, \stdClass $row): ContactRef
    {
        return new ContactRef($row->public_id, $context->organisationId, $row->first_name ?? '', $row->last_name ?? '', $row->kind, $row->kind === 'person' ? trim(($row->first_name ?? '').' '.($row->last_name ?? '')) : $row->name);
    }
}

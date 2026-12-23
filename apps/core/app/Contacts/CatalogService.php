<?php

namespace App\Contacts;

use App\Security\PrivilegedMfa;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Kampilo\Contracts\Authorization;
use Kampilo\Contracts\ExecutionContext;
use Kampilo\Contracts\MutationRecorder;
use stdClass;
use Throwable;

final class CatalogService
{
    public function __construct(private Authorization $authorization, private MutationRecorder $recorder, private CatalogProfiles $profiles) {}

    /**
     * @param  array<string,mixed>  $filters
     * @return array<string,mixed>
     */
    public function listing(ExecutionContext $context, array $filters, bool $lookup = false, bool $overview = false): array
    {
        $this->authorization->require($context, 'core', $lookup ? 'core.contacts.lookup' : 'core.contacts.view');
        $relationSource = null;
        if ($lookup && isset($filters['relatedTo'])) {
            $this->authorization->require($context, 'core', 'core.contacts.view');
            $this->authorization->require($context, 'core', 'core.contacts.relations.manage');
            abort_unless(is_string($filters['relatedTo']) && Str::isUuid($filters['relatedTo']), 422);
            $relationSource = $this->find($context, $filters['relatedTo']);
            abort_if($relationSource->archived_at !== null, 409);
            unset($filters['relatedTo']);
        }
        $overview = $overview && ! $lookup;
        $allowed = ['search', 'kind', 'status', 'cursor'];
        if ($overview) {
            $allowed[] = 'quality';
        }
        abort_if(array_diff(array_keys($filters), $allowed) !== [], 422);
        $quality = $filters['quality'] ?? '';
        abort_unless(in_array($quality, ['', 'duplicate', 'incomplete'], true), 422);
        $size = $overview ? 24 : 25;
        $search = $filters['search'] ?? '';
        $kind = $filters['kind'] ?? '';
        $status = $filters['status'] ?? 'active';
        abort_unless(is_string($search) && mb_strlen($search) <= 100 && in_array($kind, ['', 'person', 'company', 'branch'], true) && in_array($status, ['active', 'archived', 'all'], true), 422);
        abort_if($lookup && $status !== 'active', 422);
        $scope = [$context->organisationId, $search, $kind, $status, $lookup];
        if ($quality !== '') {
            $scope[] = $quality;
        }
        if ($relationSource !== null) {
            $scope[] = $relationSource->public_id;
        }
        $signature = hash('sha256', json_encode($scope, JSON_THROW_ON_ERROR));
        $after = '';
        if (isset($filters['cursor'])) {
            abort_unless(is_string($filters['cursor']) && strlen($filters['cursor']) <= 2048, 422);
            try {
                $cursor = json_decode(Crypt::decryptString($filters['cursor']), true, 8, JSON_THROW_ON_ERROR);
            } catch (Throwable) {
                abort(422, 'catalog_cursor_invalid');
            }
            abort_unless(is_array($cursor) && ($cursor['query'] ?? null) === $signature && is_string($cursor['after'] ?? null) && preg_match('/^[ac]:[0-9a-f-]{36}$/D', $cursor['after']) === 1, 422, 'catalog_cursor_invalid');
            $after = $cursor['after'];
        }
        $contacts = $this->query($context, $kind, $status);
        $links = [];
        $columns = ['c.*', 'p.kind', 'p.name as catalog_name', 'p.archived_at', 'p.primary_address_id', 'primary_address.public_id as primary_public_id'];
        if ($overview) {
            $flags = $this->qualityFlags(clone $contacts);
            $contacts->joinSub($flags, 'q', 'q.contact_id', '=', 'c.id');
            array_push($columns, 'q.is_duplicate', 'q.is_incomplete', 'q.missing_numbers', 'q.missing_contact');
        }
        $addresses = null;
        $value = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%';
        if (! $lookup && $search !== '' && ($overview || ! str_starts_with($after, 'c:'))) {
            $addresses = (clone $contacts)->join('contact_addresses as a', fn ($join) => $join->on('a.organisation_id', '=', 'c.organisation_id')->on('a.contact_id', '=', 'c.id'))
                ->where(fn (Builder $query) => $query->whereRaw("a.label LIKE ? ESCAPE '!'", [$value])->orWhereRaw("a.street LIKE ? ESCAPE '!'", [$value])
                    ->orWhereRaw("a.city LIKE ? ESCAPE '!'", [$value])->orWhereRaw("a.postal_code LIKE ? ESCAPE '!'", [$value])->orWhereRaw("p.name LIKE ? ESCAPE '!'", [$value]));
        }
        if ($search !== '') {
            $fullName = DB::connection()->getDriverName() === 'sqlite'
                ? "TRIM(COALESCE(c.first_name, '') || ' ' || COALESCE(c.last_name, ''))"
                : "TRIM(CONCAT(COALESCE(c.first_name, ''), ' ', COALESCE(c.last_name, '')))";
            $contacts->where(function (Builder $query) use ($value, $lookup, $fullName): void {
                $query->whereRaw("c.first_name LIKE ? ESCAPE '!'", [$value])->orWhereRaw("c.last_name LIKE ? ESCAPE '!'", [$value])
                    ->orWhereRaw("p.name LIKE ? ESCAPE '!'", [$value])->orWhereRaw($fullName." LIKE ? ESCAPE '!'", [$value]);
                if (! $lookup) {
                    $query->orWhereRaw("c.email LIKE ? ESCAPE '!'", [$value])->orWhereRaw("c.address_city LIKE ? ESCAPE '!'", [$value]);
                }
            });
        }
        if ($overview) {
            // Search hits from several addresses still represent one contact.
            $ids = (clone $contacts)->select('c.id', 'q.is_duplicate', 'q.is_incomplete');
            if ($addresses !== null) {
                $ids->union((clone $addresses)->select('c.id', 'q.is_duplicate', 'q.is_incomplete'));
            }
            $counts = DB::query()->fromSub($ids, 'matches')
                ->selectRaw('COUNT(*) AS total, SUM(is_duplicate) AS duplicates, SUM(is_incomplete) AS incomplete')->first();
            $links['totals'] = ['total' => (int) $counts->total, 'duplicate' => (int) $counts->duplicates, 'incomplete' => (int) $counts->incomplete];
            if ($quality !== '') {
                $column = $quality === 'duplicate' ? 'q.is_duplicate' : 'q.is_incomplete';
                $contacts->where($column, 1);
                $addresses?->where($column, 1);
            }
        }
        if (str_starts_with($after, 'c:')) {
            $contacts->where('c.public_id', '>', substr($after, 2));
        }
        $results = [];
        $referenceIds = [];
        foreach ($contacts->orderBy('c.public_id')->limit($size + 1)->get($columns) as $row) {
            $referenceIds[$row->public_id] = (int) $row->id;
            $item = $lookup ? $this->ref($row) : ['resultType' => 'contact', ...$this->contact($row)];
            if ($overview) {
                $item += ['isDuplicate' => (bool) $row->is_duplicate, 'isIncomplete' => (bool) $row->is_incomplete, 'missingNumbers' => (bool) $row->missing_numbers, 'missingContact' => (bool) $row->missing_contact];
            }
            $results[] = ['key' => 'c:'.$row->public_id, 'value' => $item];
        }
        if ($addresses !== null && ! str_starts_with($after, 'c:')) {
            if ($after !== '') {
                $addresses->where('a.public_id', '>', substr($after, 2));
            }
            foreach ($addresses->orderBy('a.public_id')->limit($size + 1)->get(['a.*', 'c.public_id as owner_public_id', 'c.first_name', 'c.last_name', 'p.kind', 'p.name as catalog_name']) as $row) {
                $results[] = ['key' => 'a:'.$row->public_id, 'value' => ['resultType' => 'address', ...$this->address($row), 'ownerContact' => ['id' => $row->owner_public_id, 'kind' => $row->kind, 'displayName' => $this->label($row)]]];
            }
        }
        usort($results, fn ($a, $b) => strcmp($a['key'], $b['key']));
        $page = array_slice($results, 0, $size);

        if ($relationSource !== null) {
            $ids = array_intersect_key($referenceIds, array_flip(array_column(array_column($page, 'value'), 'id')));
            $links['activeRoles'] = $this->activeRoles($context, (int) $relationSource->id, $ids);
        }

        return ['contacts' => [...$links, 'data' => array_column($page, 'value'), 'nextCursor' => count($results) > $size ? Crypt::encryptString(json_encode(['query' => $signature, 'after' => $page[$size - 1]['key']], JSON_THROW_ON_ERROR)) : null],
            'filters' => ['search' => $search, 'kind' => $kind, 'status' => $status] + ($overview ? ['quality' => $quality] : []), 'can' => $lookup ? [] : $this->can($context)];
    }

    /**
     * Compare within the authorised organisation, type and status, before search
     * or pagination. A household sharing an email is not a duplicate signal.
     */
    private function qualityFlags(Builder $scope): Builder
    {
        $scope->leftJoin('contact_company_numbers as n', fn ($join) => $join
            ->on('n.organisation_id', '=', 'c.organisation_id')->on('n.contact_id', '=', 'c.id'))
            ->select(['c.id as contact_id', 'p.kind'])
            ->selectRaw("LOWER(TRIM(COALESCE(CASE WHEN p.kind = 'person' THEN c.first_name ELSE p.name END, ''))) AS name_key")
            ->selectRaw("LOWER(TRIM(COALESCE(CASE WHEN p.kind = 'person' THEN c.last_name END, ''))) AS surname_key")
            ->selectRaw("CASE WHEN p.kind = 'company' AND NULLIF(TRIM(n.company_number), '') IS NULL
                AND NULLIF(TRIM(n.vat_number), '') IS NULL THEN 1 ELSE 0 END AS missing_numbers")
            ->selectRaw("CASE WHEN NULLIF(TRIM(c.email), '') IS NULL AND NULLIF(TRIM(c.address_street), '') IS NULL
                AND NOT EXISTS (SELECT 1 FROM contact_addresses ca WHERE ca.organisation_id = c.organisation_id
                    AND ca.contact_id = c.id AND NULLIF(TRIM(ca.street), '') IS NOT NULL)
                THEN 1 ELSE 0 END AS missing_contact")
            ->selectRaw("UPPER(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(n.company_number, ''), ' ', ''), '.', ''), '-', ''), '/', '')) AS company_code")
            ->selectRaw("UPPER(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(n.vat_number, ''), ' ', ''), '.', ''), '-', ''), '/', '')) AS vat_code");

        // A Belgian VAT number can also be entered as BE + enterprise number.
        $keys = DB::query()->fromSub($scope, 'scoped')->select('scoped.*')
            ->selectRaw("CASE WHEN company_code LIKE 'BE%' THEN SUBSTR(company_code, 3)
                WHEN company_code <> '' THEN company_code
                WHEN vat_code LIKE 'BE%' THEN SUBSTR(vat_code, 3) ELSE vat_code END AS number_key");

        return DB::query()->fromSub($keys, 'candidates')->select(['contact_id', 'missing_numbers', 'missing_contact'])
            ->selectRaw('CASE WHEN missing_contact = 1 OR missing_numbers = 1 THEN 1 ELSE 0 END AS is_incomplete')
            ->selectRaw("CASE WHEN (name_key <> '' AND (kind <> 'person' OR surname_key <> '')
                AND COUNT(*) OVER (PARTITION BY kind, name_key, surname_key) > 1)
                OR (kind = 'company' AND number_key <> '' AND COUNT(*) OVER (PARTITION BY kind, number_key) > 1)
                OR (kind = 'company' AND vat_code <> '' AND COUNT(*) OVER (PARTITION BY kind, vat_code) > 1)
                THEN 1 ELSE 0 END AS is_duplicate");
    }

    /**
     * @param  array<string,int>  $ids
     * @return list<array{contactId:string,type:string}>
     */
    private function activeRoles(ExecutionContext $context, int $source, array $ids): array
    {
        $otherIds = array_flip($ids);
        $relations = DB::table('contact_relations')->where('organisation_id', $context->organisationId)->whereNull('ended_at')
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $forward) => $forward->where('source_contact_id', $source)->whereIn('target_contact_id', $ids))
                ->orWhere(fn (Builder $reverse) => $reverse->where('target_contact_id', $source)->whereIn('source_contact_id', $ids)))
            ->get(['source_contact_id', 'target_contact_id', 'type']);
        $roles = [];
        foreach ($relations as $relation) {
            $other = (int) $relation->source_contact_id === $source ? $relation->target_contact_id : $relation->source_contact_id;
            $roles[] = ['contactId' => $otherIds[$other], 'type' => (string) $relation->type];
        }

        return $roles;
    }

    /**
     * @param  array<string,mixed>  $pagination
     * @return array<string,mixed>
     */
    public function detail(ExecutionContext $context, string $id, array $pagination = []): array
    {
        $this->authorization->require($context, 'core', 'core.contacts.view');
        $row = $this->find($context, $id);
        abort_if(array_diff(array_keys($pagination), ['address', 'addressCursor', 'relationCursor']) !== [], 422);
        $addressQuery = DB::table('contact_addresses')->where('organisation_id', $context->organisationId)->where('contact_id', $row->id);
        $relationQuery = DB::table('contact_relations')->where('organisation_id', $context->organisationId)->where(fn (Builder $query) => $query->where('source_contact_id', $row->id)->orWhere('target_contact_id', $row->id));
        $addressCount = (clone $addressQuery)->count();
        $relatedCount = DB::query()->fromSub((clone $relationQuery)->whereNull('ended_at')->selectRaw('CASE WHEN source_contact_id = ? THEN target_contact_id ELSE source_contact_id END as other_id', [$row->id])->distinct(), 'related')->count();
        if (isset($pagination['address'])) {
            abort_unless(is_string($pagination['address']) && Str::isUuid($pagination['address']) && ! isset($pagination['addressCursor']), 422);
            $focusedId = (clone $addressQuery)->where('public_id', $pagination['address'])->value('id');
            abort_unless($focusedId !== null, 404);
            $addressQuery->where('id', '>=', $focusedId);
        }
        $addressPage = $this->detailPage($addressQuery, $context, $id, 'addresses', $pagination['addressCursor'] ?? null);
        $relationPage = $this->detailPage($relationQuery, $context, $id, 'relations', $pagination['relationCursor'] ?? null);
        $addresses = $addressPage['rows'];
        $relations = $relationPage['rows'];
        $otherIds = $relations->map(fn ($relation) => (int) $relation->source_contact_id === (int) $row->id ? $relation->target_contact_id : $relation->source_contact_id)->unique()->all();
        $parent = $row->kind === 'branch' ? DB::table('contact_relations')->where('organisation_id', $context->organisationId)->where('target_contact_id', $row->id)->where('type', 'branch')->whereNull('ended_at')->first() : null;
        if ($parent !== null) {
            $otherIds[] = $parent->source_contact_id;
        }
        $others = $this->query($context, '', 'all')->whereIn('c.id', $otherIds)->get(['c.*', 'p.kind', 'p.name as catalog_name'])->keyBy('id');

        $contact = $this->contact($row);
        if ($row->kind === 'company') {
            $contact += $this->profiles->companyNumbers($context->organisationId, (int) $row->id);
        }

        return ['contact' => $contact, 'addresses' => $addresses->map(fn ($address) => [...$this->address($address), 'isPrimary' => (int) $address->id === (int) $row->primary_address_id])->all(),
            'counts' => ['addresses' => $addressCount, 'relatedContacts' => $relatedCount], 'pagination' => ['addresses' => ['nextCursor' => $addressPage['nextCursor']], 'relations' => ['nextCursor' => $relationPage['nextCursor']]],
            'parentRelation' => $parent === null ? null : ['id' => $parent->public_id, 'version' => (int) $parent->version, 'otherContact' => $this->ref($others->get($parent->source_contact_id))],
            'relations' => $relations->map(function ($relation) use ($row, $others): array {
                $forward = (int) $relation->source_contact_id === (int) $row->id;
                $other = $others->get($forward ? $relation->target_contact_id : $relation->source_contact_id);
                abort_unless($other !== null, 409, 'contact_relation_metadata_required');

                return ['id' => $relation->public_id, 'otherContact' => $this->ref($other), 'type' => $relation->type, 'label' => $this->relationLabel($relation->type, $forward), 'function' => $relation->function, 'startedAt' => $this->timestamp($relation->started_at), 'endedAt' => $this->timestamp($relation->ended_at), 'version' => (int) $relation->version, 'isCurrent' => $relation->ended_at === null];
            })->all(), 'can' => $this->can($context)];
    }

    /** @return array{rows:Collection<int,stdClass>,nextCursor:?string} */
    private function detailPage(Builder $query, ExecutionContext $context, string $contactId, string $kind, mixed $token): array
    {
        $signature = hash('sha256', $context->organisationId.':'.$contactId.':'.$kind);
        if ($token !== null) {
            abort_unless(is_string($token) && strlen($token) <= 2048, 422);
            try {
                $cursor = json_decode(Crypt::decryptString($token), true, 8, JSON_THROW_ON_ERROR);
            } catch (Throwable) {
                abort(422, 'catalog_cursor_invalid');
            }
            abort_unless(is_array($cursor) && ($cursor['query'] ?? null) === $signature && is_int($cursor['after'] ?? null) && $cursor['after'] > 0, 422, 'catalog_cursor_invalid');
            $query->where('id', '>', $cursor['after']);
        }
        $rows = $query->orderBy('id')->limit(51)->get();
        $page = $rows->take(50);

        return ['rows' => $page, 'nextCursor' => $rows->count() > 50 ? Crypt::encryptString(json_encode(['query' => $signature, 'after' => (int) $page->last()->id], JSON_THROW_ON_ERROR)) : null];
    }

    /**
     * @param  array<string,mixed>  $input
     * @return array<string,mixed>
     */
    public function mutate(ExecutionContext $context, string $operation, ?string $contactId, ?string $resourceId, array $input, ?Request $request = null, bool $nameOnly = false): array
    {
        $permission = match ($operation) {
            'create', 'related-create' => 'core.contacts.create',
            'update' => 'core.contacts.edit',
            'archive', 'restore' => 'core.contacts.archive',
            'address-create', 'address-update', 'address-delete', 'address-primary' => 'core.contacts.addresses.manage',
            'relation-create', 'relation-update', 'relation-end', 'branch-parent' => 'core.contacts.relations.manage',
            default => abort(404),
        };

        return DB::transaction(function () use ($context, $operation, $contactId, $resourceId, $input, $request, $permission, $nameOnly): array {
            abort_unless(DB::table('organisations')->where('id', $context->organisationId)->where('status', 'active')->lockForUpdate()->first() !== null, 404);
            $this->authorization->require($context, 'core', $permission);
            if ($operation !== 'create' || ! CatalogInput::ordinaryCreation($context, $request, $input['kind'] ?? null)) {
                app(PrivilegedMfa::class)->requireCurrent($context, $request);
            }
            if ($operation === 'related-create' || ($operation === 'create' && ($input['kind'] ?? null) === 'branch')) {
                $this->authorization->require($context, 'core', 'core.contacts.relations.manage');
            }
            if ($operation === 'address-primary') {
                $this->authorization->require($context, 'core', 'core.contacts.edit');
            }
            $row = $contactId === null ? null : $this->find($context, $contactId);
            abort_unless(($operation === 'create') === ($row === null), 404);
            if ($nameOnly && $row !== null) {
                abort_unless($row->email === null && $row->phone === null && $row->primary_address_id === null
                    && ! DB::table('contact_account_links')->where('organisation_id', $context->organisationId)->where('contact_id', $row->id)->where('status', 'active')->exists(), 422);
            }
            $input = CatalogInput::validate($operation, $input, $row?->kind, $nameOnly);
            $hash = hash('sha256', json_encode([$contactId, $resourceId, $input], JSON_THROW_ON_ERROR));
            $key = hash('sha256', $input['idempotencyKey']);
            $receipt = DB::table('contact_catalog_receipts')->where('organisation_id', $context->organisationId)->where('actor_id', $context->actorId)->where('operation', $operation)->where('key_hash', $key)->first();
            if ($receipt !== null) {
                abort_unless(hash_equals($receipt->payload_hash, $hash), 409, 'catalog_idempotency_conflict');

                return json_decode($receipt->result_json, true, 8, JSON_THROW_ON_ERROR);
            }
            abort_unless($row === null || $row->archived_at === null || $operation === 'restore', 409, 'contact_archived');
            if ($operation === 'create') {
                $created = $this->createContact($context, $input);
                if ($created->kind === 'branch') {
                    $this->createRelation($context, $created, ['targetContactId' => $input['parentContactId'], 'type' => 'branch']);
                }
                $result = ['id' => $created->public_id, 'contactId' => $created->public_id, 'version' => (int) $created->version];
            } elseif ($operation === 'related-create') {
                $created = $this->createContact($context, $input);
                $this->createRelation($context, $row, ['targetContactId' => $created->public_id, 'type' => $input['relationType'], 'function' => $input['function'] ?? null]);
                $result = ['id' => $created->public_id, 'contactId' => $row->public_id, 'version' => (int) $created->version];
            } elseif ($operation === 'update') {
                $this->version($row, $input);
                $values = $this->profileValues($input, $row->kind);
                foreach (['email', 'phone', 'address_street', 'address_number', 'address_postal_code', 'address_city', 'address_country'] as $field) {
                    if (! array_key_exists(Str::camel($field), $input)) {
                        $values[$field] = $row->$field;
                    }
                }
                if ($row->primary_address_id !== null && in_array(null, array_intersect_key($values, array_flip(['address_street', 'address_number', 'address_postal_code', 'address_city', 'address_country'])), true)) {
                    throw ValidationException::withMessages(['addressStreet' => 'Vul het bestaande hoofdadres volledig in of kies eerst een ander hoofdadres.']);
                }
                if (($values['email'] === null && $row->email !== null) || ($values['phone'] === null && $row->phone !== null)) {
                    if (DB::table('contact_account_links')->where('organisation_id', $context->organisationId)->where('contact_id', $row->id)->where('status', 'active')->exists()
                        || DB::table('memberships')->where('organisation_id', $context->organisationId)->where('contact_id', $row->id)->exists()) {
                        throw ValidationException::withMessages(['contact' => 'Behoud het e-mailadres en telefoonnummer van dit gekoppelde profiel.']);
                    }
                }
                DB::table('contacts')->where('id', $row->id)->update([...$values, 'version' => (int) $row->version + 1, 'updated_at' => now()]);
                DB::table('contact_profiles')->where('organisation_id', $context->organisationId)->where('contact_id', $row->id)->update(['name' => $row->kind === 'person' ? null : $input['name'], 'updated_at' => now()]);
                $this->profiles->writeCompanyNumbers($context->organisationId, (int) $row->id, $input);
                $this->profiles->writePrimaryFromLegacy($context->organisationId, (int) $row->id);
                $this->profiles->invalidateInvitations($context->organisationId, (int) $row->id);
                if ($row->kind === 'person') {
                    DB::table('memberships')->where('organisation_id', $context->organisationId)->where('contact_id', $row->id)->increment('version', 1, ['first_name' => $values['first_name'], 'last_name' => $values['last_name'], 'email' => $values['email'], 'locale' => $values['locale'], 'updated_at' => now()]);
                }
                $result = ['id' => $row->public_id, 'contactId' => $row->public_id, 'version' => (int) $row->version + 1];
            } elseif (str_starts_with($operation, 'address-')) {
                $result = $this->writeAddress($context, $row, $operation, $resourceId, $input);
            } elseif ($operation === 'branch-parent') {
                abort_unless($row->kind === 'branch', 422, 'contact_relation_kind_invalid');
                $parents = DB::table('contact_relations')->where('organisation_id', $context->organisationId)->where('target_contact_id', $row->id)->where('type', 'branch')->whereNull('ended_at')->limit(2)->get();
                abort_unless($parents->count() === 1, 409, 'active_branch_requires_parent');
                $existing = $parents->first();
                abort_unless($existing->public_id === $input['parentRelationId'], 412, 'catalog_version_conflict');
                $this->version($existing, $input);
                $parent = $this->find($context, $input['targetContactId']);
                abort_if((int) $existing->source_contact_id === (int) $parent->id, 409, 'branch_parent_unchanged');
                DB::table('contact_relations')->where('id', $existing->id)->update(['ended_at' => now()->utc(), 'open_key' => null, 'version' => (int) $existing->version + 1, 'updated_at' => now()]);
                $relation = $this->createRelation($context, $row, ['targetContactId' => $input['targetContactId'], 'type' => 'branch']);
                $result = ['id' => $relation->public_id, 'contactId' => $row->public_id, 'version' => (int) $relation->version];
            } elseif (str_starts_with($operation, 'relation-')) {
                $result = $this->writeRelation($context, $row, $operation, $resourceId, $input);
            } else {
                $this->version($row, $input);
                if ($operation === 'archive') {
                    $this->requireArchivable($context, $row);
                } else {
                    abort_unless($row->archived_at !== null, 409, 'contact_not_archived');
                    if ($row->kind === 'branch') {
                        $parents = DB::table('contact_relations as r')->join('contact_profiles as p', fn ($join) => $join->on('p.organisation_id', '=', 'r.organisation_id')->on('p.contact_id', '=', 'r.source_contact_id'))
                            ->where('r.organisation_id', $context->organisationId)->where('r.target_contact_id', $row->id)->where('r.type', 'branch')->whereNull('r.ended_at')->where('p.kind', 'company')->whereNull('p.archived_at')->count();
                        abort_unless($parents === 1, 409, 'active_branch_requires_parent');
                    }
                }
                DB::table('contact_profiles')->where('organisation_id', $context->organisationId)->where('contact_id', $row->id)->update(['archived_at' => $operation === 'archive' ? now() : null, 'updated_at' => now()]);
                DB::table('contacts')->where('id', $row->id)->increment('version', 1, ['updated_at' => now()]);
                $result = ['id' => $row->public_id, 'contactId' => $row->public_id, 'version' => (int) $row->version + 1];
            }
            $this->recorder->record($context, 'core.catalog.'.str_replace('-', '_', $operation), $result['id'], $result['version'], [str_starts_with($operation, 'relation') || $operation === 'branch-parent' ? 'contact_relation' : (str_starts_with($operation, 'address') ? 'contact_address' : 'contact_profile')]);
            DB::table('contact_catalog_receipts')->insert(['organisation_id' => $context->organisationId, 'actor_id' => $context->actorId, 'operation' => $operation, 'key_hash' => $key, 'payload_hash' => $hash, 'result_json' => json_encode($result, JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now()]);

            return $result;
        }, 3);
    }

    /** @param array<string,mixed> $input */
    private function createContact(ExecutionContext $context, array $input): stdClass
    {
        $id = DB::table('contacts')->insertGetId(['organisation_id' => $context->organisationId, 'public_id' => (string) Str::uuid7(), ...$this->profileValues($input, $input['kind']), 'version' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->profiles->initialize($context->organisationId, $id, $input['kind'], $input['kind'] === 'person' ? null : $input['name']);
        $this->profiles->writeCompanyNumbers($context->organisationId, $id, $input);
        $publicId = DB::table('contacts')->where('id', $id)->value('public_id');

        return $this->find($context, $publicId);
    }

    /**
     * @param  array<string,mixed>  $input
     * @return array<string,mixed>
     */
    private function profileValues(array $input, string $kind): array
    {
        return ['first_name' => $kind === 'person' ? $input['firstName'] : null, 'last_name' => $kind === 'person' ? $input['lastName'] : null,
            'email' => isset($input['email']) ? mb_strtolower(trim($input['email'])) : null, 'phone' => $input['phone'] ?? null, 'locale' => $input['locale'],
            'address_street' => $input['addressStreet'] ?? null, 'address_number' => $input['addressNumber'] ?? null, 'address_postal_code' => $input['addressPostalCode'] ?? null,
            'address_city' => $input['addressCity'] ?? null, 'address_country' => $input['addressCountry'] ?? null];
    }

    /**
     * @param  array<string,mixed>  $input
     * @return array<string,mixed>
     */
    private function writeAddress(ExecutionContext $context, stdClass $contact, string $operation, ?string $id, array $input): array
    {
        if ($operation === 'address-create') {
            $addressId = DB::table('contact_addresses')->insertGetId(['organisation_id' => $context->organisationId, 'contact_id' => $contact->id, 'public_id' => (string) Str::uuid7(), ...$this->addressValues($input), 'version' => 1, 'created_at' => now(), 'updated_at' => now()]);
            $address = DB::table('contact_addresses')->where('id', $addressId)->firstOrFail();
        } else {
            abort_unless(is_string($id) && Str::isUuid($id), 422);
            $address = DB::table('contact_addresses')->where('organisation_id', $context->organisationId)->where('contact_id', $contact->id)->where('public_id', $id)->first();
            abort_unless($address !== null, 404);
            $this->version($operation === 'address-primary' ? $contact : $address, $input);
            if ($operation === 'address-primary') {
                abort_unless($address->street !== null && $address->number !== null && $address->postal_code !== null && $address->city !== null && $address->country !== null, 409, 'contact_primary_address_incomplete');
                DB::table('contact_profiles')->where('organisation_id', $context->organisationId)->where('contact_id', $contact->id)->update(['primary_address_id' => $address->id, 'updated_at' => now()]);
                $version = $this->profiles->writeLegacyFromPrimary($context->organisationId, (int) $contact->id);

                return ['id' => $contact->public_id, 'contactId' => $contact->public_id, 'version' => $version];
            }
            if ($operation === 'address-delete') {
                abort_if((int) $contact->primary_address_id === (int) $address->id, 409, 'primary_address_cannot_be_removed');
                DB::table('contact_addresses')->where('id', $address->id)->delete();
            } else {
                DB::table('contact_addresses')->where('id', $address->id)->update([...$this->addressValues($input), 'version' => (int) $address->version + 1, 'updated_at' => now()]);
                if ((int) $contact->primary_address_id === (int) $address->id) {
                    $this->authorization->require($context, 'core', 'core.contacts.edit');
                    $this->profiles->writeLegacyFromPrimary($context->organisationId, (int) $contact->id);
                }
            }
            $address->version = (int) $address->version + 1;
        }

        return ['id' => $address->public_id, 'contactId' => $contact->public_id, 'version' => (int) $address->version];
    }

    /**
     * @param  array<string,mixed>  $input
     * @return array<string,mixed>
     */
    private function writeRelation(ExecutionContext $context, stdClass $contact, string $operation, ?string $id, array $input): array
    {
        if ($operation === 'relation-create') {
            $relation = $this->createRelation($context, $contact, $input);
        } else {
            abort_unless(is_string($id) && Str::isUuid($id), 422);
            $relation = DB::table('contact_relations')->where('organisation_id', $context->organisationId)->where('public_id', $id)->where(fn (Builder $query) => $query->where('source_contact_id', $contact->id)->orWhere('target_contact_id', $contact->id))->first();
            abort_unless($relation !== null, 404);
            $this->version($relation, $input);
            abort_unless($relation->ended_at === null, 409, 'contact_relation_ended');
            if ($operation === 'relation-end' && $relation->type === 'branch') {
                abort(409, 'branch_parent_change_required');
            }
            DB::table('contact_relations')->where('id', $relation->id)->update([$operation === 'relation-end' ? 'ended_at' : 'function' => $operation === 'relation-end' ? now()->utc() : $input['function'], 'open_key' => $operation === 'relation-end' ? null : $relation->open_key, 'version' => (int) $relation->version + 1, 'updated_at' => now()]);
            $relation->version = (int) $relation->version + 1;
        }

        return ['id' => $relation->public_id, 'contactId' => $contact->public_id, 'version' => (int) $relation->version];
    }

    /** @param array<string,mixed> $input */
    private function createRelation(ExecutionContext $context, stdClass $contact, array $input): stdClass
    {
        $other = $this->find($context, $input['targetContactId']);
        abort_unless($contact->archived_at === null && $other->archived_at === null && (int) $contact->id !== (int) $other->id, 409, 'contact_relation_invalid');
        $type = $input['type'];
        $personal = in_array($type, CatalogInput::PERSONAL_RELATIONS, true);
        if ($personal) {
            abort_unless($contact->kind === 'person' && $other->kind === 'person', 422, 'contact_relation_kind_invalid');
            [$source, $target] = in_array($type, ['personal', 'spouse', 'sibling'], true) && $contact->id > $other->id
                ? [$other, $contact] : [$contact, $other];
        } else {
            [$source, $target] = $contact->kind === 'company' ? [$contact, $other] : [$other, $contact];
        }
        if ($type === 'partner') {
            abort_unless($contact->kind === 'company' && $other->kind === 'company', 422, 'contact_relation_kind_invalid');
            [$source, $target] = $contact->id < $other->id ? [$contact, $other] : [$other, $contact];
        } elseif (! $personal) {
            abort_unless($source->kind === 'company' && $target->kind === ($type === 'branch' ? 'branch' : 'person'), 422, 'contact_relation_kind_invalid');
        }
        if ($type === 'branch') {
            abort_if(DB::table('contact_relations')->where('organisation_id', $context->organisationId)->where('target_contact_id', $target->id)->where('type', 'branch')->whereNull('ended_at')->exists(), 409, 'branch_parent_already_assigned');
        }
        $pair = [$source->id, $target->id];
        if ($personal) {
            sort($pair, SORT_NUMERIC);
        }
        $family = match (true) {
            in_array($type, CatalogInput::PARENT_CHILD_RELATIONS, true) => 'parent-child',
            in_array($type, CatalogInput::SIBLING_RELATIONS, true) => 'sibling',
            default => $type,
        };
        $key = hash('sha256', implode(':', [...$pair, $family]));
        abort_if(DB::table('contact_relations')->where('organisation_id', $context->organisationId)->where('open_key', $key)->exists(), 409, 'contact_relation_exists');
        $id = DB::table('contact_relations')->insertGetId(['organisation_id' => $context->organisationId, 'public_id' => (string) Str::uuid7(), 'source_contact_id' => $source->id, 'target_contact_id' => $target->id, 'type' => $type, 'function' => $input['function'] ?? null, 'started_at' => now()->utc(), 'open_key' => $key, 'version' => 1, 'created_at' => now(), 'updated_at' => now()]);

        return DB::table('contact_relations')->where('id', $id)->firstOrFail();
    }

    private function requireArchivable(ExecutionContext $context, stdClass $contact): void
    {
        if ($contact->kind === 'company') {
            abort_if(DB::table('contact_relations as r')->join('contact_profiles as p', fn ($join) => $join->on('p.organisation_id', '=', 'r.organisation_id')->on('p.contact_id', '=', 'r.target_contact_id'))
                ->where('r.organisation_id', $context->organisationId)->where('r.source_contact_id', $contact->id)->where('r.type', 'branch')->whereNull('r.ended_at')->whereNull('p.archived_at')->exists(), 409, 'company_has_active_branches');
        }
        abort_if(DB::table('memberships')->where('organisation_id', $context->organisationId)->where('contact_id', $contact->id)->where('status', 'active')->exists(), 409, 'contact_has_active_access');
        abort_if(DB::table('contact_invitations')->where('organisation_id', $context->organisationId)->where('contact_id', $contact->id)->where('status', 'pending')->where('expires_at', '>', now())->exists(), 409, 'contact_has_pending_invitation');
        $members = DB::table('memberships')->where('organisation_id', $context->organisationId)->where('contact_id', $contact->id)->pluck('id')->all();
        abort_if(DB::table('employee_activations')->where('organisation_id', $context->organisationId)->whereIn('membership_id', $members)->where('status', 'pending')->where('expires_at', '>', now())->exists(), 409, 'contact_has_pending_invitation');
        $accounts = DB::table('contact_account_links')->where('organisation_id', $context->organisationId)->where('contact_id', $contact->id)->pluck('user_id')->all();
        abort_if(DB::table('control_onboardings')->where('organisation_id', $context->organisationId)->where('status', 'pending')->where('expires_at', '>', now())->where(fn (Builder $query) => $query->whereIn('user_id', $accounts)->orWhere('id', $contact->public_id))->exists(), 409, 'contact_has_pending_invitation');
    }

    private function query(ExecutionContext $context, string $kind, string $status): Builder
    {
        return DB::table('contacts as c')->join('contact_profiles as p', fn ($join) => $join->on('p.organisation_id', '=', 'c.organisation_id')->on('p.contact_id', '=', 'c.id'))
            ->leftJoin('contact_addresses as primary_address', fn ($join) => $join->on('primary_address.organisation_id', '=', 'c.organisation_id')->on('primary_address.contact_id', '=', 'c.id')->on('primary_address.id', '=', 'p.primary_address_id'))
            ->where('c.organisation_id', $context->organisationId)->when($kind !== '', fn (Builder $query) => $query->where('p.kind', $kind))
            ->when($status === 'active', fn (Builder $query) => $query->whereNull('p.archived_at'))->when($status === 'archived', fn (Builder $query) => $query->whereNotNull('p.archived_at'));
    }

    public function find(ExecutionContext $context, string $id): stdClass
    {
        abort_unless(Str::isUuid($id), 422);
        $row = $this->query($context, '', 'all')->where('c.public_id', $id)->first(['c.*', 'p.kind', 'p.name as catalog_name', 'p.archived_at', 'p.primary_address_id', 'primary_address.public_id as primary_public_id']);
        abort_unless($row !== null, 404);

        return $row;
    }

    /** @param array<string,mixed> $input */
    private function version(stdClass $row, array $input): void
    {
        abort_unless((int) $row->version === (int) $input['version'], 412, 'catalog_version_conflict');
    }

    private function label(stdClass $row): string
    {
        return $row->kind === 'person' ? trim(($row->first_name ?? '').' '.($row->last_name ?? '')) : (string) $row->catalog_name;
    }

    /** @return array{id:string,kind:string,displayName:string} */
    private function ref(stdClass $row): array
    {
        return ['id' => $row->public_id, 'kind' => $row->kind, 'displayName' => $this->label($row)];
    }

    /** @return array<string,mixed> */
    private function contact(stdClass $row): array
    {
        $addressId = $row->primary_public_id;

        return [...ContactData::project($row), ...$this->ref($row), 'name' => $row->catalog_name, 'archivedAt' => $this->timestamp($row->archived_at), 'primaryAddressId' => $addressId, 'profileComplete' => $row->kind === 'person' ? ContactData::complete($row) : ($row->catalog_name !== null && $addressId !== null)];
    }

    private function timestamp(?string $value): ?string
    {
        return $value === null ? null : CarbonImmutable::parse($value, 'UTC')->toIso8601ZuluString();
    }

    /** @return array<string,mixed> */
    private function address(stdClass $row): array
    {
        return ['id' => $row->public_id, 'label' => $row->label, 'purpose' => $row->purpose, 'street' => $row->street, 'number' => $row->number, 'postalCode' => $row->postal_code, 'city' => $row->city, 'country' => $row->country, 'version' => (int) $row->version];
    }

    /**
     * @param  array<string,mixed>  $input
     * @return array<string,mixed>
     */
    private function addressValues(array $input): array
    {
        return ['label' => $input['label'], 'purpose' => $input['purpose'], 'street' => $input['street'], 'number' => $input['number'], 'postal_code' => $input['postalCode'], 'city' => $input['city'], 'country' => $input['country']];
    }

    /** @return list<array{label:string,inverse:string}> */
    public function personalRelations(ExecutionContext $context): array
    {
        $this->authorization->require($context, 'core', 'core.contacts.relations.manage');

        return array_map(fn (string $type): array => [
            'label' => $this->relationLabel($type, true),
            'inverse' => $this->relationLabel($type, false),
        ], CatalogInput::PERSONAL_RELATIONS);
    }

    private function relationLabel(string $type, bool $forward): string
    {
        return match ($type) {
            'employee' => $forward ? 'Medewerker' : 'Werkt bij',
            'contact' => $forward ? 'Contactpersoon' : 'Contactpersoon bij',
            'billing' => $forward ? 'Facturatiecontact' : 'Facturatie voor',
            'branch' => $forward ? 'Vestiging' : 'Vestiging van',
            'personal' => 'Persoonlijke relatie',
            'spouse' => 'Echtgenoot/echtgenote',
            'father' => $forward ? 'Vader' : 'Kind',
            'mother' => $forward ? 'Moeder' : 'Kind',
            'son' => $forward ? 'Zoon' : 'Ouder',
            'daughter' => $forward ? 'Dochter' : 'Ouder',
            'brother' => $forward ? 'Broer' : 'Broer of zus',
            'sister' => $forward ? 'Zus' : 'Broer of zus',
            'sibling' => 'Broer of zus',
            default => 'Zakelijke partner',
        };
    }

    /** @return array<string,bool> */
    private function can(ExecutionContext $context): array
    {
        $result = [];
        foreach (['lookup' => 'lookup', 'create' => 'create', 'edit' => 'edit', 'manageAddresses' => 'addresses.manage', 'manageRelations' => 'relations.manage', 'archive' => 'archive'] as $key => $permission) {
            $result[$key] = $this->authorization->allows($context, 'core', 'core.contacts.'.$permission);
        }
        $result['viewAccess'] = $this->authorization->allows($context, 'core', 'core.users.view');

        return $result;
    }
}

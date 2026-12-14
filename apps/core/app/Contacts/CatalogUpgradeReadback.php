<?php

namespace App\Contacts;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;

/** Bounded rehearsal readback. Only aggregate digests/counts leave the database. */
final class CatalogUpgradeReadback
{
    public const MIGRATION = '2026_10_20_100000_create_contact_catalog';

    /** @return array<string,array{rows:int,digest:string,schema:string}> */
    public function baseline(): array
    {
        $tables = array_values(array_diff(Schema::getTableListing(Schema::getCurrentSchemaListing(), false), CatalogSchema::TABLES));

        return $this->snapshot($tables);
    }

    /** @return array<string,array{rows:int,digest:string,schema:string}> */
    public function catalogSnapshot(): array
    {
        return $this->snapshot(CatalogSchema::TABLES);
    }

    /**
     * @param  list<string>  $tables
     * @return array<string,array{rows:int,digest:string,schema:string}>
     */
    private function snapshot(array $tables): array
    {
        if (count($tables) > 256) {
            throw new RuntimeException('rehearsal_baseline_limit');
        }
        sort($tables, SORT_STRING);
        $snapshot = [];
        $total = 0;
        foreach ($tables as $table) {
            if (preg_match('/\A[a-z][a-z0-9_]{0,63}\z/D', $table) !== 1) {
                throw new RuntimeException('rehearsal_baseline_limit');
            }
            $columns = Schema::getColumns($table);
            $indexes = Schema::getIndexes($table);
            $foreign = Schema::getForeignKeys($table);
            foreach ([$columns, $indexes, $foreign] as $items) {
                if (count($items) > 1000) {
                    throw new RuntimeException('rehearsal_baseline_limit');
                }
            }
            usort($columns, fn (array $a, array $b) => $a['name'] <=> $b['name']);
            usort($indexes, fn (array $a, array $b) => serialize($a) <=> serialize($b));
            usort($foreign, fn (array $a, array $b) => serialize($a) <=> serialize($b));
            $query = DB::table($table)->select(array_column($columns, 'name'));
            if ($table === 'migrations') {
                $query->where('migration', '!=', self::MIGRATION);
            }
            // MySQL PDO buffers results: bound SQL before cursor() can allocate the result set.
            $query->limit(100001 - $total);
            $rows = [];
            foreach ($query->cursor() as $row) {
                if (++$total > 100000) {
                    throw new RuntimeException('rehearsal_baseline_limit');
                }
                $encoded = serialize((array) $row);
                if (strlen($encoded) > 1048576) {
                    throw new RuntimeException('rehearsal_baseline_limit');
                }
                $rows[] = hash('sha256', $encoded, true);
            }
            sort($rows, SORT_STRING);
            $snapshot[$table] = ['rows' => count($rows), 'digest' => hash('sha256', implode('', $rows)), 'schema' => hash('sha256', serialize([$columns, $indexes, $foreign]))];
        }

        return $snapshot;
    }

    /** This rehearsal supports the initial additive upgrade only, never adoption of unknown existing tables. */
    public function assertInitial(): void
    {
        (new ContactsSchema)->assertComplete();
        foreach (CatalogSchema::TABLES as $table) {
            if (Schema::hasTable($table)) {
                throw new RuntimeException('rehearsal_initial_state_required');
            }
        }
        if (DB::table('migrations')->where('migration', self::MIGRATION)->exists()) {
            throw new RuntimeException('rehearsal_initial_state_required');
        }
    }

    /** @return array{contacts:int,profiles:int,addresses:int,relations:int,receipts:int} */
    public function assertBackfill(): array
    {
        (new CatalogSchema)->assertComplete();
        $contacts = 0;
        $addresses = 0;
        $fields = ['street', 'number', 'postal_code', 'city', 'country'];
        foreach (DB::table('contacts')->orderBy('id')->limit(100001)->cursor() as $contact) {
            if (++$contacts > 100000) {
                throw new RuntimeException('rehearsal_baseline_limit');
            }
            $profile = DB::table('contact_profiles')->where('organisation_id', $contact->organisation_id)->where('contact_id', $contact->id)->first();
            if ($profile === null || $profile->kind !== 'person' || $profile->name !== null || $profile->archived_at !== null || $profile->created_at === null || $profile->updated_at === null) {
                throw new RuntimeException('rehearsal_backfill_mismatch');
            }
            $hasAddress = false;
            foreach ($fields as $field) {
                $value = $contact->{'address_'.$field};
                $hasAddress = $hasAddress || is_string($value) && trim($value) !== '';
            }
            if (! $hasAddress) {
                if ($profile->primary_address_id !== null) {
                    throw new RuntimeException('rehearsal_backfill_mismatch');
                }

                continue;
            }
            $address = DB::table('contact_addresses')->where('organisation_id', $contact->organisation_id)->where('contact_id', $contact->id)->where('id', $profile->primary_address_id)->first();
            if ($address === null || ! Str::isUuid($address->public_id) || $address->label !== 'Hoofdadres' || $address->purpose !== 'general' || (int) $address->version !== 1 || $address->created_at === null || $address->updated_at === null) {
                throw new RuntimeException('rehearsal_backfill_mismatch');
            }
            foreach ($fields as $field) {
                if ($contact->{'address_'.$field} !== $address->$field) {
                    throw new RuntimeException('rehearsal_backfill_mismatch');
                }
            }
            $addresses++;
        }
        $counts = ['contacts' => $contacts, 'profiles' => DB::table('contact_profiles')->count(), 'addresses' => DB::table('contact_addresses')->count(), 'relations' => DB::table('contact_relations')->count(), 'receipts' => DB::table('contact_catalog_receipts')->count()];
        if ($counts['profiles'] !== $contacts || $counts['addresses'] !== $addresses || $counts['relations'] !== 0 || $counts['receipts'] !== 0) {
            throw new RuntimeException('rehearsal_backfill_mismatch');
        }

        return $counts;
    }
}

<?php

namespace Tests\Feature;

use App\Contacts\ContactsSchema;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class ContactsSchemaTest extends TestCase
{
    protected function tearDown(): void
    {
        RefreshDatabaseState::$migrated = false;
        parent::tearDown();
    }

    private const MIGRATION = '2026_10_08_100000_create_core_contacts.php';

    private function base(): array
    {
        $this->assertTrue(app()->environment('testing'));
        $driver = DB::connection()->getDriverName();
        $this->assertTrue($driver === 'sqlite' && config('database.connections.sqlite.database') === ':memory:' || $driver === 'mysql' && config('database.connections.mysql.host') === '127.0.0.1' && config('database.connections.mysql.database') === 'kampilo_ci_core' && config('database.connections.mysql.username') === 'kampilo_ci' && (getenv('CI') === 'true' && (string) config('database.connections.mysql.port') === '3306'));
        $paths = array_values(array_map(fn ($path) => 'database/migrations/'.basename($path), array_filter(glob(database_path('migrations/*.php')), fn ($path) => ! in_array(basename($path), [
            self::MIGRATION,
            '2026_10_20_100000_create_contact_catalog.php',
            '2026_12_23_090000_create_contact_company_numbers.php',
        ], true))));
        $this->artisan('migrate:fresh', ['--path' => $paths, '--force' => true])->assertExitCode(0);
        $a = Organisation::query()->create(['name' => 'Synthetic old Contacts A']);
        $b = Organisation::query()->create(['name' => 'Synthetic old Contacts B']);
        $u = User::factory()->create(['phone' => 'private original phone', 'address_street' => 'private original street', 'two_factor_secret' => encrypt(Str::random(32)), 'two_factor_confirmed_at' => now()]);
        foreach ([$a, $b] as $index => $o) {
            $member = DB::table('memberships')->insertGetId(['organisation_id' => $o->id, 'public_id' => (string) Str::uuid7(), 'user_id' => $u->id, 'status' => $index === 0 ? 'active' : 'invited', 'first_name' => 'Recorded '.$index, 'last_name' => 'Synthetic', 'email' => 'tenant-'.$index.'@example.test', 'locale' => 'nl', 'version' => 4, 'created_at' => now(), 'updated_at' => now()]);
            $role = DB::table('organisation_roles')->insertGetId(['organisation_id' => $o->id, 'public_id' => (string) Str::uuid7(), 'name' => 'Recorded rights '.$index, 'status' => 'active', 'type' => 'system', 'is_protected' => true, 'system_type' => 'administrator', 'version' => 3, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('membership_roles')->insert(['organisation_id' => $o->id, 'membership_id' => $member, 'role_id' => $role]);
            DB::table('role_permissions')->insert(['organisation_id' => $o->id, 'role_id' => $role, 'permission' => 'core.users.view', 'effect' => 'ALLOW']);
            DB::table('delegation_limits')->insert(['organisation_id' => $o->id, 'user_id' => $u->id, 'permission' => 'core.users.view']);
        }

        return $this->original();
    }

    private function original(): array
    {
        $rows = [];
        foreach (['users', 'memberships', 'organisation_roles', 'membership_roles', 'role_permissions', 'delegation_limits'] as $table) {
            $rows[$table] = DB::table($table)->get()->map(function ($row) use ($table): array {
                $values = get_object_vars($row);
                if ($table === 'memberships') {
                    unset($values['contact_id']);
                }
                if ($table === 'organisation_roles') {
                    foreach (['app_id', 'app_role_key', 'app_role_preset_id', 'app_role_version', 'app_role_hash'] as $key) {
                        unset($values[$key]);
                    }
                }

                return $values;
            })->all();
        }

        return $rows;
    }

    private function assertPreserved(array $original): void
    {
        $this->assertSame($original, $this->original());
        $this->assertDatabaseCount('contacts', 2);
        $this->assertDatabaseCount('contact_account_links', 2);
        $this->assertSame(0, DB::table('memberships')->whereNull('contact_id')->count());
        foreach (DB::table('memberships')->get() as $member) {
            $c = DB::table('contacts')->where('id', $member->contact_id)->sole();
            $this->assertSame($member->organisation_id, $c->organisation_id);
            $this->assertSame($member->first_name, $c->first_name);
            $this->assertSame($member->email, $c->email);
            $this->assertNull($c->phone);
            $this->assertNull($c->address_street);
            $this->assertDatabaseHas('contact_account_links', ['organisation_id' => $member->organisation_id, 'user_id' => $member->user_id, 'contact_id' => $c->id, 'source' => 'recorded_membership', 'status' => $member->status === 'invited' ? 'pending' : 'active']);
        }
    }

    public function test_every_actual_forward_checkpoint_repairs_safely_and_preserves_recorded_ownership(): void
    {
        $original = $this->base();
        $points = [];
        (new ContactsSchema(function (string $point) use (&$points): void {
            $points[] = $point;
        }))->up();
        $this->assertPreserved($original);
        $this->assertNotEmpty($points);
        foreach (array_keys($points) as $cut) {
            if (DB::connection()->getDriverName() === 'mysql') {
                $this->resetOwnedContacts();
            } else {
                $original = $this->base();
            }
            fwrite(STDOUT, ' CONTACTS_PREFIX='.($cut + 1).'/'.count($points).' ');
            fflush(STDOUT);
            $seen = 0;
            try {
                (new ContactsSchema(function (string $point) use ($cut, &$seen): void {
                    if ($seen++ === $cut) {
                        throw new RuntimeException('SYNTHETIC_CONTACTS_FORWARD_INTERRUPTION');
                    }
                }))->up();
                $this->fail('Every real checkpoint must interrupt');
            } catch (RuntimeException $e) {
                $this->assertSame('SYNTHETIC_CONTACTS_FORWARD_INTERRUPTION', $e->getMessage());
            }
            $completedIds = Schema::hasTable('contacts') ? DB::table('contacts')->orderBy('id')->pluck('public_id', 'id')->all() : [];
            $schema = new ContactsSchema;
            $schema->up();
            $schema->assertComplete();
            $this->assertPreserved($original);
            foreach ($completedIds as $id => $publicId) {
                $this->assertDatabaseHas('contacts', ['id' => $id, 'public_id' => $publicId]);
            }
            $after = $this->original();
            $contacts = DB::table('contacts')->orderBy('id')->get()->toJson();
            $schema->up();
            $this->assertSame($after, $this->original());
            $this->assertSame($contacts, DB::table('contacts')->orderBy('id')->get()->toJson());
        }
        fwrite(STDOUT, '\nCONTACTS_FORWARD_CHECKPOINTS='.count($points).' DRIVER='.DB::connection()->getDriverName().'\n');
    }

    /** Remove only this slice's disposable fixture objects; never used by migration/production source. */
    private function resetOwnedContacts(): void
    {
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->assertSame('127.0.0.1', config('database.connections.mysql.host'));
        $this->assertSame('kampilo_ci_core', config('database.connections.mysql.database'));
        $this->assertSame('kampilo_ci', config('database.connections.mysql.username'));
        $this->assertTrue(app()->environment('testing'));
        $this->assertTrue(getenv('CI') === 'true' && (string) config('database.connections.mysql.port') === '3306');
        Schema::table('memberships', function (Blueprint $table): void {
            $table->dropForeign('membership_contact_account_owner');
            $table->dropIndex('membership_contact_account_owner');
            $table->dropColumn('contact_id');
        });
        Schema::table('organisation_roles', function (Blueprint $table): void {
            $table->dropUnique('contact_app_role_snapshot_once');
            $table->dropColumn(['app_id', 'app_role_key', 'app_role_preset_id', 'app_role_version', 'app_role_hash']);
        });
        foreach (['contact_invitation_deliveries', 'contact_invitations', 'contact_group_assignments', 'contact_account_links', 'contacts'] as $table) {
            Schema::drop($table);
        }
    }

    public function test_unexpected_owned_table_shape_fails_before_backfill(): void
    {
        $original = $this->base();
        (new ContactsSchema)->up();
        Schema::table('contacts', fn (Blueprint $t) => $t->string('unexpected_external_column')->nullable());
        $before = $this->original();
        try {
            (new ContactsSchema)->up();
            $this->fail('Unknown schema must reject');
        } catch (RuntimeException $e) {
            $this->assertSame('CONTACTS_SCHEMA_COLUMN_CONFLICT', $e->getMessage());
        }
        $this->assertSame($before, $this->original());
        $this->assertPreserved($original);
    }

    public function test_tenant_compound_contact_link_and_configured_group_relations_reject_cross_scope_rows(): void
    {
        $this->base();
        (new ContactsSchema)->up();
        $contacts = DB::table('contacts')->orderBy('id')->get();
        $role = DB::table('organisation_roles')->where('organisation_id', $contacts[1]->organisation_id)->value('id');
        try {
            DB::table('contact_group_assignments')->insert(['organisation_id' => $contacts[0]->organisation_id, 'contact_id' => $contacts[0]->id, 'role_id' => $role]);
            $this->fail('Cross-tenant role FK');
        } catch (QueryException) {
        }
        $this->assertDatabaseCount('contact_group_assignments', 0);
        try {
            DB::table('memberships')->where('contact_id', $contacts[0]->id)->update(['contact_id' => $contacts[1]->id]);
            $this->fail('Cross-tenant account Contact FK');
        } catch (QueryException) {
        }
        $this->assertDatabaseHas('memberships', ['organisation_id' => $contacts[0]->organisation_id, 'contact_id' => $contacts[0]->id]);
    }
}

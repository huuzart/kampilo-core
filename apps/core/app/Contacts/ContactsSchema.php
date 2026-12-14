<?php

namespace App\Contacts;

use Closure;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\ColumnDefinition;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Fluent;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Exact additive forward repair. No environment/HTTP failure hook and no destructive rollback.
 */
final class ContactsSchema
{
    public const TABLES = ['contacts', 'contact_account_links', 'contact_group_assignments', 'contact_invitations', 'contact_invitation_deliveries', 'memberships', 'organisation_roles'];

    /**
     * Test-only caller injection; normal migration construction has no checkpoint.
     *
     * @param  (Closure(string):void)|null  $checkpoint
     */
    public function __construct(private ?Closure $checkpoint = null) {}

    public function up(): void
    {
        $this->guardDriver();
        $definitions = $this->definitions();
        // Reject a conflicting existing shape before any forward step is attempted.
        foreach ($definitions as $table => $definition) {
            if (Schema::hasTable($table)) {
                $this->compare($table, $this->blueprint($table, $definition), true);
            }
        }
        foreach ($definitions as $table => $definition) {
            $blueprint = $this->blueprint($table, $definition);
            if (! Schema::hasTable($table)) {
                if (in_array($table, ['memberships', 'organisation_roles'], true)) {
                    throw new RuntimeException('CONTACTS_BASE_TABLE_MISSING');
                }
                foreach ($blueprint->toSql() as $number => $sql) {
                    DB::statement($sql);
                    $this->point($table.'.create.'.$number);
                }
            } else {
                $missing = $this->compare($table, $blueprint, true);
                foreach ($missing['columns'] as $column) {
                    $step = new Blueprint(DB::connection(), $table);
                    $attributes = $column->getAttributes();
                    $step->addColumn($attributes['type'], $attributes['name'], array_diff_key($attributes, ['type' => true, 'name' => true]));
                    foreach ($step->toSql() as $sql) {
                        DB::statement($sql);
                    }
                    $this->point($table.'.column.'.$column->get('name'));
                }
                foreach ($missing['commands'] as $command) {
                    $step = new Blueprint(DB::connection(), $table);
                    $attributes = $command->getAttributes();
                    if ($attributes['name'] === 'foreign') {
                        $step->foreign($attributes['columns'], $attributes['index'])->references($attributes['references'])->on($attributes['on'])->restrictOnDelete();
                    } else {
                        match ($attributes['name']) {
                            'primary' => $step->primary($attributes['columns'], $attributes['index']),
                            'unique' => $step->unique($attributes['columns'], $attributes['index']),
                            'index' => $step->index($attributes['columns'], $attributes['index']),
                            default => throw new RuntimeException('CONTACTS_SCHEMA_COMMAND_UNSUPPORTED'),
                        };
                    }
                    foreach ($step->toSql() as $sql) {
                        DB::statement($sql);
                    }
                    $this->point($table.'.'.$command->get('name').'.'.$command->get('index'));
                }
            }
            $this->compare($table, $this->blueprint($table, $definition), false);
        }
        $this->backfill();
        $this->assertComplete();
    }

    public function assertComplete(): void
    {
        $this->guardDriver();
        foreach ($this->definitions() as $table => $definition) {
            if (! Schema::hasTable($table)) {
                throw new RuntimeException('CONTACTS_SCHEMA_INCOMPLETE');
            }
            $this->compare($table, $this->blueprint($table, $definition), false);
        }
    }

    private function guardDriver(): void
    {
        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'sqlite'], true)) {
            throw new RuntimeException('CONTACTS_SCHEMA_DRIVER_UNSUPPORTED');
        }
    }

    /**
     * @param  Closure(Blueprint):void  $definition
     */
    private function blueprint(string $table, Closure $definition): Blueprint
    {
        $blueprint = new Blueprint(DB::connection(), $table);
        if (! in_array($table, ['memberships', 'organisation_roles'], true)) {
            $blueprint->create();
        }
        $definition($blueprint);
        $blueprint->toSql();

        return $blueprint;
    }

    /**
     * @return array{columns:list<ColumnDefinition>,commands:list<Fluent<string,mixed>>}
     */
    private function compare(string $table, Blueprint $blueprint, bool $allowMissing): array
    {
        $owned = ! in_array($table, ['memberships', 'organisation_roles'], true);
        $actualColumns = collect(Schema::getColumns($table))->keyBy('name');
        $expectedColumns = $blueprint->getColumns();
        $missingColumns = [];
        $names = array_map(fn (ColumnDefinition $column) => $column->get('name'), $expectedColumns);
        if ($owned && array_diff($actualColumns->keys()->all(), $names) !== []) {
            throw new RuntimeException('CONTACTS_SCHEMA_COLUMN_CONFLICT');
        }
        foreach ($expectedColumns as $column) {
            $actual = $actualColumns->get($column->get('name'));
            if ($actual === null) {
                if ($owned || ! $allowMissing) {
                    throw new RuntimeException('CONTACTS_SCHEMA_COLUMN_MISSING');
                } $missingColumns[] = $column;

                continue;
            }
            if (! $this->columnMatches($column, $actual)) {
                throw new RuntimeException('CONTACTS_SCHEMA_COLUMN_CONFLICT');
            }
        }
        $commands = array_values(array_filter($blueprint->getCommands(), fn ($command) => in_array($command->get('name'), ['primary', 'unique', 'index', 'foreign'], true)));
        foreach ($expectedColumns as $column) {
            if ($column->get('autoIncrement')) {
                $commands[] = new Fluent(['name' => 'primary', 'index' => 'primary', 'columns' => [$column->get('name')]]);
            }
        }
        $actualIndexes = Schema::getIndexes($table);
        $actualForeign = Schema::getForeignKeys($table);
        $missingCommands = [];
        foreach ($commands as $command) {
            $foreign = $command->get('name') === 'foreign';
            $found = false;
            foreach ($foreign ? $actualForeign : $actualIndexes as $actual) {
                $sameName = $foreign && DB::connection()->getDriverName() === 'sqlite' ? $actual['columns'] === $command->get('columns') : ($command->get('name') === 'primary' ? $actual['primary'] : strtolower($actual['name']) === strtolower($command->get('index')));
                if (! $sameName) {
                    continue;
                }
                if (! $this->commandMatches($command, $actual)) {
                    throw new RuntimeException('CONTACTS_SCHEMA_RELATION_CONFLICT');
                }
                $found = true;
            }
            if (! $found) {
                if (! $allowMissing) {
                    throw new RuntimeException('CONTACTS_SCHEMA_RELATION_MISSING');
                } $missingCommands[] = $command;
            }
        }
        foreach ($actualIndexes as $actual) {
            if (! $owned && array_intersect($actual['columns'], $names) === []) {
                continue;
            }
            $known = false;
            foreach ($commands as $command) {
                if ($command->get('name') !== 'foreign' && $this->commandMatches($command, $actual)) {
                    $known = true;
                    break;
                }
                // MySQL may add the exact supporting index for a declared foreign key.
                if ($command->get('name') === 'foreign' && ! $actual['unique'] && ! $actual['primary'] && $actual['columns'] === $command->get('columns') && strtolower($actual['name']) === strtolower($command->get('index'))) {
                    $known = true;
                    break;
                }
            }
            if (! $known) {
                throw new RuntimeException('CONTACTS_SCHEMA_INDEX_CONFLICT');
            }
        }
        foreach ($actualForeign as $actual) {
            if (! $owned && array_intersect($actual['columns'], $names) === []) {
                continue;
            }
            $known = false;
            foreach ($commands as $command) {
                if ($command->get('name') === 'foreign' && $this->commandMatches($command, $actual)) {
                    $known = true;
                    break;
                }
            }
            if (! $known) {
                throw new RuntimeException('CONTACTS_SCHEMA_FOREIGN_CONFLICT');
            }
        }

        return ['columns' => $missingColumns, 'commands' => $missingCommands];
    }

    /**
     * @param  array<string,mixed>  $actual
     */
    private function columnMatches(ColumnDefinition $column, array $actual): bool
    {
        $attributes = $column->getAttributes();
        $driver = DB::connection()->getDriverName();
        $type = $attributes['type'];
        $unsigned = $attributes['unsigned'] ?? false;
        $expected = $driver === 'sqlite' ? match ($type) {
            'bigInteger', 'integer' => 'integer', 'string', 'uuid', 'char' => 'varchar', 'timestamp' => 'datetime', 'text' => 'text', default => throw new RuntimeException('CONTACTS_SCHEMA_TYPE_UNSUPPORTED')
        } : match ($type) {
            'bigInteger' => 'bigint'.($unsigned ? ' unsigned' : ''), 'integer' => 'int'.($unsigned ? ' unsigned' : ''),
            'string' => 'varchar('.$attributes['length'].')', 'uuid' => 'char(36)', 'char' => 'char('.$attributes['length'].')', 'timestamp' => 'timestamp', 'text' => 'text', default => throw new RuntimeException('CONTACTS_SCHEMA_TYPE_UNSUPPORTED'),
        };
        $actualType = $driver === 'sqlite' ? $actual['type_name'] : preg_replace('/\b(bigint|int)\([0-9]+\)/', '$1', strtolower($actual['type']));

        return $actualType === $expected && $actual['nullable'] === (bool) ($attributes['nullable'] ?? false)
            && $this->normalDefault($actual['default']) === $this->normalDefault($attributes['default'] ?? null)
            && $actual['auto_increment'] === (bool) ($attributes['autoIncrement'] ?? false) && ($actual['generation'] ?? null) === null;
    }

    private function normalDefault(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if (! is_string($value) && ! is_int($value)) {
            throw new RuntimeException('CONTACTS_SCHEMA_DEFAULT_UNSUPPORTED');
        }

        return trim((string) $value, "'");
    }

    /**
     * @param  Fluent<string,mixed>  $command
     * @param  array<string,mixed>  $actual
     */
    private function commandMatches(Fluent $command, array $actual): bool
    {
        if ($actual['columns'] !== $command->get('columns')) {
            return false;
        }
        if ($command->get('name') === 'foreign') {
            return $actual['foreign_table'] === $command->get('on') && $actual['foreign_columns'] === (is_string($command->get('references')) ? [$command->get('references')] : $command->get('references')) && $actual['on_delete'] === 'restrict' && in_array($actual['on_update'], ['restrict', 'no action'], true)
                && (DB::connection()->getDriverName() === 'sqlite' || $actual['name'] === $command->get('index'));
        }

        return $actual['unique'] === in_array($command->get('name'), ['primary', 'unique'], true) && $actual['primary'] === ($command->get('name') === 'primary')
            && ($command->get('name') === 'primary' || strtolower($actual['name']) === strtolower($command->get('index')));
    }

    private function point(string $name): void
    {
        if ($this->checkpoint !== null) {
            ($this->checkpoint)($name);
        }
    }

    private function backfill(): void
    {
        DB::table('memberships')->whereNull('contact_id')->orderBy('id')->chunkById(200, function ($members): void {
            $this->point('backfill.before_batch');
            DB::transaction(function () use ($members): void {
                foreach ($members as $candidate) {
                    $member = DB::table('memberships')->where('id', $candidate->id)->where('organisation_id', $candidate->organisation_id)->whereNull('contact_id')->lockForUpdate()->first();
                    if ($member === null) {
                        continue;
                    }
                    if (DB::table('contact_account_links')->where('organisation_id', $member->organisation_id)->where('user_id', $member->user_id)->exists()) {
                        throw new RuntimeException('CONTACTS_BACKFILL_LINK_CONFLICT');
                    }
                    $id = DB::table('contacts')->insertGetId(['organisation_id' => $member->organisation_id, 'public_id' => (string) Str::uuid7(), 'first_name' => $member->first_name, 'last_name' => $member->last_name, 'email' => $member->email,
                        'locale' => $member->locale, 'version' => 1, 'created_at' => now(), 'updated_at' => now()]);
                    $this->point('backfill.after_contact');
                    DB::table('contact_account_links')->insert(['organisation_id' => $member->organisation_id, 'contact_id' => $id, 'user_id' => $member->user_id, 'status' => in_array($member->status, ['pending', 'invited'], true) ? 'pending' : 'active',
                        'source' => 'recorded_membership', 'created_at' => now(), 'updated_at' => now()]);
                    if (DB::table('memberships')->where('id', $member->id)->where('organisation_id', $member->organisation_id)->whereNull('contact_id')->update(['contact_id' => $id]) !== 1) {
                        throw new RuntimeException('CONTACTS_BACKFILL_MEMBERSHIP_CONFLICT');
                    }
                }
            });
            $this->point('backfill.after_batch');
        });
    }

    /**
     * @return array<string,Closure(Blueprint):void>
     */
    private function definitions(): array
    {
        return [
            'contacts' => static function (Blueprint $table): void {
                $table->id();
                $table->uuid('organisation_id');
                $table->uuid('public_id')->unique();
                $table->string('first_name', 100)->nullable();
                $table->string('last_name', 100)->nullable();
                $table->string('email', 254)->nullable();
                $table->string('phone', 40)->nullable();
                $table->string('address_street', 255)->nullable();
                $table->string('address_number', 40)->nullable();
                $table->string('address_postal_code', 32)->nullable();
                $table->string('address_city', 100)->nullable();
                $table->string('address_country', 100)->nullable();
                $table->string('locale', 3)->default('nl');
                $table->unsignedInteger('version')->default(1);
                $table->timestamps();
                $table->unique(['organisation_id', 'id'], 'contact_owner_identity');
                $table->foreign('organisation_id')->references('id')->on('organisations')->restrictOnDelete();
            },
            'contact_account_links' => static function (Blueprint $table): void {
                $table->uuid('organisation_id');
                $table->unsignedBigInteger('contact_id');
                $table->unsignedBigInteger('user_id');
                $table->string('status', 16)->default('pending');
                $table->string('source', 32);
                $table->timestamp('accepted_at')->nullable();
                $table->timestamps();
                $table->primary(['organisation_id', 'contact_id']);
                $table->unique(['organisation_id', 'user_id'], 'contact_account_once_per_tenant');
                $table->unique(['organisation_id', 'user_id', 'contact_id'], 'contact_account_owner_identity');
                $table->foreign(['organisation_id', 'contact_id'], 'contact_account_contact_owner')->references(['organisation_id', 'id'])->on('contacts')->restrictOnDelete();
                $table->foreign('user_id')->references('id')->on('users')->restrictOnDelete();
            },
            'contact_group_assignments' => static function (Blueprint $table): void {
                $table->uuid('organisation_id');
                $table->unsignedBigInteger('contact_id');
                $table->unsignedBigInteger('role_id');
                $table->timestamps();
                $table->primary(['organisation_id', 'contact_id', 'role_id']);
                $table->foreign(['organisation_id', 'contact_id'], 'configured_contact_group_owner')->references(['organisation_id', 'id'])->on('contacts')->restrictOnDelete();
                $table->foreign(['organisation_id', 'role_id'], 'configured_contact_role_owner')->references(['organisation_id', 'id'])->on('organisation_roles')->restrictOnDelete();
            },
            'contact_invitations' => static function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->uuid('organisation_id');
                $table->unsignedBigInteger('contact_id');
                $table->unsignedBigInteger('issuer_id');
                $table->unsignedBigInteger('issuer_credential_id')->nullable();
                $table->unsignedInteger('contact_version');
                $table->unsignedInteger('issuer_auth_version');
                $table->char('issuer_mfa_digest', 64);
                $table->string('email', 254);
                $table->char('groups_hash', 64);
                $table->string('status', 16)->default('pending');
                $table->unsignedBigInteger('accepted_user_id')->nullable();
                $table->timestamp('expires_at');
                $table->timestamp('accepted_at')->nullable();
                $table->timestamps();
                $table->foreign(['organisation_id', 'contact_id'], 'contact_invitation_owner')->references(['organisation_id', 'id'])->on('contacts')->restrictOnDelete();
                $table->foreign('issuer_id')->references('id')->on('users')->restrictOnDelete();
                $table->foreign('accepted_user_id')->references('id')->on('users')->restrictOnDelete();
                $table->index(['organisation_id', 'contact_id', 'status']);
                $table->unique(['organisation_id', 'id'], 'contact_invitation_tenant_identity');
            },
            'contact_invitation_deliveries' => static function (Blueprint $table): void {
                $table->uuid('invitation_id')->primary();
                $table->uuid('organisation_id');
                $table->text('encrypted_url')->nullable();
                $table->string('status', 24)->default('queued');
                $table->uuid('lease_owner')->nullable();
                $table->timestamp('lease_until')->nullable();
                $table->timestamp('attempted_at')->nullable();
                $table->timestamps();
                $table->foreign(['organisation_id', 'invitation_id'], 'contact_delivery_invitation_owner')->references(['organisation_id', 'id'])->on('contact_invitations')->restrictOnDelete();
            },
            'memberships' => static function (Blueprint $table): void {
                $table->unsignedBigInteger('contact_id')->nullable();
                $table->foreign(['organisation_id', 'user_id', 'contact_id'], 'membership_contact_account_owner')->references(['organisation_id', 'user_id', 'contact_id'])->on('contact_account_links')->restrictOnDelete();
            },
            'organisation_roles' => static function (Blueprint $table): void {
                $table->string('app_id', 80)->nullable();
                $table->string('app_role_key', 16)->nullable();
                $table->uuid('app_role_preset_id')->nullable();
                $table->unsignedInteger('app_role_version')->nullable();
                $table->char('app_role_hash', 64)->nullable();
                $table->unique(['organisation_id', 'app_role_preset_id', 'app_role_version'], 'contact_app_role_snapshot_once');
            },
        ];
    }
}

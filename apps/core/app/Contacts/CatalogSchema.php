<?php

namespace App\Contacts;

use Closure;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\ColumnDefinition;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Fluent;
use RuntimeException;

/** Additive catalog ownership; the original Contacts schema is deliberately untouched. */
final class CatalogSchema
{
    public const TABLES = ['contact_addresses', 'contact_profiles', 'contact_relations', 'contact_catalog_receipts'];

    /** @param (Closure(string):void)|null $checkpoint */
    public function __construct(private ?Closure $checkpoint = null) {}

    /** Read-only schema validation; this never repairs or backfills. */
    public function assertComplete(): void
    {
        $this->guardDriver();
        foreach ($this->definitions() as $table => $definition) {
            if (! Schema::hasTable($table)) {
                throw new RuntimeException('CONTACT_CATALOG_SCHEMA_INCOMPLETE');
            }
            $this->compare($table, $this->blueprint($table, $definition), false);
        }
    }

    public function up(): void
    {
        if (! Schema::hasTable('contacts')) {
            throw new RuntimeException('CONTACT_CATALOG_REQUIRES_CONTACTS');
        }
        $this->installTables($this->definitions());
        DB::table('contacts')->orderBy('id')->chunkById(100, function ($contacts): void {
            foreach ($contacts as $contact) {
                DB::transaction(function () use ($contact): void {
                    DB::table('organisations')->where('id', $contact->organisation_id)->lockForUpdate()->firstOrFail();
                    if (! DB::table('contact_profiles')->where('organisation_id', $contact->organisation_id)->where('contact_id', $contact->id)->exists()) {
                        (new CatalogProfiles)->initializePerson($contact->organisation_id, (int) $contact->id);
                    }
                });
                $this->point('backfill.contact');
            }
        });
        $this->point('complete');
    }

    /** Separate migration so historical profiles and their schema remain unchanged. */
    public function upCompanyNumbers(): void
    {
        if (! Schema::hasTable('contact_profiles')) {
            throw new RuntimeException('CONTACT_COMPANY_NUMBERS_REQUIRE_PROFILES');
        }
        $this->installTables([
            'contact_company_numbers' => static function (Blueprint $table): void {
                $table->uuid('organisation_id');
                $table->unsignedBigInteger('contact_id');
                $table->string('company_number', 40)->nullable();
                $table->string('vat_number', 40)->nullable();
                $table->primary(['organisation_id', 'contact_id']);
                $table->foreign(['organisation_id', 'contact_id'], 'catalog_company_profile_owner')
                    ->references(['organisation_id', 'contact_id'])->on('contact_profiles')->restrictOnDelete();
            },
        ]);
    }

    /** @param array<string,Closure(Blueprint):void> $tables */
    private function installTables(array $tables): void
    {
        $this->guardDriver();
        foreach ($tables as $table => $definition) {
            if (Schema::hasTable($table)) {
                $this->compare($table, $this->blueprint($table, $definition), true);
            }
        }
        foreach ($tables as $table => $definition) {
            $blueprint = $this->blueprint($table, $definition);
            if (! Schema::hasTable($table)) {
                foreach ($blueprint->toSql() as $number => $sql) {
                    DB::statement($sql);
                    $this->point('schema.'.$table.'.create.'.$number);
                }
            } else {
                $missing = $this->compare($table, $blueprint, true);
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
                            default => throw new RuntimeException('CONTACT_CATALOG_SCHEMA_COMMAND_UNSUPPORTED'),
                        };
                    }
                    foreach ($step->toSql() as $sql) {
                        DB::statement($sql);
                        $this->point('schema.'.$table.'.'.$command->get('name').'.'.$command->get('index'));
                    }
                }
            }
            $this->compare($table, $this->blueprint($table, $definition), false);
        }
    }

    private function guardDriver(): void
    {
        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'sqlite'], true)) {
            throw new RuntimeException('CONTACT_CATALOG_SCHEMA_DRIVER_UNSUPPORTED');
        }
    }

    /**
     * @param  Closure(Blueprint):void  $definition
     */
    private function blueprint(string $table, Closure $definition): Blueprint
    {
        $blueprint = new Blueprint(DB::connection(), $table);
        $blueprint->create();
        $definition($blueprint);
        $blueprint->toSql();

        return $blueprint;
    }

    /**
     * @return array{commands:list<Fluent<string,mixed>>}
     */
    private function compare(string $table, Blueprint $blueprint, bool $allowMissing): array
    {
        $actualColumns = collect(Schema::getColumns($table))->keyBy('name');
        $expectedColumns = $blueprint->getColumns();
        $names = array_map(fn (ColumnDefinition $column) => $column->get('name'), $expectedColumns);
        if (array_diff($actualColumns->keys()->all(), $names) !== []) {
            throw new RuntimeException('CONTACT_CATALOG_SCHEMA_COLUMN_CONFLICT');
        }
        foreach ($expectedColumns as $column) {
            $actual = $actualColumns->get($column->get('name'));
            if ($actual === null) {
                throw new RuntimeException('CONTACT_CATALOG_SCHEMA_COLUMN_MISSING');
            }
            if (! $this->columnMatches($column, $actual)) {
                throw new RuntimeException('CONTACT_CATALOG_SCHEMA_COLUMN_CONFLICT');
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
                    throw new RuntimeException('CONTACT_CATALOG_SCHEMA_RELATION_CONFLICT');
                }
                $found = true;
            }
            if (! $found) {
                if (! $allowMissing) {
                    throw new RuntimeException('CONTACT_CATALOG_SCHEMA_RELATION_MISSING');
                } $missingCommands[] = $command;
            }
        }
        foreach ($actualIndexes as $actual) {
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
                throw new RuntimeException('CONTACT_CATALOG_SCHEMA_INDEX_CONFLICT');
            }
        }
        foreach ($actualForeign as $actual) {
            $known = false;
            foreach ($commands as $command) {
                if ($command->get('name') === 'foreign' && $this->commandMatches($command, $actual)) {
                    $known = true;
                    break;
                }
            }
            if (! $known) {
                throw new RuntimeException('CONTACT_CATALOG_SCHEMA_FOREIGN_CONFLICT');
            }
        }

        return ['commands' => $missingCommands];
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
            'bigInteger', 'integer' => 'integer', 'string', 'uuid', 'char' => 'varchar', 'timestamp' => 'datetime', 'date' => 'date', 'text' => 'text', default => throw new RuntimeException('CONTACT_CATALOG_SCHEMA_TYPE_UNSUPPORTED')
        } : match ($type) {
            'bigInteger' => 'bigint'.($unsigned ? ' unsigned' : ''), 'integer' => 'int'.($unsigned ? ' unsigned' : ''),
            'string' => 'varchar('.$attributes['length'].')', 'uuid' => 'char(36)', 'char' => 'char('.$attributes['length'].')', 'timestamp' => 'timestamp', 'date' => 'date', 'text' => 'text', default => throw new RuntimeException('CONTACT_CATALOG_SCHEMA_TYPE_UNSUPPORTED'),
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
            throw new RuntimeException('CONTACT_CATALOG_SCHEMA_DEFAULT_UNSUPPORTED');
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

    private function point(string $point): void
    {
        if ($this->checkpoint !== null) {
            ($this->checkpoint)($point);
        }
    }

    /** @return array<string,Closure(Blueprint):void> */
    private function definitions(): array
    {
        return [
            'contact_addresses' => static function (Blueprint $table): void {
                $table->id();
                $table->uuid('organisation_id');
                $table->uuid('public_id')->unique();
                $table->unsignedBigInteger('contact_id');
                $table->string('label', 100);
                $table->string('purpose', 16);
                $table->string('street', 255)->nullable();
                $table->string('number', 40)->nullable();
                $table->string('postal_code', 32)->nullable();
                $table->string('city', 100)->nullable();
                $table->string('country', 100)->nullable();
                $table->unsignedInteger('version')->default(1);
                $table->timestamps();
                $table->unique(['organisation_id', 'contact_id', 'id'], 'catalog_address_owner_identity');
                $table->foreign(['organisation_id', 'contact_id'], 'catalog_address_contact_owner')->references(['organisation_id', 'id'])->on('contacts')->restrictOnDelete();
            },
            'contact_profiles' => static function (Blueprint $table): void {
                $table->uuid('organisation_id');
                $table->unsignedBigInteger('contact_id');
                $table->string('kind', 16);
                $table->string('name', 255)->nullable();
                $table->timestamp('archived_at')->nullable();
                $table->unsignedBigInteger('primary_address_id')->nullable();
                $table->timestamps();
                $table->primary(['organisation_id', 'contact_id']);
                $table->foreign(['organisation_id', 'contact_id'], 'catalog_profile_contact_owner')->references(['organisation_id', 'id'])->on('contacts')->restrictOnDelete();
                $table->foreign(['organisation_id', 'contact_id', 'primary_address_id'], 'catalog_primary_address_owner')->references(['organisation_id', 'contact_id', 'id'])->on('contact_addresses')->restrictOnDelete();
            },
            'contact_relations' => static function (Blueprint $table): void {
                $table->id();
                $table->uuid('organisation_id');
                $table->uuid('public_id')->unique();
                $table->unsignedBigInteger('source_contact_id');
                $table->unsignedBigInteger('target_contact_id');
                $table->string('type', 24);
                $table->string('function', 160)->nullable();
                $table->timestamp('started_at')->nullable();
                $table->timestamp('ended_at')->nullable();
                $table->char('open_key', 64)->nullable();
                $table->unsignedInteger('version')->default(1);
                $table->timestamps();
                $table->unique(['organisation_id', 'open_key'], 'catalog_relation_open_once');
                $table->index(['organisation_id', 'source_contact_id', 'target_contact_id', 'type'], 'catalog_relation_pair');
                $table->foreign(['organisation_id', 'source_contact_id'], 'catalog_relation_source_owner')->references(['organisation_id', 'id'])->on('contacts')->restrictOnDelete();
                $table->foreign(['organisation_id', 'target_contact_id'], 'catalog_relation_target_owner')->references(['organisation_id', 'id'])->on('contacts')->restrictOnDelete();
            },
            'contact_catalog_receipts' => static function (Blueprint $table): void {
                $table->id();
                $table->uuid('organisation_id');
                $table->unsignedBigInteger('actor_id');
                $table->string('operation', 48);
                $table->char('key_hash', 64);
                $table->char('payload_hash', 64);
                $table->text('result_json');
                $table->timestamps();
                $table->unique(['organisation_id', 'actor_id', 'operation', 'key_hash'], 'catalog_operation_once');
                $table->foreign('organisation_id')->references('id')->on('organisations')->restrictOnDelete();
                $table->foreign('actor_id')->references('id')->on('users')->restrictOnDelete();
            },
        ];
    }
}

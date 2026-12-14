<?php

namespace App\Installation;

use App\Concerns\ProfileValidationRules;
use App\Models\User;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Kampilo\Contracts\Database\CombellDatabaseTls;
use Kampilo\Contracts\Database\CombellFirstInstall;
use RuntimeException;

final class InstallationService
{
    use ProfileValidationRules;

    public function __construct(private readonly BootstrapFiles $files) {}

    /** @return array{state: string, expiresAt: ?string} */
    public function status(): array
    {
        if (config('installation.enabled') !== true || (PHP_SAPI !== 'cli' && $this->isLiveTarget())) {
            return ['state' => 'unavailable', 'expiresAt' => null];
        }
        try {
            $marker = $this->marker();
            if ($marker !== null) {
                return ['state' => $marker === 'installed' ? 'installed' : 'interrupted', 'expiresAt' => null];
            }
            $journal = $this->files->journal();
            if ($journal === null) {
                return ['state' => 'locked', 'expiresAt' => null];
            }
            if ($journal['phase'] !== 'prepared' || ! $this->keyMatches($journal)) {
                return ['state' => 'interrupted', 'expiresAt' => null];
            }
            if (! $this->emptyDatabase()) {
                return ['state' => 'interrupted', 'expiresAt' => null];
            }
            $expires = Carbon::parse($journal['expires_at']);

            return ['state' => $expires->isFuture() ? 'prepared' : 'expired', 'expiresAt' => $expires->toIso8601String()];
        } catch (\Throwable) {
            return ['state' => 'unavailable', 'expiresAt' => null];
        }
    }

    public function prepare(string $secretFile): void
    {
        $this->enabled();
        $this->serialized(function () use ($secretFile): void {
            if ($this->marker() !== null || ! $this->emptyDatabase()) {
                throw new BootstrapFailure('database_not_empty');
            }
            if ($this->files->journal() !== null) {
                // No automatic rotation, resume or first-visitor reset, including expired preparation.
                throw new BootstrapFailure('already_prepared');
            }
            $secret = Str::random(64);
            $minutes = config('installation.expires_minutes');
            if (! is_int($minutes) || $minutes < 1 || $minutes > 60) {
                throw new BootstrapFailure('invalid_installation_configuration');
            }
            $journal = [
                'schema' => 1,
                'instance_id' => (string) Str::uuid(),
                'phase' => 'prepared',
                'bootstrap_hash' => Hash::make($secret),
                'expires_at' => now()->addMinutes($minutes)->toIso8601String(),
                'key_fingerprint' => $this->keyFingerprint(),
            ];
            $this->files->publishSecret($secretFile, $secret);
            try {
                $this->files->store($journal);
            } catch (\Throwable $error) {
                // Only our newly exclusively-created file is removed; never an existing credential.
                if (is_file($secretFile) && ! is_link($secretFile)) {
                    @unlink($secretFile);
                }
                throw $error;
            }
            unset($secret);
        });
    }

    /** @param array<string, mixed> $identity */
    public function install(#[\SensitiveParameter] string $bootstrapSecret, #[\SensitiveParameter] array $identity): void
    {
        $this->enabled();
        $this->serialized(function () use ($bootstrapSecret, $identity): void {
            if ($this->marker() !== null || ! $this->emptyDatabase()) {
                throw new BootstrapFailure('database_not_empty');
            }
            $journal = $this->files->journal();
            if ($journal === null || $journal['phase'] !== 'prepared' || ! $this->keyMatches($journal)
                || ! Carbon::parse($journal['expires_at'])->isFuture()
                || strlen($bootstrapSecret) !== 64 || ! is_string($journal['bootstrap_hash'] ?? null)
                || ! Hash::check($bootstrapSecret, $journal['bootstrap_hash'])) {
                throw new BootstrapFailure('bootstrap_rejected');
            }
            if (array_diff(array_keys($identity), ['name', 'first_name', 'email', 'address_street', 'address_number', 'address_postal_code', 'address_city', 'address_country', 'phone', 'password', 'password_confirmation']) !== []) {
                throw new BootstrapFailure('input_not_allowed');
            }
            $validated = Validator::make($identity, [
                'name' => ['required', 'string', 'max:120'],
                'email' => ['required', 'string', 'email', 'max:254'],
                ...$this->contactRules(),
                'password' => ['required', 'string', 'confirmed', Password::min(12), 'max:128'],
            ])->validate();
            try {
                // Prove framework hashing before any DDL, including unsupported/null-byte inputs.
                $validated['password'] = Hash::make($validated['password']);
            } catch (\Throwable) {
                throw ValidationException::withMessages(['password' => 'Wachtwoord kan niet veilig worden verwerkt. Kies een ander wachtwoord.']);
            }
            if ($this->isLiveTarget()) {
                $this->verifyFirstInstallDatabase();
                DB::connection()->setReconnector(static function (): never {
                    throw new BootstrapFailure('live_first_install_reconnect_refused');
                });
            }

            // Durable before the first DDL. A crash leaves an interrupted state, never a retrying installer.
            $journal['phase'] = 'migrating';
            unset($journal['bootstrap_hash']);
            $this->files->store($journal);
            try {
                if (Artisan::call('migrate', ['--force' => true, '--no-interaction' => true]) !== 0) {
                    throw new BootstrapFailure('schema_installation_failed');
                }
                $journal['phase'] = 'schema_ready';
                $this->files->store($journal);
                DB::transaction(function () use ($validated, $journal): void {
                    $marker = DB::table('system_installations')->where('id', 1)->lockForUpdate()->first();
                    if ($marker === null || $marker->state !== 'incomplete' || DB::table('users')->exists()) {
                        throw new BootstrapFailure('installation_state_conflict');
                    }
                    $administrator = User::query()->create([
                        ...array_intersect_key($validated, array_flip(['name', 'first_name', 'address_street', 'address_number', 'address_postal_code', 'address_city', 'address_country', 'phone'])),
                        'email' => Str::lower($validated['email']),
                        'password' => $validated['password'],
                    ]);
                    DB::table('system_installations')->where('id', 1)->update([
                        'state' => 'installed',
                        'instance_id' => $journal['instance_id'],
                        'administrator_id' => $administrator->id,
                        'installed_at' => now(),
                        'updated_at' => now(),
                    ]);
                });
                $journal['phase'] = 'installed';
                $this->files->store($journal);
            } catch (\Throwable) {
                // MySQL DDL may have committed. No destructive retry, drop or claimed schema rollback.
                $journal['phase'] = 'interrupted';
                try {
                    $this->files->store($journal);
                } catch (\Throwable) {
                    // The previous durable migrating/schema_ready state also refuses reinitialisation.
                }
                throw new BootstrapFailure('installation_interrupted');
            }
        });
    }

    /** @param array<string, mixed> $identity */
    public function installFromFile(string $secretFile, #[\SensitiveParameter] array $identity): void
    {
        $this->install($this->files->readSecret($secretFile), $identity);
    }

    private function enabled(): void
    {
        if (config('installation.enabled') !== true || (PHP_SAPI !== 'cli' && $this->isLiveTarget())) {
            throw new BootstrapFailure('installation_disabled');
        }
        $this->keyFingerprint();
    }

    private function keyFingerprint(): string
    {
        $key = config('app.key');
        if (! is_string($key) || $key === '') {
            throw new BootstrapFailure('application_key_required');
        }
        // Resolve the framework encrypter to validate the existing key; never generate or replace it.
        app('encrypter');

        return hash('sha256', $key);
    }

    /** @param array<string, mixed> $journal */
    private function keyMatches(array $journal): bool
    {
        return is_string($journal['key_fingerprint'] ?? null)
            && hash_equals($this->keyFingerprint(), $journal['key_fingerprint']);
    }

    private function marker(): ?string
    {
        if (! Schema::hasTable('system_installations')) {
            return null;
        }
        $state = DB::table('system_installations')->where('id', 1)->value('state');

        return $state === 'installed' ? 'installed' : 'incomplete';
    }

    /** @return string|array{databaseServerIdentity: string, marker: string, administratorCount: int, ledger: array<string, int>} */
    public function verifyFirstInstallDatabase(bool $empty = true): string|array
    {
        if (PHP_SAPI !== 'cli' || ! $this->isLiveTarget()) {
            throw new BootstrapFailure('live_first_install_target_refused');
        }

        $connection = DB::connection();
        try {
            $pdo = $connection->getPdo();
            $identity = CombellFirstInstall::verify(
                'core',
                config('app.url'),
                $connection->getConfig(),
                $pdo,
                config('installation.database_principal'),
                config('installation.database_grants_sha256'),
                $empty,
            );

            return $empty ? $identity : CombellFirstInstall::readInstalled('core', $pdo, $identity);
        } catch (RuntimeException $error) {
            $category = $error->getMessage();
            if (in_array($category, [
                'FIRST_INSTALL_LEDGER_REFUSED',
                'FIRST_INSTALL_MARKER_REFUSED',
                'FIRST_INSTALL_DATABASE_EVIDENCE_REQUIRED',
                'FIRST_INSTALL_DATABASE_PRINCIPAL_REFUSED',
                'FIRST_INSTALL_DATABASE_GRANTS_REFUSED',
                'FIRST_INSTALL_DATABASE_VISIBILITY_UNPROVEN',
                'FIRST_INSTALL_DATABASE_NOT_EMPTY_OR_UNOBSERVED',
                'DATABASE_TLS_CONFIGURATION_REQUIRED',
                'DATABASE_TLS_CONNECTION_REFUSED',
                'DATABASE_SESSION_IDENTITY_REFUSED',
            ], true)) {
                throw new BootstrapFailure(strtolower($category));
            }

            throw new BootstrapFailure('live_first_install_database_unavailable');
        }
    }

    private function isLiveTarget(): bool
    {
        return CombellDatabaseTls::referencesLiveTarget(config('app.url'), DB::connection()->getConfig());
    }

    private function emptyDatabase(): bool
    {
        $driver = DB::connection()->getDriverName();
        if (! in_array($driver, ['sqlite', 'mysql'], true)) {
            throw new BootstrapFailure('database_profile_not_supported');
        }
        $schemas = Schema::getCurrentSchemaListing();
        if (Schema::getTables($schemas) !== [] || Schema::getViews($schemas) !== []) {
            return false;
        }
        if ($driver === 'mysql') {
            $routine = DB::selectOne('SELECT COUNT(*) AS total FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE()');
            $event = DB::selectOne('SELECT COUNT(*) AS total FROM information_schema.EVENTS WHERE EVENT_SCHEMA = DATABASE()');
            if ($routine === null || $event === null || (int) $routine->total !== 0 || (int) $event->total !== 0) {
                return false;
            }
        }

        return true;
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $operation
     * @return T
     */
    private function serialized(Closure $operation): mixed
    {
        return $this->files->locked(function () use ($operation): mixed {
            if (DB::connection()->getDriverName() !== 'mysql') {
                return $operation();
            }
            $database = DB::connection()->getDatabaseName();
            $name = 'kampilo-bootstrap-'.substr(hash('sha256', $database), 0, 40);
            $result = DB::selectOne('SELECT GET_LOCK(?, 0) AS acquired', [$name], false);
            if ($result === null || (int) $result->acquired !== 1) {
                throw new BootstrapFailure('bootstrap_busy');
            }
            try {
                return $operation();
            } finally {
                DB::selectOne('SELECT RELEASE_LOCK(?) AS released', [$name], false);
            }
        });
    }
}

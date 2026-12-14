<?php

namespace Kampilo\Contracts\Database;

use PDO;
use RuntimeException;
use SensitiveParameter;

final class CombellFirstInstall
{
    /** @param array<string, mixed> $connection */
    public static function verify(
        string $application,
        mixed $origin,
        #[SensitiveParameter] array $connection,
        PDO $pdo,
        mixed $expectedPrincipal,
        mixed $expectedGrantsSha256,
        bool $empty = true,
    ): string {
        $mode = CombellDatabaseTls::liveModeFor($application, $origin, $connection);
        if ($mode === null || isset($connection['read']) || isset($connection['write'])
            || ! is_string($expectedPrincipal)
            || ! is_string($expectedGrantsSha256)
            || preg_match('/\A[a-f0-9]{64}\z/D', $expectedGrantsSha256) !== 1) {
            throw new RuntimeException('FIRST_INSTALL_DATABASE_EVIDENCE_REQUIRED');
        }

        $database = (string) $connection['database'];
        $principal = CombellDatabaseTls::sessionPrincipal($pdo, $database, (string) $connection['username']);
        $role = $pdo->query('SELECT CURRENT_ROLE()');
        if (! hash_equals($expectedPrincipal, $principal) || $role === false || $role->fetchColumn() !== 'NONE') {
            throw new RuntimeException('FIRST_INSTALL_DATABASE_PRINCIPAL_REFUSED');
        }

        $grants = $pdo->query('SHOW GRANTS FOR CURRENT_USER');
        if ($grants === false) {
            throw new RuntimeException('FIRST_INSTALL_DATABASE_GRANTS_REFUSED');
        }
        self::assertGrants($database, $grants->fetchAll(PDO::FETCH_COLUMN), $expectedGrantsSha256);

        if (! $empty) {
            return CombellDatabaseTls::serverIdentity($mode);
        }

        $statement = $pdo->query(<<<'SQL'
            SELECT
              (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()),
              (SELECT COUNT(*) FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE()),
              (SELECT COUNT(*) FROM information_schema.EVENTS WHERE EVENT_SCHEMA = DATABASE()),
              (SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE()),
              (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'migrations')
            SQL);
        self::assertEmpty($statement === false ? false : $statement->fetch(PDO::FETCH_NUM));

        return CombellDatabaseTls::serverIdentity($mode);
    }

    /**
     * @return array{databaseServerIdentity: string, marker: string, administratorCount: int, ledger: array<string, int>}
     */
    public static function readInstalled(string $application, PDO $pdo, string $identity): array
    {
        $table = match ($application) {
            'core' => 'system_installations',
            default => throw new RuntimeException('FIRST_INSTALL_MARKER_REFUSED'),
        };
        $statement = $pdo->query("SELECT i.state, (SELECT COUNT(*) FROM users) FROM {$table} i JOIN users u ON u.id = i.administrator_id WHERE i.id = 1 AND i.installed_at IS NOT NULL");
        $row = $statement === false ? false : $statement->fetch(PDO::FETCH_NUM);
        if (! is_array($row) || ($row[0] ?? null) !== 'installed' || ! in_array($row[1] ?? null, [1, '1'], true)) {
            throw new RuntimeException('FIRST_INSTALL_MARKER_REFUSED');
        }

        $statement = $pdo->query('SELECT migration, batch FROM migrations ORDER BY BINARY migration LIMIT 28');
        if ($statement === false) {
            throw new RuntimeException('FIRST_INSTALL_LEDGER_REFUSED');
        }
        $ledger = [];
        while (($entry = $statement->fetch(PDO::FETCH_NUM)) !== false) {
            [$migration, $batch] = $entry;
            if (! is_string($migration) || preg_match('/\A\d{4}_\d{2}_\d{2}_\d{6}_[a-z0-9_]+\z/D', $migration) !== 1
                || isset($ledger[$migration]) || ! in_array($batch, [1, '1'], true)) {
                throw new RuntimeException('FIRST_INSTALL_LEDGER_REFUSED');
            }
            $ledger[$migration] = 1;
        }
        if (count($ledger) !== 27) {
            throw new RuntimeException('FIRST_INSTALL_LEDGER_REFUSED');
        }

        return ['databaseServerIdentity' => $identity, 'marker' => 'INSTALLED', 'administratorCount' => 1, 'ledger' => $ledger];
    }

    /** @param list<string> $grants */
    public static function assertGrants(string $database, array $grants, string $expectedSha256): void
    {
        sort($grants, SORT_STRING);
        if ($grants === [] || ! hash_equals($expectedSha256, hash('sha256', json_encode($grants, JSON_THROW_ON_ERROR)))) {
            throw new RuntimeException('FIRST_INSTALL_DATABASE_GRANTS_REFUSED');
        }

        // Require schema privileges that make every listed object type visible.
        $quoted = chr(96);
        $scope = 'GRANT ALL PRIVILEGES ON '.$quoted;
        foreach ($grants as $grant) {
            if (str_starts_with($grant, $scope.$database.$quoted.'.* TO ')
                || str_starts_with($grant, $scope.str_replace('_', '\\_', $database).$quoted.'.* TO ')) {
                return;
            }
        }
        throw new RuntimeException('FIRST_INSTALL_DATABASE_VISIBILITY_UNPROVEN');
    }

    public static function assertEmpty(mixed $counts): void
    {
        if ($counts !== [0, 0, 0, 0, 0] && $counts !== ['0', '0', '0', '0', '0']) {
            throw new RuntimeException('FIRST_INSTALL_DATABASE_NOT_EMPTY_OR_UNOBSERVED');
        }
    }
}

<?php

namespace Tests\Unit;

use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Foundation\Application;
use Kampilo\Contracts\Database\CombellDatabaseTls;
use PDO;
use Pdo\Mysql;
use PDOStatement;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class CombellTlsPatchTest extends TestCase
{
    /** @return array<string, array{string, mixed, bool}> */
    public static function versions(): array
    {
        return [
            'baseline' => ['8.4.28', 'mysqlnd 8.4.28', true],
            'security update' => ['8.4.29', 'mysqlnd 8.4.29', true],
            'future patch' => ['8.4.40', 'mysqlnd 8.4.40', true],
            'older patch' => ['8.4.27', 'mysqlnd 8.4.27', false],
            'other minor' => ['8.5.0', 'mysqlnd 8.5.0', false],
            'different major' => ['9.4.29', 'mysqlnd 9.4.29', false],
            'release candidate' => ['8.4.30RC1', 'mysqlnd 8.4.30RC1', false],
            'development build' => ['8.4.30-dev', 'mysqlnd 8.4.30-dev', false],
            'incomplete' => ['8.4', 'mysqlnd 8.4', false],
            'noncanonical' => ['8.4.029', 'mysqlnd 8.4.029', false],
            'different driver' => ['8.4.29', 'libmysql 8.4.29', false],
            'older client' => ['8.4.29', 'mysqlnd 8.4.28', false],
            'newer client' => ['8.4.28', 'mysqlnd 8.4.29', false],
            'unavailable' => ['8.4.29', false, false],
            'malformed' => ['8.4.29', "mysqlnd 8.4.29\n", false],
        ];
    }

    #[DataProvider('versions')]
    public function test_patch_compatibility(string $php, mixed $client, bool $supported): void
    {
        self::assertSame($supported, CombellDatabaseTls::supportsVersions($php, $client));
    }

    public function test_rejects_mismatched_client_before_any_query(): void
    {
        $pdo = $this->createMock(PDO::class);
        $pdo->expects($this->once())->method('getAttribute')->with(PDO::ATTR_CLIENT_VERSION)->willReturn('mysqlnd 8.5.0');
        $pdo->expects($this->never())->method('query');
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('DATABASE_TLS_CONFIGURATION_REQUIRED');
        CombellDatabaseTls::sessionPrincipal($pdo, 'sample', 'sample');
    }

    public function test_rejects_an_unencrypted_session_before_identity_or_application_queries(): void
    {
        $pdo = $this->createMock(PDO::class);
        $pdo->expects($this->once())->method('getAttribute')->with(PDO::ATTR_CLIENT_VERSION)->willReturn('mysqlnd '.PHP_VERSION);
        $status = $this->createMock(PDOStatement::class);
        $status->expects($this->once())->method('fetchColumn')->with(1)->willReturn('');
        $pdo->expects($this->once())->method('query')->with("SHOW SESSION STATUS LIKE 'Ssl_cipher'")->willReturn($status);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('DATABASE_TLS_ENCRYPTION_REQUIRED');
        CombellDatabaseTls::sessionPrincipal($pdo, 'sample', 'sample');
    }

    public function test_verified_tls_session_on_the_disposable_mysql_service(): void
    {
        $database = 'kampilo_ci_core';
        $password = getenv('DB_PASSWORD');
        if (getenv('GITHUB_ACTIONS') !== 'true') {
            self::markTestSkipped('Requires the disposable MySQL service on GitHub Actions.');
        }

        self::assertTrue(CombellDatabaseTls::supportsRequiredTls());
        self::assertSame($database, getenv('DB_DATABASE'));
        self::assertIsString($password);
        self::assertNotSame('', $password);
        $options = CombellDatabaseTls::options(CombellDatabaseTls::MANAGED, '/etc/ssl/certs/ca-certificates.crt');
        $pdo = new PDO('mysql:host=127.0.0.1;port=3306;dbname='.$database, 'kampilo_ci', $password, $options);
        self::assertStringStartsWith('kampilo_ci@', CombellDatabaseTls::sessionPrincipal($pdo, $database, 'kampilo_ci'));
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('DATABASE_SESSION_IDENTITY_REFUSED');
        CombellDatabaseTls::sessionPrincipal($pdo, 'other_database', 'kampilo_ci');
    }

    /** @return array<string, array{string, mixed, ?string}> */
    public static function proxyCases(): array
    {
        return [
            'managed Core DEV proxy' => ['dev', '', null],
            'managed live endpoint' => ['live', '', 'DATABASE_TLS_ENCRYPTION_REQUIRED'],
            'missing status row' => ['dev', false, 'DATABASE_TLS_ENCRYPTION_REQUIRED'],
            'null status' => ['dev', null, 'DATABASE_TLS_ENCRYPTION_REQUIRED'],
            'malformed status' => ['dev', '  ', 'DATABASE_TLS_ENCRYPTION_REQUIRED'],
        ];
    }

    #[DataProvider('proxyCases')]
    public function test_proxy_evidence_is_bound_to_the_new_managed_dev_connection(string $stage, mixed $cipher, ?string $failure): void
    {
        if (getenv('GITHUB_ACTIONS') !== 'true') {
            self::markTestSkipped('Requires the disposable MySQL service on GitHub Actions.');
        }

        $database = 'kampilo_ci_core';
        $user = 'kampilo_ci';
        $origin = 'https://core.example.test';
        $ca = '/etc/ssl/certs/ca-certificates.crt';
        $config = [
            'driver' => 'mysql', 'host' => '127.0.0.1', 'port' => 3306,
            'database' => $database, 'username' => $user, 'password' => getenv('DB_PASSWORD'),
        ];
        self::assertSame($database, getenv('DB_DATABASE'));
        self::assertTrue(CombellDatabaseTls::options(CombellDatabaseTls::STRICT, $ca)[Mysql::ATTR_SSL_VERIFY_SERVER_CERT]);
        $profile = tempnam(sys_get_temp_dir(), 'core-tls-');
        self::assertIsString($profile);
        $previous = Container::getInstance();
        try {
            self::assertTrue(chmod($profile, 0600));
            file_put_contents($profile, json_encode([
                'stage' => $stage, 'origin' => $origin, 'host' => $config['host'],
                'database' => $database, 'username' => $user,
            ], JSON_THROW_ON_ERROR));
            $app = new Application(dirname(__DIR__, 2));
            $app->instance('config', new Repository(['database' => ['target_profile' => $profile]]));
            $mode = CombellDatabaseTls::modeFor('core', $origin, $config);
            self::assertSame(CombellDatabaseTls::MANAGED, $mode);
            $pdo = CombellDatabaseTls::open('core', $origin, $mode, $config, $ca)['connection'];
            self::assertFalse($pdo->getAttribute(PDO::ATTR_PERSISTENT));
            self::assertTrue($pdo->setAttribute(PDO::ATTR_STATEMENT_CLASS, [ProxyStatusStatement::class, [$cipher]]));
            if ($failure !== null) {
                $this->expectException(RuntimeException::class);
                $this->expectExceptionMessage($failure);
                CombellDatabaseTls::sessionPrincipal($pdo, $database, $user);

                return;
            }

            self::assertStringStartsWith($user.'@', CombellDatabaseTls::sessionPrincipal($pdo, $database, $user));
            $other = new PDO(CombellDatabaseTls::dsn($config), $user, $config['password'], CombellDatabaseTls::options($mode, $ca));
            self::assertTrue($other->setAttribute(PDO::ATTR_STATEMENT_CLASS, [ProxyStatusStatement::class, ['']]));
            try {
                CombellDatabaseTls::assertEncryptedSession($other);
                self::fail('A different handle inherited the proxy evidence.');
            } catch (RuntimeException $exception) {
                self::assertSame('DATABASE_TLS_ENCRYPTION_REQUIRED', $exception->getMessage());
            }

            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('DATABASE_SESSION_IDENTITY_REFUSED');
            CombellDatabaseTls::sessionPrincipal($pdo, 'other_database', $user);
        } finally {
            Container::setInstance($previous);
            unlink($profile);
        }
    }
}

/** Leave the real TLS socket, driver and identity query intact. Simulate only the proxy status column. */
final class ProxyStatusStatement extends PDOStatement
{
    protected function __construct(private readonly mixed $cipher) {}

    public function fetchColumn(int $column = 0): mixed
    {
        $value = parent::fetchColumn($column);

        return $this->queryString === "SHOW SESSION STATUS LIKE 'Ssl_cipher'" && $column === 1
            ? $this->cipher
            : $value;
    }
}

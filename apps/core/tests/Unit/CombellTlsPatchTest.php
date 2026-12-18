<?php

namespace Tests\Unit;

use Kampilo\Contracts\Database\CombellDatabaseTls;
use PDO;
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
}

<?php

namespace Kampilo\Contracts\Database;

use PDO;
use Pdo\Mysql;
use ReflectionExtension;
use RuntimeException;
use SensitiveParameter;
use Throwable;
use WeakMap;

final class CombellDatabaseTls
{
    public const STRICT = 'COMBELL_VERIFY_IDENTITY';

    public const MANAGED = 'COMBELL_MANAGED_TLS';

    /** @var WeakMap<PDO, true>|null Fresh connections opened here with mandatory TLS on the registered Core DEV proxy. */
    private static ?WeakMap $coreDevTls = null;

    /** @return array<string,array{string,string,string,string}> */
    private static function profile(string $stage): array
    {
        $file = config('database.target_profile', env('KAMPILO_DATABASE_PROFILE_PATH'));
        if ($file === null || $file === '') {
            return [];
        }
        if (! is_string($file) || ! str_starts_with($file, '/') || realpath($file) !== $file
            || ! is_file($file) || is_link($file) || filesize($file) > 2048
            || str_starts_with($file, base_path().'/') || (fileperms($file) & 0077) !== 0) {
            throw new RuntimeException('DATABASE_TARGET_PROFILE_REFUSED');
        }
        $data = json_decode((string) file_get_contents($file), true, 4, JSON_THROW_ON_ERROR);
        if (! is_array($data) || count($data) !== 5 || ! in_array($data['stage'] ?? null, ['dev', 'live'], true)) {
            throw new RuntimeException('DATABASE_TARGET_PROFILE_REFUSED');
        }
        foreach (['origin', 'host', 'database', 'username'] as $field) {
            $value = $data[$field] ?? null;
            if (! is_string($value) || strlen($value) > 255 || ! preg_match($field === 'origin' ? '~\Ahttps://[a-z0-9.-]+\z~D' : '/\A[A-Za-z0-9._-]+\z/D', $value)) {
                throw new RuntimeException('DATABASE_TARGET_PROFILE_REFUSED');
            }
        }

        return $stage === $data['stage'] ? ['core' => [$data['origin'], $data['host'], $data['database'], $data['username']]] : [];
    }

    public const CONFIG = [
        'require_tls' => true,
        'verify_server_certificate' => false,
    ];

    /** @param array<string, mixed> $config */
    public static function referencesLiveTarget(mixed $origin, #[SensitiveParameter] array $config): bool
    {
        foreach (self::profile('live') as [$url, $host, $database, $username]) {
            if ($origin === $url || ($config['host'] ?? null) === $host
                || ($config['database'] ?? null) === $database || ($config['username'] ?? null) === $username) {
                return true;
            }
        }

        return false;
    }

    /** @param array<string, mixed> $config */
    public static function liveModeFor(string $app, mixed $origin, #[SensitiveParameter] array $config): ?string
    {
        if ([$origin, $config['host'] ?? null, $config['database'] ?? null, $config['username'] ?? null] !== (self::profile('live')[$app] ?? null)) {
            return null;
        }

        return self::modeFor($app, $origin, $config);
    }

    /** @param array<string, mixed> $config */
    public static function modeFor(string $app, mixed $origin, #[SensitiveParameter] array $config): ?string
    {
        if (! self::isRegistered($app, $origin, $config)) {
            if (self::profile('dev') !== [] || self::profile('live') !== []) {
                throw new RuntimeException('DATABASE_TARGET_MISMATCH');
            }

            return null;
        }

        $mode = self::CONFIG['verify_server_certificate'] ? self::STRICT : self::MANAGED;
        self::assertTarget($app, $origin, $mode, $config);

        return $mode;
    }

    /** @param array<string, mixed> $config */
    private static function isRegistered(string $app, mixed $origin, #[SensitiveParameter] array $config): bool
    {
        $target = [$origin, $config['host'] ?? null, $config['database'] ?? null, $config['username'] ?? null];

        return $target === (self::profile('dev')[$app] ?? null)
            || $target === (self::profile('live')[$app] ?? null);
    }

    /** @param array<string, mixed> $config */
    public static function assertTarget(string $app, mixed $origin, mixed $mode, #[SensitiveParameter] array $config): void
    {
        if (! in_array($mode, [self::STRICT, self::MANAGED], true)
            || ! self::isRegistered($app, $origin, $config)
            || ($mode === self::MANAGED && self::CONFIG['verify_server_certificate'])
            || ($config['driver'] ?? null) !== 'mysql'
            || ! in_array($config['port'] ?? null, [3306, '3306'], true)
            || ! in_array($config['url'] ?? null, [null, ''], true)
            || ! in_array($config['unix_socket'] ?? null, [null, ''], true)) {
            throw new RuntimeException('DATABASE_TLS_CONFIGURATION_REQUIRED');
        }
    }

    /** @return array<int, mixed> */
    public static function options(mixed $mode, mixed $ca): array
    {
        if (! self::CONFIG['require_tls'] || ! in_array($mode, [self::STRICT, self::MANAGED], true)
            || ! extension_loaded('pdo_mysql')
            || ! is_string($ca) || str_contains($ca, "\0")
            || preg_match('~\A(?:/|[A-Za-z]:[\\\\/]|\\\\\\\\)~D', $ca) !== 1
            || ! is_file($ca) || is_link($ca) || ! is_readable($ca)) {
            throw new RuntimeException('DATABASE_TLS_CONFIGURATION_REQUIRED');
        }

        // A nonempty CA setting requests CLIENT_SSL even in MANAGED mode.
        return [
            Mysql::ATTR_SSL_CA => $ca,
            Mysql::ATTR_SSL_VERIFY_SERVER_CERT => $mode === self::STRICT,
        ];
    }

    /** @param array<string, mixed> $config */
    public static function dsn(#[SensitiveParameter] array $config): string
    {
        return 'mysql:host='.$config['host'].';port=3306;dbname='.$config['database'];
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array{connection: PDO, principal: string}
     */
    public static function open(string $app, mixed $origin, mixed $mode, #[SensitiveParameter] array $config, mixed $ca): array
    {
        self::assertTarget($app, $origin, $mode, $config);
        $options = self::options($mode, $ca);
        $managedCoreDev = $app === 'core' && $mode === self::MANAGED
            && [$origin, $config['host'], $config['database'], $config['username']] === (self::profile('dev')[$app] ?? null);

        // A nonempty CA makes mysqlnd require TLS before authentication.
        if (! self::supportsRequiredTls() || ($managedCoreDev && ! self::pdoUsesMatchingMysqlnd())
            || ! is_string($config['password'] ?? null) || $config['password'] === '') {
            throw new RuntimeException('DATABASE_TLS_CONFIGURATION_REQUIRED');
        }

        try {
            $pdo = new PDO(self::dsn($config), (string) $config['username'], $config['password'], $options + [
                PDO::ATTR_PERSISTENT => false,
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_STRINGIFY_FETCHES => false,
                PDO::ATTR_TIMEOUT => 5,
            ]);
        } catch (Throwable) {
            throw new RuntimeException('DATABASE_TLS_CONNECTION_REFUSED');
        }

        if ($managedCoreDev) {
            if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql'
                || $pdo->getAttribute(PDO::ATTR_PERSISTENT) !== false) {
                throw new RuntimeException('DATABASE_TLS_ENCRYPTION_REQUIRED');
            }
            self::$coreDevTls ??= new WeakMap;
            self::$coreDevTls[$pdo] = true;
        }

        $principal = self::sessionPrincipal($pdo, (string) $config['database'], (string) $config['username']);

        return ['connection' => $pdo, 'principal' => $principal];
    }

    /** PHP bundles mysqlnd. Stay on the reviewed stable minor and require an exact driver match. */
    public static function supportsVersions(string $php, mixed $client): bool
    {
        return preg_match('/\A8\.4\.(?:0|[1-9][0-9]*)\z/', $php) === 1
            && version_compare($php, '8.4.28', '>=')
            && $client === 'mysqlnd '.$php;
    }

    public static function supportsRequiredTls(): bool
    {
        if (! extension_loaded('pdo_mysql') || ! extension_loaded('mysqlnd') || ! extension_loaded('openssl')
            || ! self::supportsVersions(PHP_VERSION, phpversion('mysqlnd'))) {
            return false;
        }

        // mysqlnd can be compiled without TLS independently of PHP's OpenSSL extension.
        return preg_match('/\bcore SSL\s*(?:=>\s*)?supported\b/', self::extensionInfo('mysqlnd')) === 1;
    }

    private static function pdoUsesMatchingMysqlnd(): bool
    {
        $client = preg_quote('mysqlnd '.PHP_VERSION, '~');

        return preg_match('~\bClient API version\s*(?:=>\s*)?'.$client.'(?=\s|$)~', self::extensionInfo('pdo_mysql')) === 1;
    }

    private static function extensionInfo(string $extension): string
    {
        ob_start();
        try {
            (new ReflectionExtension($extension))->info();
        } finally {
            $info = (string) ob_get_clean();
        }

        return strip_tags(str_replace('</td>', ' ', $info));
    }

    public static function assertEncryptedSession(PDO $pdo): void
    {
        if (! self::supportsVersions(PHP_VERSION, $pdo->getAttribute(PDO::ATTR_CLIENT_VERSION))) {
            throw new RuntimeException('DATABASE_TLS_CONFIGURATION_REQUIRED');
        }
        // Confirm the negotiated channel before using this session for application data.
        $status = $pdo->query("SHOW SESSION STATUS LIKE 'Ssl_cipher'");
        $cipher = $status === false ? false : $status->fetchColumn(1);
        // The proxy can report its backend's empty status. Only the exact handle for
        // which we required a fresh mysqlnd TLS handshake may use that evidence.
        if ($cipher === '' && isset(self::$coreDevTls[$pdo])) {
            return;
        }
        if (! is_string($cipher) || trim($cipher) === '') {
            throw new RuntimeException('DATABASE_TLS_ENCRYPTION_REQUIRED');
        }
    }

    public static function sessionPrincipal(PDO $pdo, string $database, string $user): string
    {
        self::assertEncryptedSession($pdo);
        $statement = $pdo->query('SELECT DATABASE(), CURRENT_USER(), USER()');
        $row = $statement === false ? false : $statement->fetch(PDO::FETCH_NUM);
        if (! is_array($row) || ($row[0] ?? null) !== $database
            || ! is_string($principal = $row[1] ?? null) || ! self::matchesUser($principal, $user)
            || ! is_string($login = $row[2] ?? null) || ! self::matchesUser($login, $user)) {
            throw new RuntimeException('DATABASE_SESSION_IDENTITY_REFUSED');
        }

        return $principal;
    }

    private static function matchesUser(string $value, string $user): bool
    {
        return str_starts_with($value, $user.'@') && strlen($value) > strlen($user) + 1;
    }

    public static function serverIdentity(string $mode): string
    {
        return match ($mode) {
            self::STRICT => 'SERVER_IDENTITY_VERIFIED',
            self::MANAGED => 'SERVER_IDENTITY_NOT_VERIFIED',
            default => throw new RuntimeException('DATABASE_TLS_CONFIGURATION_REQUIRED'),
        };
    }
}

<?php

namespace App\Database;

use Illuminate\Database\Connectors\MySqlConnector;
use Kampilo\Contracts\Database\CombellDatabaseTls;
use PDO;
use Pdo\Mysql;
use RuntimeException;
use SensitiveParameter;
use Throwable;

class CombellMySqlConnector extends MySqlConnector
{
    /**
     * Unwind framework frames before reporting a connection failure.
     *
     * @param  array<string, mixed>  $config
     */
    public function connect(#[SensitiveParameter] array $config): PDO
    {
        if (CombellDatabaseTls::modeFor('core', config('app.url'), $config) === null
            && ($config['options'][Mysql::ATTR_SSL_VERIFY_SERVER_CERT] ?? true) === true) {
            return parent::connect($config);
        }

        try {
            return parent::connect($config);
        } catch (Throwable $failure) {
            $message = $failure instanceof RuntimeException && in_array($failure->getMessage(), [
                'DATABASE_TLS_CONFIGURATION_REQUIRED',
                'DATABASE_TLS_CONNECTION_REFUSED',
                'DATABASE_SESSION_IDENTITY_REFUSED',
            ], true)
                ? $failure->getMessage()
                : 'DATABASE_TLS_ENCRYPTION_REQUIRED';

            throw new RuntimeException($message);
        }
    }

    /**
     * Check the database profile before PDO creation and before Laravel SQL.
     *
     * @param  string  $dsn
     * @param  array<string, mixed>  $config
     * @param  array<int, mixed>  $options
     */
    public function createConnection($dsn, #[SensitiveParameter] array $config, #[SensitiveParameter] array $options): PDO
    {
        $mode = CombellDatabaseTls::modeFor('core', config('app.url'), $config);
        if ($mode !== null) {
            $origin = config('app.url');
            CombellDatabaseTls::assertTarget('core', $origin, $mode, $config);
            $ca = $options[Mysql::ATTR_SSL_CA] ?? null;
            if (config('app.env') !== 'production' || config('app.debug') !== false
                || config('database.default') !== 'mysql' || $dsn !== CombellDatabaseTls::dsn($config)
                || ($config['options'] ?? []) !== CombellDatabaseTls::options($mode, $ca)) {
                throw new RuntimeException('DATABASE_TLS_CONFIGURATION_REQUIRED');
            }

            return CombellDatabaseTls::open('core', $origin, $mode, $config, $ca)['connection'];
        }

        if (($options[Mysql::ATTR_SSL_VERIFY_SERVER_CERT] ?? true) !== true) {
            throw new RuntimeException('DATABASE_TLS_CONFIGURATION_REQUIRED');
        }

        return parent::createConnection($dsn, $config, $options);
    }
}

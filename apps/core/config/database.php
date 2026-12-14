<?php

// This source distribution includes only disposable test connections.
return [
    'default' => env('APP_ENV') === 'testing' ? env('DB_CONNECTION', 'sqlite') : 'unconfigured',
    'connections' => [
        'sqlite' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true,
        ],
        'mysql' => [
            'driver' => 'mysql', 'host' => '127.0.0.1', 'port' => '3306',
            'database' => 'kampilo_ci_core', 'username' => 'kampilo_ci', 'password' => env('DB_PASSWORD'),
            'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'prefix' => '',
            'prefix_indexes' => true, 'strict' => true, 'engine' => 'InnoDB',
        ],
    ],
    'migrations' => ['table' => 'migrations', 'update_date_on_publish' => true],
];

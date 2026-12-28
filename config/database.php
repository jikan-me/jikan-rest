<?php

$db_username = env('DB_USERNAME', env('APP_ENV') === 'testing' ? '' : 'admin');
$dsn = 'mongodb://';
if (empty($db_username)) {
    $dsn .= env('DB_HOST', 'localhost').':'.env('DB_PORT', 27017).'/'.env('DB_ADMIN', 'admin');
} else {
    $dsn .= env('DB_USERNAME', 'admin').':'.env('DB_PASSWORD', '').'@'.env('DB_HOST', 'localhost').':'.env('DB_PORT', 27017).'/'.env('DB_ADMIN', 'admin');
}

return [
    'default' => env('DB_CONNECTION', 'mongodb'),

    'connections' => [
        'sqlite' => ['driver' => 'sqlite', 'database' => env('SQLITE_PATH', database_path('catalogue.sqlite')), 'foreign_key_constraints' => true, 'busy_timeout' => 10000, 'journal_mode' => 'WAL', 'transaction_mode' => 'IMMEDIATE', 'prefix' => ''],
        'pgsql' => ['driver' => 'pgsql', 'host' => env('PG_HOST', '127.0.0.1'), 'port' => env('PG_PORT', 5432), 'database' => env('PG_DATABASE', 'jikan'), 'username' => env('PG_USERNAME', 'postgres'), 'password' => env('PG_PASSWORD', ''), 'charset' => 'utf8', 'prefix' => '', 'sslmode' => env('PG_SSLMODE', 'prefer')],
        'mongodb' => [
            'driver' => 'mongodb',
            'dsn' => $dsn,
            'database' => env('DB_DATABASE', 'jikan'),
        ],
    ],

    'redis' => [
        'client' => 'predis',
        'default' => [
            'host' => env('REDIS_HOST', '127.0.0.1'),
            'password' => env('REDIS_PASSWORD', null),
            'port' => env('REDIS_PORT', 6379),
            'database' => 0,
        ],
    ],

    'migrations' => 'migrations',
];

<?php

use Illuminate\Support\Str;
use Pdo\Mysql;

/*
| LiteSpeed Redis Cache Manager can expose Redis over TCP or a Unix socket.
| Normalise both REDIS_PATH and the common REDIS_HOST=unix:///... notation
| so phpredis and predis receive a connectable host/path pair.
*/
$redisPath = trim((string) env('REDIS_PATH', ''));
$redisHost = trim((string) env('REDIS_HOST', '127.0.0.1'));

if ($redisPath === '' && str_starts_with($redisHost, 'unix://')) {
    $redisPath = substr($redisHost, strlen('unix://'));
}

$redisConnection = [
    'url' => env('REDIS_URL'),
    'host' => $redisPath !== '' ? $redisPath : $redisHost,
    'username' => env('REDIS_USERNAME'),
    'password' => env('REDIS_PASSWORD'),
    'port' => $redisPath !== '' ? 0 : env('REDIS_PORT', '6379'),
    'path' => $redisPath !== '' ? $redisPath : null,
    'scheme' => $redisPath !== '' ? 'unix' : null,
    'max_retries' => env('REDIS_MAX_RETRIES', 3),
    'backoff_algorithm' => env('REDIS_BACKOFF_ALGORITHM', 'decorrelated_jitter'),
    'backoff_base' => env('REDIS_BACKOFF_BASE', 100),
    'backoff_cap' => env('REDIS_BACKOFF_CAP', 1000),
];

return [

    /*
    |--------------------------------------------------------------------------
    | Default Database Connection Name
    |--------------------------------------------------------------------------
    |
    | Here you may specify which of the database connections below you wish
    | to use as your default connection for database operations. This is
    | the connection which will be utilized unless another connection
    | is explicitly specified when you execute a query / statement.
    |
    */

    'default' => env('DB_CONNECTION', 'mysql'),

    /*
    |--------------------------------------------------------------------------
    | Database Connections
    |--------------------------------------------------------------------------
    |
    | Below are all of the database connections defined for your application.
    | An example configuration is provided for each database system which
    | is supported by Laravel. You're free to add / remove connections.
    |
    */

    'connections' => [

        'sqlite' => [
            'driver' => 'sqlite',
            'url' => env('DB_URL'),
            'database' => env('DB_DATABASE', database_path('database.sqlite')),
            'prefix' => '',
            'foreign_key_constraints' => env('DB_FOREIGN_KEYS', true),
            'busy_timeout' => null,
            'journal_mode' => null,
            'synchronous' => null,
            'transaction_mode' => 'DEFERRED',
        ],

        'mysql' => [
            'driver' => 'mysql',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '3306'),
            'database' => env('DB_DATABASE', 'laravel'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'unix_socket' => env('DB_SOCKET', ''),
            'charset' => env('DB_CHARSET', 'utf8mb4'),
            'collation' => env('DB_COLLATION', 'utf8mb4_unicode_ci'),
            'prefix' => '',
            'prefix_indexes' => true,
            'strict' => true,
            'engine' => null,
            'options' => extension_loaded('pdo_mysql') ? array_filter([
                Mysql::ATTR_SSL_CA => env('MYSQL_ATTR_SSL_CA'),
            ]) : [],
        ],

        'mariadb' => [
            'driver' => 'mariadb',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '3306'),
            'database' => env('DB_DATABASE', 'laravel'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'unix_socket' => env('DB_SOCKET', ''),
            'charset' => env('DB_CHARSET', 'utf8mb4'),
            'collation' => env('DB_COLLATION', 'utf8mb4_unicode_ci'),
            'prefix' => '',
            'prefix_indexes' => true,
            'strict' => true,
            'engine' => null,
            'options' => extension_loaded('pdo_mysql') ? array_filter([
                Mysql::ATTR_SSL_CA => env('MYSQL_ATTR_SSL_CA'),
            ]) : [],
        ],

        'pgsql' => [
            'driver' => 'pgsql',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '5432'),
            'database' => env('DB_DATABASE', 'laravel'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'charset' => env('DB_CHARSET', 'utf8'),
            'prefix' => '',
            'prefix_indexes' => true,
            'search_path' => 'public',
            'sslmode' => env('DB_SSLMODE', 'prefer'),
        ],

        'sqlsrv' => [
            'driver' => 'sqlsrv',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', 'localhost'),
            'port' => env('DB_PORT', '1433'),
            'database' => env('DB_DATABASE', 'laravel'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'charset' => env('DB_CHARSET', 'utf8'),
            'prefix' => '',
            'prefix_indexes' => true,
            // 'encrypt' => env('DB_ENCRYPT', 'yes'),
            // 'trust_server_certificate' => env('DB_TRUST_SERVER_CERTIFICATE', 'false'),
        ],

        /*
         * Legacy Vendure PostgreSQL source. This connection is only used by
         * the one-off `karima:migrate-vendure` / `karima:verify-migration`
         * ETL commands and must be provisioned with a read-only database
         * user on the Vendure side.
         */
        'vendure' => [
            'driver' => 'pgsql',
            'host' => env('VENDURE_DB_HOST', '127.0.0.1'),
            'port' => env('VENDURE_DB_PORT', '5432'),
            'database' => env('VENDURE_DB_DATABASE', 'backend_vendure'),
            'username' => env('VENDURE_DB_USERNAME', 'postgres'),
            'password' => env('VENDURE_DB_PASSWORD', ''),
            'charset' => env('VENDURE_DB_CHARSET', 'utf8'),
            'prefix' => '',
            'prefix_indexes' => true,
            'search_path' => env('VENDURE_DB_SCHEMA', 'public'),
            'sslmode' => env('VENDURE_DB_SSLMODE', 'prefer'),
        ],

        // Backwards-compatible alias for deployments and tests created
        // before the connection was renamed to `vendure`.
        'vendure_legacy' => [
            'driver' => 'pgsql',
            'host' => env('VENDURE_DB_HOST', '127.0.0.1'),
            'port' => env('VENDURE_DB_PORT', '5432'),
            'database' => env('VENDURE_DB_DATABASE', 'backend_vendure'),
            'username' => env('VENDURE_DB_USERNAME', 'postgres'),
            'password' => env('VENDURE_DB_PASSWORD', ''),
            'charset' => env('VENDURE_DB_CHARSET', 'utf8'),
            'prefix' => '',
            'prefix_indexes' => true,
            'search_path' => env('VENDURE_DB_SCHEMA', 'public'),
            'sslmode' => env('VENDURE_DB_SSLMODE', 'prefer'),
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Legacy Vendure Seed
    |--------------------------------------------------------------------------
    |
    | Controls whether `db:seed` also imports production data from the legacy
    | Vendure dump via the ETL service. Keep disabled unless rebuilding an
    | environment from the production backup.
    |
    */

    'vendure_seed_enabled' => env('LEGACY_VENDURE_SEED', false),
    'vendure_seed_connection' => env('VENDURE_DB_CONNECTION', 'vendure'),
    'vendure_seed_divide_minor_units' => true,

    /*
    |--------------------------------------------------------------------------
    | Migration Repository Table
    |--------------------------------------------------------------------------
    |
    | This table keeps track of all the migrations that have already run for
    | your application. Using this information, we can determine which of
    | the migrations on disk haven't actually been run on the database.
    |
    */

    'migrations' => [
        'table' => 'migrations',
        'update_date_on_publish' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Legacy MySQL Index Prefix
    |--------------------------------------------------------------------------
    |
    | MySQL 8.0+ and MariaDB 10.4+ use InnoDB DYNAMIC row format and support
    | a 3072-byte index prefix, so the utf8mb4 VARCHAR(255) indexes used by
    | this application fit without truncation. Enable this only on legacy
    | hosts that still limit index keys to 767 bytes.
    |
    */

    'legacy_index_limit' => filter_var(env('DB_LEGACY_INDEX_LIMIT', false), FILTER_VALIDATE_BOOL),

    /*
    |--------------------------------------------------------------------------
    | Redis Databases
    |--------------------------------------------------------------------------
    |
    | Redis is an open source, fast, and advanced key-value store that also
    | provides a richer body of commands than a typical key-value system
    | such as Memcached. You may define your connection settings here.
    |
    */

    'redis' => [

        'client' => env('REDIS_CLIENT', 'predis'),

        'options' => [
            'cluster' => env('REDIS_CLUSTER', 'redis'),
            'prefix' => env('REDIS_PREFIX', Str::slug((string) env('APP_NAME', 'laravel')).'-database-'),
            'persistent' => env('REDIS_PERSISTENT', false),
        ],

        'default' => $redisConnection + [
            'database' => env('REDIS_DB', '0'),
        ],

        'cache' => $redisConnection + [
            'database' => env('REDIS_CACHE_DB', '1'),
        ],

    ],

];

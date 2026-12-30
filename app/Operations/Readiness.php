<?php

namespace App\Operations;

use App\Storage\CatalogueSchema;
use Illuminate\Support\Facades\DB;
use MongoDB\Laravel\Connection;

final class Readiness
{
    /** @return array<string,string> */
    public static function providers(): array
    {
        return ['database' => config('database.default'), 'search' => config('scout.driver'), 'cache' => config('cache.default'), 'queue' => config('queue.default')];
    }

    /** @return list<string> */
    public static function invalid(): array
    {
        $keys = [];
        $key = (string) config('app.key');
        if (str_starts_with($key, 'base64:')) {
            $key = (string) base64_decode(substr($key, 7), true);
        }
        if (strlen($key) !== 32) {
            $keys[] = 'APP_KEY';
        }
        if (config('database.default') === 'mongodb' && (!extension_loaded('mongodb') || !class_exists(Connection::class))) {
            $keys[] = 'ext-mongodb';
        }
        if (in_array(config('database.default'), ['pgsql', 'sqlite'], true)) {
            try {
                $db = DB::connection();
                CatalogueSchema::check($db);
                if (!$db->getSchemaBuilder()->hasTable('jikan_documents')) {
                    $keys[] = 'jikan:prepare-store';
                }
            } catch (\Throwable) {
                $keys[] = 'SQL connection or version';
            }

        } else {
            if (config('database.default') !== 'mongodb') {
                $keys[] = 'DB_CONNECTION';
            }
            if (blank(config('database.connections.mongodb.database'))) {
                $keys[] = 'DB_DATABASE';
            }
            if (blank(config('jikan.db_host'))) {
                $keys[] = 'DB_HOST';
            }
            if (!self::port(config('jikan.db_port'))) {
                $keys[] = 'DB_PORT';
            }
        }
        if (!isset(config('cache.stores')[config('cache.default')])) {
            $keys[] = 'CACHE_STORE';
        }
        if (!isset(config('queue.connections')[config('queue.default')])) {
            $keys[] = 'QUEUE_CONNECTION';
        }
        if (config('scout.driver') === 'typesense') {
            $node = config('scout.typesense.client-settings.nodes.0');
            if (blank(config('scout.typesense.client-settings.api_key'))) {
                $keys[] = 'TYPESENSE_API_KEY';
            }
            if (blank($node['host'] ?? null)) {
                $keys[] = 'TYPESENSE_HOST';
            }
            if (!self::port($node['port'] ?? null)) {
                $keys[] = 'TYPESENSE_PORT';
            }
            if (!in_array($node['protocol'] ?? null, ['http', 'https'], true)) {
                $keys[] = 'TYPESENSE_PROTOCOL';
            }
        }

        return $keys;
    }

    private static function port(mixed $port): bool
    {
        return filter_var($port, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]) !== false;
    }

    /** @return list<string> */
    public static function pending(): array
    {
        if (config('database.default') !== 'mongodb') {
            return DB::connection()->getSchemaBuilder()->hasTable('jikan_documents') ? [] : ['jikan:prepare-store'];
        }
        /** @var Connection $connection */
        $connection = DB::connection('mongodb');
        $db = $connection->getDatabase();
        $db->command(['ping' => 1]);
        $ran = $db->selectCollection('migrations')->distinct('migration');
        $files = glob(database_path('migrations/*.php')) ?: [];

        return array_values(array_diff(array_map(fn (string $file): string => basename($file, '.php'), $files), $ran));
    }
}

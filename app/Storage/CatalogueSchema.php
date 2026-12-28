<?php

namespace App\Storage;

use Illuminate\Database\Connection;

final class CatalogueSchema
{
    public static function check(Connection $db): void
    {
        if ((int) $db->selectOne('SHOW server_version_num')->server_version_num < 160000) {
            throw new \RuntimeException('PostgreSQL 16+ required');
        }
    }

    public static function install(Connection $db): void
    {
        self::check($db);
        $db->transaction(function () use ($db) {
            $db->select('SELECT pg_advisory_xact_lock(625626)');
            $db->statement('CREATE TABLE IF NOT EXISTS jikan_documents (family text NOT NULL, identity text NOT NULL, payload json NOT NULL, terms text NOT NULL, PRIMARY KEY(family,identity))');
            $db->statement("CREATE INDEX IF NOT EXISTS jikan_text ON jikan_documents USING gin(to_tsvector('simple',terms))");
            foreach (['mal_id', 'members', 'rank', 'score', 'popularity', 'timestamp'] as $key) {
                $db->statement("CREATE INDEX IF NOT EXISTS jikan_{$key} ON jikan_documents(family,(CAST(NULLIF(payload::jsonb #>> '{".$key."}','') AS NUMERIC)))");
            }
            $db->statement("CREATE INDEX IF NOT EXISTS jikan_hash ON jikan_documents(family,(payload::jsonb #>> '{request_hash}'))");
            $db->statement('CREATE TABLE IF NOT EXISTS jobs (id bigserial primary key, queue varchar(255) not null, payload text not null, attempts smallint not null, reserved_at integer, available_at integer not null, created_at integer not null)');
            $db->statement('CREATE INDEX IF NOT EXISTS jikan_jobs_queue ON jobs(queue)');
        });
    }
}

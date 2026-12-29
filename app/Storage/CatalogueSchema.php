<?php

namespace App\Storage;

use Illuminate\Database\Connection;

final class CatalogueSchema
{
    public static function check(Connection $db): void
    {
        if ($db->getDriverName() === 'sqlite') {
            if (version_compare($db->selectOne('SELECT sqlite_version() AS version')->version, '3.45.0', '<')) {
                throw new \RuntimeException('SQLite 3.45+ required');
            }

            return;
        }
        if ((int) $db->selectOne('SHOW server_version_num')->server_version_num < 160000) {
            throw new \RuntimeException('PostgreSQL 16+ required');
        }
    }

    public static function install(Connection $db): void
    {
        self::check($db);
        $db->transaction(function () use ($db) {
            if ($db->getDriverName() === 'sqlite') {
                $db->statement('CREATE TABLE IF NOT EXISTS jikan_documents(family TEXT NOT NULL,identity TEXT NOT NULL,payload TEXT NOT NULL CHECK(json_valid(payload)),terms TEXT NOT NULL,PRIMARY KEY(family,identity))');
                foreach (['mal_id', 'members', 'rank', 'score', 'popularity', 'timestamp', 'request_hash'] as $key) {
                    $db->statement("CREATE INDEX IF NOT EXISTS jikan_{$key} ON jikan_documents(family,json_extract(payload,'$.$key'))");
                }
                foreach (['slug', 'feed_key', 'feed_order'] as $extra) {
                    $db->statement("CREATE INDEX IF NOT EXISTS jikan_{$extra} ON jikan_documents(family,json_extract(payload,'$.$extra'))");
                }
                $db->statement("CREATE VIRTUAL TABLE IF NOT EXISTS jikan_fts USING fts5(terms,content='jikan_documents',content_rowid='rowid')");
                $db->statement('CREATE TRIGGER IF NOT EXISTS jikan_add AFTER INSERT ON jikan_documents BEGIN INSERT INTO jikan_fts(rowid,terms) VALUES(new.rowid,new.terms); END');
                $db->statement("CREATE TRIGGER IF NOT EXISTS jikan_remove AFTER DELETE ON jikan_documents BEGIN INSERT INTO jikan_fts(jikan_fts,rowid,terms) VALUES('delete',old.rowid,old.terms); END");
                $db->statement("CREATE TRIGGER IF NOT EXISTS jikan_change AFTER UPDATE ON jikan_documents BEGIN INSERT INTO jikan_fts(jikan_fts,rowid,terms) VALUES('delete',old.rowid,old.terms); INSERT INTO jikan_fts(rowid,terms) VALUES(new.rowid,new.terms); END");
                $db->statement('CREATE TABLE IF NOT EXISTS jobs(id INTEGER PRIMARY KEY,queue TEXT NOT NULL,payload TEXT NOT NULL,attempts INTEGER NOT NULL,reserved_at INTEGER,available_at INTEGER NOT NULL,created_at INTEGER NOT NULL)');

                return;
            }
            $db->select('SELECT pg_advisory_xact_lock(625626)');
            $db->statement('CREATE TABLE IF NOT EXISTS jikan_documents (family text NOT NULL, identity text NOT NULL, payload json NOT NULL, terms text NOT NULL, PRIMARY KEY(family,identity))');
            $db->statement("CREATE INDEX IF NOT EXISTS jikan_text ON jikan_documents USING gin(to_tsvector('simple',terms))");
            foreach (['mal_id', 'members', 'rank', 'score', 'popularity', 'timestamp', 'feed_order'] as $key) {
                $db->statement("CREATE INDEX IF NOT EXISTS jikan_{$key} ON jikan_documents(family,(CAST(NULLIF(payload::jsonb #>> '{".$key."}','') AS NUMERIC)))");
            }
            foreach (['slug', 'feed_key'] as $extra) {
                $db->statement("CREATE INDEX IF NOT EXISTS jikan_{$extra} ON jikan_documents(family,(payload::jsonb #>> '{".$extra."}'))");
            }
            $db->statement("CREATE INDEX IF NOT EXISTS jikan_hash ON jikan_documents(family,(payload::jsonb #>> '{request_hash}'))");
            $db->statement('CREATE TABLE IF NOT EXISTS jobs (id bigserial primary key, queue varchar(255) not null, payload text not null, attempts smallint not null, reserved_at integer, available_at integer not null, created_at integer not null)');
            $db->statement('CREATE INDEX IF NOT EXISTS jikan_jobs_queue ON jobs(queue)');
        });
    }
}

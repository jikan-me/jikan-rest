# SQL catalogue

Keep MongoDB as the default. For PostgreSQL 16+ create a dedicated UTF-8 database,
install pdo_pgsql and set DB_CONNECTION=pgsql, PG_HOST, PG_PORT, PG_DATABASE,
PG_USERNAME, PG_PASSWORD and PG_SSLMODE. Use verify-full with a trusted CA for
remote production connections. Run these commands before starting workers.

    php artisan jikan:prepare-store
    php artisan jikan:doctor --json

Preparation uses a transaction and a PostgreSQL advisory lock. The SQL store
keeps ordered parser JSON in jikan_documents, with a composite primary key on
family and identity. Indexes use JSONB expressions for numeric lookups and GIN
for native text search. The simple dictionary preserves tokens without English
stemming. Token boundaries for CJK, accent handling and relevance can differ
from Mongo text search. Embedded relationships are queried inside JSON.

Use QUEUE_CONNECTION=sync or database. Back up with pg_dump -Fc and restore
with pg_restore into a separate empty database before switching the app.
Retain ext-mongodb for the shared Eloquent and BSON serialization layer.
No MongoDB server is needed for normal SQL reads or writes.

## Edge

Use SQLite 3.45+ with FTS5, pdo_sqlite, DB_CONNECTION=sqlite, an absolute
SQLITE_PATH on a writable local disk, SCOUT_DRIVER=none and QUEUE_CONNECTION=sync.
The preparation command creates the file and FTS5 synchronization triggers.
Run one worker. WAL and a 10-second busy timeout allow reads during writes.
Use SQLite's online backup facility when the database is open.

Build with docker build --target edge -t jikan-edge . and mount a persistent
volume at /data. The default worker can scrape uncached IDs. No separate
database or search daemon is needed. Use Standard for multiple writers or
external search. Edge omits Composer, Git and the scheduler from its runtime.

## External search

On Standard set SCOUT_DRIVER=meilisearch, MEILISEARCH_HOST and MEILISEARCH_KEY.
Use an authenticated server on a private network. Run php artisan search:meili-settings
then php artisan scout:import 'App\Anime' and repeat for the other searchable
models. Wait for indexing tasks to complete. Rebuild after switching engines.

The shared filter plan uses AND across groups and OR inside each group.
It maps typed values into each engine's syntax and leaves indexing, pagination
and hydration to Scout. Keeping this small translator avoids adding a second
index lifecycle alongside Scout. Engine-specific ranking and tokenization
remain different. Both live engine tests exercise genre intersection, exclusion
and numeric filtering with the same fixtures.

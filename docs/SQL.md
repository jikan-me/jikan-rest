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

## Copy a MongoDB catalogue

Back up the source and pause writes or use a read-only snapshot. Configure the
source DB_HOST, DB_PORT and DB_DATABASE and an empty, dedicated destination
via PG_* or SQLITE_PATH. Run one copy at a time. Keep the source static during
copy and resume because checkpoints count documents in ascending Mongo _id order.

    php artisan jikan:migrate-store --from=mongodb --to=postgres
    php artisan jikan:migrate-store --to=postgres --apply --batch=250
    php artisan jikan:migrate-store --to=postgres --apply --resume
    php artisan jikan:migrate-store --to=postgres --verify-only

Use --to=sqlite for Edge. The default lists catalogue families and counts.
Repeat --family=anime to restrict the copy. Apply provisions the destination.
Each batch commits documents and progress together. --max-batches=N pauses
with exit 3. Verification checks counts and normalized documents. On mismatch
keep the old backend active and investigate the reported identity. The copy
does not delete source records or move operational data like queues and locks.
After verification switch DB_CONNECTION, refresh config and restart workers.
Reimport search indexes if enabled. Keep the original database for rollback.

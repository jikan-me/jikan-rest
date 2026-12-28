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

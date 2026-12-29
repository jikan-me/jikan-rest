# Industry news and featured articles

GET /v4/news and /v4/articles return paginated metadata. Append /{id} for details,
including available relationships, /tags for the tag directory or /tags/{tag}
to filter by a tag slug. GET /v4/articles/pinned retains the source order.
Use the original URL to read each publication. No full body is stored or served.

Listings refresh the first upstream page on demand. Search and totals describe
the local catalogue. The X-Jikan-Coverage header identifies this scope.
Search with q, tag, author, start_date or end_date (inclusive UTC dates).
Sort by date, mal_id, news comments or article views using order_by and sort.
Articles default to feed order because listings may have no date until detail
hydration. Use fields for top-level projection. Page size defaults to 25.

## Operations

For SQL run php artisan jikan:prepare-store after upgrade. MongoDB provisions
indexes on first write. Allow index creation and use a shared cache for locks.
Use a dedicated search prefix for each deployment.

    php artisan indexer:editorial-tags
    php artisan indexer:news --pages=10
    php artisan indexer:articles --pages=5
    php artisan indexer:articles --tag=interview --pages=2
    php artisan indexer:articles --hydrate=10
    php artisan indexer:news --id=66771438
    php artisan indexer:articles --resume
    php artisan indexer:news --search-only
    php artisan catalogue:duplicates

Use --tag with a slug from the directory to backfill a specific tag.
Use --hydrate with a limit of 1 to 100 to populate missing detail metadata
in feed order. This can add dates and relationships absent from listings.
The indexers stop on failure. --resume and --failed retry the pending queue
starting with the interrupted job. Leave the checkpoint on the same filesystem.
Backfill stops at the last page reported by the parser. Listing refreshes retain
detail fields. Details refresh on access after six hours for recent records
and seven days for older or undated records. Enable INDEX_EDITORIAL=true and
the Laravel scheduler for news every 15 minutes, pinned and recent articles
hourly and both tag directories daily. The default is off.

With Typesense or Meilisearch the indexers upsert the local catalogue in batches
of 100. Search uses the database until a successful sync and falls back on
engine errors. Search engine results may lag detail requests until the next
sync. Upserts do not remove deleted documents from external indexes. Avoid
sharing a search prefix across unrelated catalogues. A changed upstream feed
can shift page boundaries between requests.

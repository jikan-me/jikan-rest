# Catalogue operations

Run `php artisan catalogue:repair ids.json` with a trusted complete
manifest for each named family, for example {"anime":[1,2],"manga":[3]}.
Exit 1 flags missing, malformed, duplicate, unexpected or dangling entries.
Relations are checked between included families. No unexpected rows are deleted.
Use --apply --limit=25 to fetch missing IDs through this deployment's APP_URL.
Use --resume to retry the saved queue, moving failures behind untouched items.
Each attempt checkpoints locally. Stop on throttling. Recheck with a fresh
scan after repairs. Magazines require indexer:common. Review duplicates,
orphans and malformed relationships manually before correcting source data.

## Search

SEARCH_RECONCILE=audit schedules a nightly ID comparison on configured Scout
engines. Set repair to fill missing IDs. The default is off. Run
php artisan search:reconcile anime --apply to repair an existing index.
Unexpected IDs are reported and left alone. For stale fields, extra IDs or
a missing index use --apply --rebuild with catalogue writes paused. This
builds a new index and verifies every ID before replacing a generation
pointer in storage/app/search-generations. Share that persistent directory
and a lock cache across instances. Keep previous indexes for --apply --rollback.
Only switch back to a known good generation. First-time builds with no prior
index have no rollback target. Remove unused generations manually after review.

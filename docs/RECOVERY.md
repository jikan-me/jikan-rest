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

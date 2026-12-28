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

## Disaster recovery

Use Python 3.11+ and matching local database tools. For MongoDB use a trusted
isolated local server with access already configured. Pause writes and schema
changes before dumping. Keep each source server in its own protected directory.
Examples:

    script/database-archive backup sqlite /data/jikan.sqlite /backups/edge --keep 7
    script/database-archive backup pgsql jikan /backups/pg --keep 14
    script/database-archive backup mongodb jikan /backups/mongo
    script/database-archive verify pgsql jikan /backups/pg/FILE.pgsql
    script/database-archive restore pgsql restored_jikan /backups/pg/FILE.pgsql

Use --container NAME to run the database tools inside a local service container.
Schedule backup with the host timer. Zero retention count keeps all archives.
Copy both files off-host using encrypted storage. SHA-256 detects corruption,
not authenticity. Restore only trusted archives. Use a fresh, isolated destination
with writers disabled. Recreate PostgreSQL roles and grants separately. Discard
a failed restore target. Validate catalogue counts, run jikan:doctor and rebuild
search before changing connection settings. Save configuration and search
generation pointers separately. Revert to the original database for rollback.

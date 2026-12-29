# P9 recovery and verification

## Local workers

Use the local storage disk on a filesystem supporting flock and atomic rename.
Stop old worker versions before upgrading. Files under indexer/locks are stable
lock names. Never delete them while workers are running. The OS releases locks
on process exit. An incompatible writer exits with an error and can be retried.
A sharded run holds a shared group lock and an exclusive shard lock. Merging
and unsharded commands require the entire group. Use one consistent shard count,
ID order and data source throughout a run. Separate hosts with independent
filesystems cannot coordinate through these locks.

A normal incremental invocation finishes a pending snapshot before downloading
another one on a subsequent invocation. To have the Laravel scheduler attempt
recovery every 15 minutes, set INDEX_RECOVER_INCREMENTAL=true, refresh cached
configuration and run the scheduler with a shared atomic cache. Keep the
scheduler on the checkpoint host. Only anime and manga incremental snapshots
are eligible. An unclean exit can leave a scheduler lock for up to 30 minutes.
A crash before cursor persistence can replay the last request. Failed IDs
remain in the retry ledger. Resume items and harvest manually with the same
options and --resume. Use --failed separately.

## Capacity and parser checks

Catalogue sync reads only IDs and timestamps in MongoDB and SQL. SQL pages
contain at most 500 rows. Dry runs skip the candidate queue. Apply retains up to
--limit eligible candidates. A concurrent deferral can reduce the final batch.
Manifest parsing and the current family's timestamp map still scale with input.
A local dry run on a restored MongoDB catalogue using six families of 100,000
expected IDs each peaked at 52,396,032 bytes of PHP allocator memory with array
cache. This measurement excludes the database server and worker processes.

Run the two public parser probes once with
JIKAN_LIVE_CANARY=1 vendor/bin/phpunit --no-coverage tests/Unit/ParserContractTest.php.
Respect upstream cooldowns. This covers two pages only.

## Restore rehearsal

Run script/rehearse-mongo jikan 27189 from the repository root against a
quiescent, trusted local source and a separate disposable loopback mongod.
The optional third argument selects the source port, default 27017. Use an
isolated machine with adequate disk space and the MongoDB tools installed.
The script creates a private temporary backup and restores to a random new
database. It compares collection names, exact document counts and selected
index attributes. Any difference fails the check. Concurrent writes or TTL
expiry can cause differences. It removes the temporary archive and leaves
the disposable database for inspection. Dispose of that instance after review.

Counts alone cannot detect document substitutions. Validate application reads,
credentials, external search state and recovery time separately. Use authenticated
off-host backups for actual recovery. Request independent review of lock coverage,
namespace isolation, retry behavior and deployment-specific restore procedures
before promotion.

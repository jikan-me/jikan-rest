# P8 reliability review and runbook

Scope covers the combined P5–P7 branch, the independent hydration guard,
and P8 changes. This is an implementation review by the authoring agent.
Obtain a separate maintainer review before production promotion.

## Findings and release decisions

| Priority | Evidence | Action and acceptance test |
|---|---|---|
| P0 before parallel writers | RetryLedger rewrites JSON files by shard. Request locks protect network work only. Concurrent writers on the same shard can overwrite progress. | Keep one writer per shard. Move checkpoints to atomic per-ID records and prove recovery with two processes killed mid-write before sharing shards. |
| P0 before promotion | P7 already carries #634 as a squash. Standard and SQL profiles have separate lock files. | Review the hydration guard once. Audit both locks and compare shared package versions on every release. |
| P1 before unattended refresh | ItemsIndexer saved the last attempted index and erased it at a batch limit. SQL readiness returned before validating other providers. | Fixed in P8. Limited-run resume and SQL misconfiguration tests reproduce both cases. Keep manifests, order and sharding stable between runs. |
| P1 at catalogue scale | CatalogueSync scans complete documents and sorts candidates in memory. Search reconciliation exports IDs. | Measure peak memory on a complete snapshot before increasing worker count. Replace full scans with projected, windowed reads and a bounded priority queue. |
| P1 before automated search promotion | Index generations use shared files. Reconciliation checks ID membership, not equality of indexed fields. | Freeze writes, keep the old generation, compare representative queries and rehearse rollback. Add per-document checksums for partial updates. |
| P1 for recovery | Database archives and their checksums share a trust boundary. The database restore excludes secrets and external search state. | Keep an authenticated off-host copy. Test restoration with equivalent roles, configuration, search and queue state. |
| P2 for parity | OpenAPI comparison checks paths, parameter changes and common schema constraints. The runtime tests validate projected data and pagination on six resource families. | Expand to full documents, unions, referenced parameters and remaining routes before claiming exhaustive v4 parity. |

## Indexing

Use the same shared Redis cache and cache prefix for the API and all workers
in one deployment. Isolate deployments from one another. The array cache
is process-local. The file cache is limited to hosts sharing the same files.
Set INDEX_WORKERS to the same value everywhere (default 4, range 1–64).
INDEX_RETRIES defaults to 2 with a maximum of 3. One deadline covers all
attempts. A 429 or Retry-After suspends that host. Transient failures back off
with jitter and feed a per-host circuit breaker. Existing item, harvest and
incremental detail requests use these controls. Other legacy commands still
have independent request paths.

Run php artisan indexer:workers to inspect active slots, hashed job IDs and
heartbeat times. Each URL and slot lease expires 15 seconds after its
request budget. Progress callbacks update the heartbeat at most once every
five seconds. An abandoned job can be attempted again after lease expiry
by rerunning the manifest or retry ledger. There is no automatic requeue
daemon. Keep one writer per legacy checkpoint.

Use a trusted JSON manifest such as {"anime":[1,2],"people":[3]} with
positive integer IDs. The sync command supports anime, manga, characters,
people, producers and clubs. Verify APP_URL points to this deployment.

    php artisan catalogue:sync ids.json --age=86400
    php artisan catalogue:sync ids.json --family=anime --apply --limit=10

The first command only reports. Coverage is the percentage of distinct
expected IDs present. Freshness is the percentage of the same denominator
modified within the age threshold in seconds. Unknown timestamps count as
stale. The second command invalidates targeted misses and requests refresh
through the API. It rechecks persisted timestamps, prioritizes known failures
and delays failed requests for five minutes. Output describes the pre-run
snapshot. Repeat the report to measure results. Keep catalogue:repair for
relationship and orphan audits.

## Validation and release

ParserContractTest runs on reduced, sanitized local HTML archives. The
Tuesday 04:38 UTC canary checks two public pages after the workflow reaches
the default branch. A transport error or rate limit needs separate triage
from changed selectors. Do not retry a blocked upstream from CI.

PR CI compares the generated contract against the base, then runs the same
fixture assertions on MongoDB, PostgreSQL and SQLite. Edge rehearsal boots
the base image, candidate and base again against one disposable volume.
It checks readiness, a SQLite sentinel and integrity at each step. This
is a compatibility smoke test, not proof that every migration is reversible.

The existing release workflow builds amd64 and arm64. Before manifest
promotion the image audit creates an SPDX JSON inventory per digest and
blocks fixed critical findings. Review the downloadable reports and triage
lower severities and issues without fixes separately. Digest upload precedes
scanning, so an untagged image can exist after a failed check. Use a release
candidate tag only with release approval. Do not promote a candidate until
operators have rehearsed rollback with a production-sized backup.

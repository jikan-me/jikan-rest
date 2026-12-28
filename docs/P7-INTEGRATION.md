# Release rehearsal

The integration branch contains the P7 tip plus a squash of the independent
hydration guard from #634 (285cb1c). It is a rehearsal, not a second delivery
of the guard. Keep the stack's patched dependency versions and run the two
mismatch tests in the existing live Typesense job. No change to master.

## Proposed order after separate approval

1. Keep laravel-12 as the target. Review #632, #633, #636 and #637 in order.
2. Review #640 and the consolidated P5 storage changes in #660. Back up the
   existing store and test a restore before enabling any migration.
3. Review P6 in #661. Reimport the Scout media indexes and verify
   representative multilingual queries.
4. Review P7 in #662. Select the matching Composer profile and refresh
   package discovery, route and configuration caches. This phase contains
   the #634 hydration guard as a squash. Review that change once and retire
   the duplicate delivery separately after approval. Review contributor
   branch #635 separately before including its search changes.

The previous #641 through #659 drafts are retained as commit and discussion
history. Do not integrate those individually.

After each change retarget the next dependent PR and require a new green
run on the intended base. Prefer retaining ancestry when integrating the
stack. CI checks installer setup and repeat installation on all three
stores and verifies a nested Unicode fixture written by the base checkout
before measuring the head. Re-run the upgrade drill from the deployed tag
where supported before production rollout.

## Rollout gates

Check both manifests, data quality, the live Scout engines, HTTP validators,
protected metrics, deployment smoke tests and disposable restore drills.
Freeze writers for catalogue migration or search generation replacement.
Retain the old database, deployable image, environment backup and index.
Canary reads first. Stop on response drift, rising error rates or missing
documents. Restore the previous environment, image and database connection,
roll back the search generation, then recheck readiness before resuming writes.
Never overwrite a live database during recovery.

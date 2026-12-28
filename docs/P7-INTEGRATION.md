# Release rehearsal

The integration branch contains the P7 tip plus a squash of the independent
hydration guard from #634 (285cb1c). It is a rehearsal, not a second delivery
of the guard. Keep the stack's patched dependency versions and run the two
mismatch tests in the existing live Typesense job. No change to master.

## Proposed order after separate approval

1. Keep laravel-12 as the target. Review #632, #633, #636 and #637 in order.
2. Review #640, then #641 through #646 in numeric order. Back up the existing
   store and test a restore before enabling any migration.
3. Review #647 through #652 in order. Reimport the Scout media indexes
   and verify representative multilingual queries.
4. Review #653 through #658 in order. Select the matching Composer profile
   and refresh package discovery, route and configuration caches.
5. Rebase #634 onto the resulting line, applying this branch's conflict
   resolutions. Carry the upgrade drill and this plan forward separately.
   Close the rehearsal without merging duplicate code. Review the independent
   contributor branch #635 separately before including its search changes.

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

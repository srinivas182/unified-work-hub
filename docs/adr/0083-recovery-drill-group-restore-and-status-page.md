# ADR-0083: Recovery drill in CI, one-group restore, and a status page

- **Status:** Accepted
- **Date:** 2026-12-24
- **Sprint:** 31B

## Context

The first real drill (Sprint 31B) showed that backups that were never restored aren't backups:

- **The nightly dump would have failed.** Forced row-level security stops every role without `BYPASSRLS` from reading the tables, including the owner.
- **The failure would have been hidden.** The job piped `pg_dump` into encryption and upload in `sh`, so a failed dump still uploaded a broken file and the job reported success.

Customers share a database, so a mistake in one group can't be fixed by restoring the whole cell. And a status page served by the platform goes down with it.

## Decision

1. **A read-only backup role** (`uwh_backup`, `BYPASSRLS`, SELECT only) does the nightly dump. The job writes the dump to a file, checks it with `pg_restore --list`, and only then encrypts and uploads it.
2. **`infra/dr/drill.sh`** backs up, restores into a new database, and compares row counts, row-level security settings and policies. It runs in CI on every pull request, and with real data every month.
3. **`uwh:restore-group`** puts one group back from a restored copy, in one transaction:
   - backup rows are put back, and rows added since are removed;
   - append-only history is only added to;
   - users are inserted only if missing, because accounts are shared between groups;
   - row-level security is lifted only inside the transaction and forced again before commit;
   - it refuses a snapshot holding another group's rows.
4. **The status page.** HQ checks each cell's health endpoint every minute. Three misses in a row show the region as down; one shows it as slow. HQ staff with the pause role write incidents in plain words.
   - Each minute, HQ publishes `status.json` and a self-contained `index.html` to a separate storage disk (`UWH_STATUS_DISK`), so the page stays up when we're down.
   - The website's `/status` shows the same.

## Consequences

- Restoring a group briefly locks its tables while the transaction runs. That's fine for an emergency, and it's sub-second for a small group.
- The separate status storage (bucket and CDN on another provider or region) is a launch step.

# Disaster recovery

How we get customers back when something goes badly wrong, and how we prove it works. Backups themselves are in [backups.md](backups.md).

## Targets

| What                                | Target                                                                                 | How                                                          |
| ----------------------------------- | -------------------------------------------------------------------------------------- | ------------------------------------------------------------ |
| Data lost (recovery point)          | 5 minutes on the provider's point-in-time recovery; 24 hours from our own nightly copy | DigitalOcean PITR; `uwh-db-backup`                           |
| Time to get one customer group back | Under 1 hour                                                                           | `uwh:restore-group` from a restored copy (below)             |
| Time to get a whole cell back       | Under 4 hours                                                                          | Restore the copy into a new cluster and point the cell at it |
| Customers told                      | Within 15 minutes of us knowing                                                        | HQ → Status page (published to separate storage)             |

## The drill

`infra/dr/drill.sh` backs a database up the way the nightly job does and restores it into a new, empty database. It then compares every table's row count, every table's row-level security settings and the policies. It fails if anything differs.

It runs in CI on every pull request, against the schema. It's also run by hand with real data each month (step 5 below).

```bash
SOURCE_URL=postgresql://uwh_backup:…@host/uwh \
RESTORE_URL=postgresql://uwh_owner:…@host/uwh_restore_YYYYMMDD \
infra/dr/drill.sh
```

## Put one customer group back

Use this when one customer's data was damaged (a mistaken bulk change, a bad import) and every other customer must stay as they are.

1. Restore last night's copy (or a PITR fork) into a **new** database. Never restore over the live one. See backups.md.
2. Set `RESTORE_DATABASE_URL` to that database, as the owner role.
3. Look first:

   ```bash
   php artisan uwh:restore-group <group-id> --from=restored
   ```

   This shows, per table, what would be put back, what changed since the backup, and what was added since.

4. Apply:

   ```bash
   php artisan uwh:restore-group <group-id> --from=restored --apply
   ```

   This runs in one transaction:
   - rows from the backup are put back;
   - rows added since the backup are removed;
   - the audit log, signing events and published workflow versions are only added to, never changed;
   - other groups aren't touched;
   - row-level security is forced again before it commits.

5. Tell the customer what time their data is from, and what (if anything) they need to redo. Record it in HQ's audit log.

## Monthly

First Monday: restore last night's copy, run the drill against it, restore the acceptance group with `uwh:restore-group` on staging, and record the times here.

| Date       | Where                                        | Data                                                         | Backup    | Restore   | Group restore      | Result                                                                                                                                                |
| ---------- | -------------------------------------------- | ------------------------------------------------------------ | --------- | --------- | ------------------ | ----------------------------------------------------------------------------------------------------------------------------------------------------- |
| 2026-12-24 | Sandbox (Sprint 31B), PostgreSQL 17, 2 cores | Acceptance workspace (1.3 MB dump, 177 tables, 270 policies) | under 1 s | under 1 s | 0.4 s for 114 rows | Passed: identical copy. A damaged group (2 jobs deleted, 3 companies renamed, 1 row added) came back exactly; other data unchanged; RLS still forced. |
| —          | Staging                                      | Load-test workspace                                          | —         | —         | —                  | First run when staging is applied.                                                                                                                    |

The sandbox run shows the steps work. It says nothing about how long a production-sized database takes; that comes from the staging run.

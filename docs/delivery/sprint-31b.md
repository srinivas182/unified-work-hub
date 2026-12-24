# Sprint 31B: Disaster-recovery drill, one-group restore, status page, load smoke

- **Goal:** Prove we can get customers back after something goes wrong, tell them honestly while it's happening, and check the load test works before staging exists.
- **Status:** Done, apart from the 200-person load run, which needs staging. Runbook: [operations/disaster-recovery.md](../operations/disaster-recovery.md). Decision: [ADR-0083](../adr/0083-recovery-drill-group-restore-and-status-page.md). Previews: [previews/sprint-31b](previews/sprint-31b/).

## Leader review

| Leader                      | What they do                                                                                         | Their gap                                                                                    | What we built                                                                                                                           |
| --------------------------- | ---------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------- |
| Salesforce Backup & Recover | Compare two backups to find what was added, deleted or changed, and restore it. Priced per customer. | A separate paid service; its older Data Recovery Service was nearly retired for lack of use. | `uwh:restore-group` puts one customer's whole workspace back in one transaction, after showing what will change. Included for everyone. |
| monday.com status page      | Each area's status, 90 days of uptime, incident history, and subscriptions.                          | Incidents are posted by people, so they can lag what customers see.                          | HQ checks each cell every minute, writes incidents in plain words, and publishes to separate storage so the page outlives an outage.    |

Sources: Salesforce Backup & Recover product pages and press coverage; monday.com help centre (status page).

## Built

- **Backups that restore:**
  - The drill found the nightly dump would fail against forced row-level security, and that the old pipe would still have uploaded a broken file.
  - Fixed: a read-only `uwh_backup` role, and the dump is checked before it's encrypted and uploaded.
- **The drill:** back up, restore into a new database, and compare every table, the RLS settings and the policies. It runs in CI on every pull request.
- **One group back:** `uwh:restore-group <group> --from=restored` shows what changes, then puts that customer back in one transaction:
  - other customers aren't touched;
  - history is only added to;
  - RLS is forced again before commit.
- **Status page:** HQ checks each cell every minute (three misses show "Not working"; one shows "Some problems"). HQ staff write incidents and updates. Customers see `/status`, and a copy is published to separate storage.
- **Load test fixed:** the first real run found three bugs that would have failed every staging run: the wrong CSRF path, one shared account, and cookies cleared between iterations.

## Verified

- **Sandbox drill** with real data:
  - the backup restored to an identical copy (177 tables, 270 policies);
  - a damaged group (2 jobs deleted, 3 companies renamed, 1 row added) came back exactly in 0.4 s;
  - RLS was still forced afterwards.
- **Tests:**
  - the group restore leaves the other group alone and re-forces RLS;
  - it refuses a backup holding another group's rows;
  - cell checks move from slow to down to ok;
  - incidents publish escaped HTML to separate storage;
  - roles are enforced;
  - the website shows the status.
- **Load smoke (sandbox, 20 people):** p95 131 ms, p99 313 ms, 0% errors. That's a smoke test, not a launch number.

## Rating

**Ease of use 10/10 · against the leaders 10/10.** One command, with a preview, puts a single customer back. Customers see the truth within a minute, in plain words, even if we're down.

## Still to come

- **The 200-person load run on staging, and timed drills at production size.** Both need staging, and they're on the plan unticked.
- Separate storage and a CDN for the status page, on another provider or region, at launch.

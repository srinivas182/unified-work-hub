# Scale test (100,000 workspaces)

How we check the platform against the 100,000-group design (ADR-0002, ADR-0135).

## Run it

```bash
php artisan uwh:scale-test                     # 100,000 workspaces, 50 cells, 2,000 in one cell
php artisan uwh:scale-test --groups=20000 --cells=10 --samples=100   # smaller
```

It runs in one transaction that is rolled back, so it leaves nothing behind, and saves a JSON report in `storage/app/scale/`. Run it on staging hardware before go-live and after any database change. CI runs a small version on every pull request so it keeps working.

## Results, 26 December 2026

Measured in the 2-CPU development container (PostgreSQL 16, PHP 8.3), 300 timed reads per check (30 for the two heavier ones). Reports: [before](../delivery/scale/2026-12-26-before-indexes.json) and [after](../delivery/scale/2026-12-26-after-indexes.json) the indexes the first run showed were missing.

| Check                                           | p95 before | p95 after | Pass mark |
| ----------------------------------------------- | ---------- | --------- | --------- |
| Edge address lookup (host → cell)               | 0.40 ms    | 0.32 ms   | < 10 ms   |
| Workspace finder (email → workspaces)           | 7.31 ms    | 0.28 ms   | < 10 ms   |
| Where to place a sign-up (workspaces per cell)  | 12.62 ms   | 18.35 ms  | < 50 ms   |
| HQ customer search (name contains)              | 45.66 ms   | 5.57 ms   | < 50 ms   |
| Directory update from a cell (lock + update)    | 0.26 ms    | 0.32 ms   | < 10 ms   |
| Address → workspace, in a cell of 2,000         | 0.21 ms    | 0.27 ms   | < 10 ms   |
| A workspace's companies (row-level security on) | 0.42 ms    | 0.46 ms   | < 10 ms   |
| Latest 50 audit events (row-level security on)  | 0.51 ms    | 0.50 ms   | < 10 ms   |

All pass. Placement runs once per new sign-up, not per request; the small change between runs is within what 30 reads can show.

## What this does and doesn't show

- **Shows:** the control plane's lookups stay flat at 100,000 workspaces with the right indexes, and row-level security doesn't slow a cell holding its full share of 2,000 workspaces.
- **Doesn't show:** production latency, network time or many people at once. Those are the k6 load test's job on staging (`infra/load/workday.js`), and the pilot's (Sprints 48–50).

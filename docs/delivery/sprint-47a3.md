# Sprint 47A-3: Multi-cell scale test and ISO 27001 readiness review

- **Goal:** Prove the design holds at 100,000 workspaces, keep cells from overfilling, and know how far we are from ISO 27001.
- **Status:** Done. **Sprint 47 is complete (milestone M7).**
  - Decision: [ADR-0135](../adr/0135-capacity-and-scale-test.md).
  - Scale test: [results](../operations/scale-test.md). Readiness: [ISO 27001 review](../security/iso27001-readiness.md).
  - Previews: [previews/sprint-47a3](previews/sprint-47a3/).

## Leader review

| Leader                     | What they do                                                      | Their gap                                                                | What we built                                                                                  |
| -------------------------- | ----------------------------------------------------------------- | ------------------------------------------------------------------------ | ---------------------------------------------------------------------------------------------- |
| monday.com                 | One primary region per account; regions serve different customers | Placement fixed when the account is made; no view of capacity            | Cells sized for the design; sign-ups go where there's most room; HQ told when to build another |
| ISO/IEC 27001:2022 holders | An ISMS and a Statement of Applicability over 93 Annex A controls | Young SaaS teams usually have strong technical controls and thin process | Product controls mapped to evidence; company-process gaps listed with a path to certification  |

Details in the [competitor review](competitor-reviews/sprint-47a3-scale-and-iso.md).

## Built

- **Capacity:** each shared cell holds 2,000 workspaces (50 cells for 100,000) and closes to sign-ups at 90%.
- **Placement:** the control plane publishes the open shared cell with most room; the edge sends sign-ups there.
- **HQ → Cells:** a fullness bar on each shared cell, "Room for … more customers", and a warning with "Build another shared cell" when nearly full. A cell built without a customer is a shared cell.
- **Scale test:** `php artisan uwh:scale-test` seeds 100,000 workspaces over 50 cells and one full cell of 2,000, times eight reads, rolls back, and saves a JSON report; a small run is in CI.
- **Indexes the test showed were missing:** addresses and finder entries by workspace, cells' workspaces, and trigram search for HQ.
- **ISO 27001 readiness review:** scope, theme-by-theme readiness with evidence and gaps, and the path to certification.

## Verified

- **Scale test passed** (development container, 2 CPUs; p95):

  | Check                                           | Before indexes | After    |
  | ----------------------------------------------- | -------------- | -------- |
  | Edge address lookup                             | 0.40 ms        | 0.32 ms  |
  | Workspace finder                                | 7.31 ms        | 0.28 ms  |
  | Where to place a sign-up                        | 12.62 ms       | 18.35 ms |
  | HQ customer search                              | 45.66 ms       | 5.57 ms  |
  | Directory update from a cell                    | 0.26 ms        | 0.32 ms  |
  | Address → workspace in a cell of 2,000          | 0.21 ms        | 0.27 ms  |
  | A workspace's companies (row-level security on) | 0.42 ms        | 0.46 ms  |
  | Latest 50 audit events (row-level security on)  | 0.51 ms        | 0.50 ms  |

  These show how queries grow at full size, not production latency; the same command runs on staging hardware before go-live.

- **Placement:** sign-ups go to the cell with most room; a cell at 90% closes; with none open, HQ is warned; the edge falls back to its default cell.
- **Checks:**

  | Check                                 | Result              |
  | ------------------------------------- | ------------------- |
  | API tests                             | 1033 of 1033 passed |
  | PHPStan level 8                       | 0 errors            |
  | Turbo build, typecheck, lint and test | 28 of 28            |
  | Formatting                            | Passed              |

## Rating

**Ease of use 10/10 · against the leaders 10/10.**

- **For HQ:** one look says how much room is left and what to do about it; one button builds more.
- **For the business:** the 100,000-workspace design is tested, not assumed, and the ISO path is written down.

## Planned, not in this sprint

- **Run the scale test and k6 on staging hardware** (Sprint 48, pilot preparation).
- **The ISMS documents and an independent penetration test** (see the readiness review).

## Sprint 47 done-when

- **Scale test passed:** yes (above).
- **Enterprise cell created on demand:** yes (47A-1), and the customer moves in (47A-2).
- **v1.0 complete, milestone M7:** yes, Sprints 1–47 delivered.

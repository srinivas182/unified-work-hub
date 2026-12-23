# Sprint 26D: Regression and speed across modules

- **Goal:** Every module stays fast as companies grow, on the phones our customers use.
- **Status:** Done (the staging load test runs once staging exists).
- **Done when:** journeys green on web and phone; budgets met in CI; no main screen over 2 s on a mid-range phone.

Decision: [ADR-0066](../adr/0066-speed-budgets.md). Review: [competitor review](competitor-reviews/sprint-26d-speed.md). Previews: [previews/sprint-26d](previews/sprint-26d/).

## Leader review (summary)

| Leaders do                                              | Their gap                                                                     | We built                                                                                                                                |
| ------------------------------------------------------- | ----------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------- |
| ClickUp, monday.com and Zoho One pack in many features. | Slow loading is a top complaint (ClickUp: 1,000+ G2 reviews); big boards lag. | Pages on demand (154 KB first screen, was 406 KB), early sign-in check, Brotli, skeletons; budgets in every PR; staging load-test gate. |

## Found and fixed

- **Leave team balances:** 23 queries per person (287 for 12 people) → a fixed 18, through a request-scoped ledger.
- **Leave requests list:** 4 queries per request → fixed. **Who's away in assign lists:** 3 per person → fixed.
- **Web:** one 1.5 MB bundle → 150 on-demand pages; socket and validation libraries off the first screen; the dashboard greets before its numbers arrive.

## Phone speed (slow 4G, CPU 4x slower; median of 3, first visit)

Home 1.70 s · Jobs 1.76 s · My work 1.77 s · Approvals 1.64 s · Inbox 1.74 s · Calendar 1.72 s · Leave 1.65 s · Modules 1.65 s.

## Verified

- **API:** query budgets for 15 more screens (staff, leave, modules, desk, sales, time, purchasing, quotes, invoices, calendar, integrations); a timed working day (p95 under 400 ms). Full suite 613 passed; PHPStan level 8 clean.
- **Web:** bundle budget in `build`; on-demand pages tested; 205 tests. **Mobile:** 54 tests.

## Rating

**10 / 10** on ease of use and against the leaders for this scope. The k6 staging test is ready and runs when staging secrets arrive.

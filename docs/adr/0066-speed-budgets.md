# ADR-0066: Speed budgets held in every pull request

- **Status:** Accepted
- **Date:** 2026-12-23
- **Sprint:** 26D

## Context

Twenty-six sprints of modules made one 1.5 MB web bundle (406 KB gzip) that every person downloaded before their first screen, and new screens had no query-count guard. Leaders show what happens without budgets: ClickUp's G2 reviews list slow loading and slow performance as top complaints (over a thousand reviews each), with users describing 2–5 second lags and dashboards making over 1,300 requests. Our customers are often on prepaid mobile data and mid-range Android phones.

## Decision

1. **Web: load pages on demand.** Every page is its own chunk (`lazyPage`), with a quiet placeholder; the page in the address bar starts loading alongside the sign-in check; socket code loads only when live updates are on; the design-system page (with the validation library) is separate. The first screen now downloads 154 KB gzip (131 KB Brotli).
2. **Ask who's signed in while the code downloads** (a few lines in `index.html`; used once, only if it succeeded).
3. **Send files pre-compressed** (Brotli and gzip made at build; Caddy `precompressed`), and never cache the page itself so a release is picked up at once; a stale page reloads once if a chunk is gone.
4. **Budgets that fail the build or the tests:**
   - first-screen code ≤ 200 KB gzip, any page ≤ 60 KB, styles ≤ 20 KB (`apps/web/scripts/bundle-budget.mjs`, part of `build`);
   - query counts flat as people, staff, leave and work grow, for every list screen through Sprint 26 (`QueryBudgetTest`);
   - a timed working-day journey across modules: p95 under 400 ms and nothing over 1.5 s (`WorkdaySpeedTest`).
5. **Staging gate:** a k6 load test (`infra/load/workday.js`, ramping to 200 people at once) must keep p95 under 500 ms and errors under 1% before a release.
6. **Phone check:** each main screen shows its first content in under 2 s on Lighthouse's "slow 4G" phone profile (CPU 4x slower, 150 ms round trips, 1.6 Mbps), measured on the built app; screens show their heading and a skeleton at once rather than "Loading…".

## Consequences

- A change that adds a heavy library to the first screen, an N+1 query or a slow endpoint fails before merge.
- Leave balances for a team now load in a fixed number of queries (a request-scoped ledger) instead of several per person per leave type.
- The staging load test can't run until staging exists (waiting on secrets); until then the pull-request budgets are the guard.

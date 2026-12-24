# Load test baseline

**Method** ([ADR-0021](../adr/0021-hq-console-packages-and-production-cell.md)): `tests/load/workspace.js` (k6). Synthetic people sign in, open "me" and companies, look at people and roles, and pause 1–4 s between screens. 2 minutes ramp, 10 minutes steady, 1 minute down.

**Targets:** p95 under 500 ms for reads, sign-in p95 under 1.5 s, errors under 1%.

**How to run** (staging only, synthetic data):

1. On staging: `php artisan uwh:load-test-workspace --people=200`. It prints the address, account prefix and password.
2. GitHub → Actions → **Load test** → Run, with the address, prefix and number of people; store the password as the `LOAD_TEST_PASSWORD` secret.
3. Record the results below and attach `summary.json`.

## Results

| Date       | Build      | Cell size                                                                       | People (VUs) | Requests/s   | p95 read            | p95 sign-in | Errors | Notes                                                                             |
| ---------- | ---------- | ------------------------------------------------------------------------------- | ------------ | ------------ | ------------------- | ----------- | ------ | --------------------------------------------------------------------------------- |
| 2026-12-24 | Sprint 31B | Sandbox: 2 cores, PHP built-in server (4 workers), no OPcache tuning, no Octane | 20           | 4.7          | 131 ms (p99 313 ms) | included    | 0%     | `infra/load/workday.js` with a shorter ramp. A smoke run, not a launch number.    |
| 2026-12-24 | Sprint 31B | Same sandbox, no pauses (16 people)                                             | 16           | 32 (ceiling) | 612 ms              | —           | 0%     | Throughput ceiling of the sandbox, not of a cell.                                 |
| —          | —          | —                                                                               | 200          | —            | —                   | —           | —      | Launch target run on staging, when it's applied (needs the DigitalOcean account). |

The first real run (Sprint 31B) found that `workday.js` couldn't have passed on staging, for three reasons:

- it fetched the CSRF cookie from the wrong path, which returned 404;
- every virtual person shared one account, which trips the per-account sign-in limit;
- k6 cleared cookies between iterations, so everyone was signed out.

All three are fixed. Each virtual person now has their own account, signs in once, and stays signed in.

## Held in CI meanwhile

`tests/Feature/Platform/QueryBudgetTest.php`: the busiest screens make the same number of queries with 5 or 45 people and events (6–9 per request), within fixed budgets. This catches N+1 problems before any load test.

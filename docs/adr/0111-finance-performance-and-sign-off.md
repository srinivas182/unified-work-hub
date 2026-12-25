# ADR-0111: Finance performance, and the specialist sign-off pack

- **Status:** Accepted
- **Date:** 2026-12-25
- **Sprint:** 39C

## Context

Sprint 39's done-when is "finance suite signed off by specialists and released". Before real money, two things must be shown:

- the finance screens stay fast with a realistic year of data;
- an accountant and a payroll specialist can check the suite against their own figures, with everything they need in one place.

## Decision

1. **A measured load test** (`tests/Performance/FinancePerformanceTest.php`, group `performance`, outside the normal suite):
   - **The load:** a year of books with 60,036 ledger lines, 300 people paid monthly through the API, and 12 final pay runs.
   - **What's timed:** the screens a finance person opens. These are pay runs (start, change, open, finalise), the trial balance, profit and loss, balance sheet, dashboard, journals, EMP201, EMP501 and its file, the bank file and the money-only audit log.
   - **Budgets:**
     - a median under 1 second for each screen;
     - under 2 seconds for the EMP501 file;
     - under 5 seconds to start a 300-person pay run.
   - **Where the times go:** `storage/app/finance-performance.json`.
2. **Measure committed data, like production.**
   - The normal suite wraps each test in one transaction. With a big load, every read then checks thousands of uncommitted rows from nested savepoints.
   - Measured that way, the trial balance took 530 ms; the same rows committed took 22 ms. A copy of the same rows, under the same policies, read in about 20 ms.
   - So performance tests use `FreshCommittedDatabase`: migrate fresh, commit, and analyse once after the bulk load (production's autovacuum does that).
3. **Row-level security reads the tenant settings once per query.**
   - **Before:** policies called `current_setting()` and `string_to_array()` for every row.
   - **Now:** they use scalar sub-selects, which PostgreSQL runs once (an InitPlan). The rows allowed are the same.
   - **New tables:** `Rls::enable` and `Rls::guestAware` write the new form.
   - **Existing policies:** a reversible migration rewrites all 327 policies from PostgreSQL's own deparsed text (`RlsPolicyRewrite`), touching only the patterns it recognises.
   - **Kept true:** `RlsSettingsOnceTest` fails if any policy still reads a setting per row. `IsolationTest` and the cross-tenant tests prove the rewritten policies.
4. **Pay runs ask the company-wide SDL question once.**
   - **Before:** each payslip reloaded every employee to decide whether the company is over the SDL threshold, so 300 people meant 300 × 300 rows.
   - **Now:** the run decides once and passes the answer to each payslip.
   - **Also:** a new run creates its lines directly rather than looking each one up first.
5. **A trial-balance covering index was tried and dropped.** It made no measurable difference once the data was committed.
6. **The sign-off pack** ([finance sign-off pack](../delivery/finance-sign-off-pack.md)) gives the accountant and the payroll specialist:
   - the worked cases the tests prove, so they can check them by hand;
   - a checklist per area, with where to look;
   - the open SARS file questions;
   - the steps for the first e@syFile test import, bank file layouts and a live SimplePay run.
     Sign-off itself is theirs; the pack records it.

## Measured (2-core sandbox, PostgreSQL 16, medians of repeated runs)

| Screen                                  | Before | After  |
| --------------------------------------- | ------ | ------ |
| Start a pay run for 300 people          | 3.4 s  | 1.2 s  |
| Finalise a pay run (books, notices)     | 0.28 s | 0.27 s |
| Change one payslip                      | 67 ms  | 60 ms  |
| Open a pay run (300 payslips)           | 45 ms  | 44 ms  |
| Trial balance (60,036 lines)            | 34 ms  | 22 ms  |
| Profit and loss, a year                 | 35 ms  | 23 ms  |
| Balance sheet                           | 58 ms  | 37 ms  |
| Finance dashboard                       | 108 ms | 89 ms  |
| Journals, first page                    | 7 ms   | 7 ms   |
| EMP201 months                           | 8 ms   | 8 ms   |
| EMP501 reconciliation, 300 certificates | 377 ms | 375 ms |
| EMP501 file for e@syFile                | 0.76 s | 0.77 s |
| Bank payments file, 300 people          | 33 ms  | 30 ms  |
| Money-only audit log, first page        | 10 ms  | 9 ms   |

"Before" is the same committed load without decisions 3 and 4.

## Consequences

- **Performance:** every screen is well inside its budget on a small machine. Reports read 35–40% faster, and starting a pay run is about three times faster.
- **Every tenant table** benefits from the policy change, not only finance.
- **Rolling back:** the policy rewrite rolls back with the migration. `RlsPolicyRewrite::perRow` reads PostgreSQL's stored form, so nothing is left half-changed.
- **Not measured:**
  - many users at once: that's a load test on the staging cluster, with the k6 scripts from Sprint 26D;
  - books bigger than a year: the trend from these figures is linear in the lines read.
- **M6:** the specialists' sign-off and the release are the remaining step. They need people, not code.

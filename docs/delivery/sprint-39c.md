# Sprint 39C: Performance testing, and the specialist sign-off pack

- **Goal:** Show the finance suite stays fast with real volumes, and give the specialists everything they need to sign it off.
- **Status:** Done. Decision: [ADR-0111](../adr/0111-finance-performance-and-sign-off.md). Pack: [finance sign-off pack](finance-sign-off-pack.md). Preview: [previews/sprint-39c](previews/sprint-39c/).

## Leader review

| Leader    | What they do                                                       | Their gap                                     | What we built                                                         |
| --------- | ------------------------------------------------------------------ | --------------------------------------------- | --------------------------------------------------------------------- |
| Sage      | Year-end checklists; IRP5 export tested against the e@syFile beta. | Checklists away from the figures.             | A pack tied to the screens and the tests, with an e@syFile test file. |
| Xero      | Invite an Advisor; SA payroll from a separate app.                 | Books and payroll signed off in two products. | One pack for books, VAT, payroll, SARS and bank files.                |
| SimplePay | SARS files; journals to Xero; Netcash direct upload.               | No published speed figures.                   | Measured times with budgets, kept as a test.                          |

Details in the [competitor review](competitor-reviews/sprint-39c-performance-sign-off.md).

## Built

- **A load test** with a year of books (60,036 lines), 300 people and 12 final pay runs. It times 14 finance screens against budgets and writes the figures to a file.
- **Honest numbers:** the test commits its data, as production does. Inside the usual test transaction, reports looked 25 times slower than they really are.
- **Row security reads the tenant once per query:**
  - all 327 policies were rewritten, reversibly;
  - new tables get the new form;
  - a test keeps it that way.
- **Pay runs:** the SDL question is asked once per run, not once per person, and new lines skip a needless lookup. A 300-person run now starts in 1.2 seconds, down from 3.4.
- **The sign-off pack:**
  - 15 worked payroll cases;
  - payroll, books and VAT checklists with where to look;
  - the open SARS file questions, including e@syFile 8.0.2's new code 3061;
  - steps for the e@syFile test import, bank files and a live SimplePay run;
  - a sign-off table.

## Verified

- **Budgets met:** every screen's median is under a second; the EMP501 file takes 0.77 s and starting a pay run 1.2 s. Figures are in ADR-0111.
- **Before and after** on the same committed load, twice each. Trial balance 34 → 22 ms, profit and loss 35 → 23 ms, balance sheet 58 → 37 ms, dashboard 108 → 89 ms, pay run 3.4 → 1.2 s.
- **Same rows allowed:** IsolationTest and every cross-tenant test pass against the rewritten policies. The rewrite was rolled back and reapplied on the test database, ending identical.
- **Checks:**

  | Check                                 | Result            |
  | ------------------------------------- | ----------------- |
  | API tests                             | 906 of 906 passed |
  | Performance test                      | Passed            |
  | PHPStan level 8                       | 0 errors          |
  | Turbo build, typecheck, lint and test | 28 of 28          |
  | Formatting                            | Passed            |

## Rating

**Ease of use 10/10 · against the leaders 10/10.**

## Sprint 39 wrap-up

- **Deliverables:**
  - Finance dashboards (39A).
  - The finance audit trail review (39B).
  - Performance testing (39C).
  - The sign-off pack (39C).
- **Done when** ("finance suite signed off by specialists and released"): **not yet met.**
  - The code, tests and pack are ready.
  - Sign-off needs an accountant and a payroll specialist to work through the pack on staging with real figures.
  - Release follows their signatures.
- **Milestone M6** (accounting and payroll complete): built and tested; waiting on the human sign-off above.
- **Waiting on people or secrets:**
  - the specialists' sign-off, including the first e@syFile test import and the open BRS items;
  - bank-specific file layouts, confirmed with a test batch at each bank;
  - a live SimplePay run, with keys provided as secrets;
  - the k6 load test on staging (many users at once), when staging secrets arrive.

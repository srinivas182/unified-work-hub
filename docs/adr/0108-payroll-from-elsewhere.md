# ADR-0108: Payroll from elsewhere into the books

- **Status:** Accepted
- **Date:** 2026-12-25
- **Sprint:** 38D

## Context

Some companies keep running payroll in SimplePay, Sage Payroll, PaySpace or VIP, but keep their books here. Their payroll cost still has to reach the books every month, without retyping it.

- **SimplePay** has a public read API (an API key per API user). It gives each pay run's accounting lines: debits and credits, each with a label and category.
- **Sage Payroll (South Africa)**, PaySpace and VIP export a pay run's journal or general ledger as a file. We found no public API for Sage Payroll South Africa; Sage's public payroll API is for its German product.

## Decision

1. **SimplePay on the Integrations page.** The SimplePay key is entered there like other providers. It is checked by listing SimplePay companies, and nothing is written to SimplePay. In Accounting → Set-up → Payroll journals, each company chooses which SimplePay company it is.
2. **Any payroll by file:** a CSV with a description column and debit and credit columns (or one amount column, debits positive).
   - "Description" wins over "Account" when both exist.
   - Totals rows are skipped.
   - South African number formats are read (`50 000,00`).
3. **Where lines land:**
   - **The key:** each line is known by its side and label. The company's UIF is a cost on the debit side and owed to SARS on the credit side.
   - **First guesses:**
     - debits go to salaries (6600);
     - PAYE, UIF and SDL to 2300;
     - net pay to salaries owed (2350);
     - other credits to payroll deductions owed (2360, created if needed).
   - **Remembered:** choices made on the check screen are kept for next time.
4. **Posting:**
   - **Once:** one balanced journal per pay run or file. Unbalanced lines are refused.
   - **Kind:** `payroll_import`, which can be reversed by hand. A reversed import can be brought in again, under a new source id made from the outside id.
   - **Source ids:** derived as UUIDs from the outside id.
5. **Not personal:** the lines are payroll totals by item, not per person.

## Consequences

- **What it gives:** companies that keep payroll elsewhere get payroll in their books in a minute a month. It also smooths moving to our payroll later.
- **Still to come:**
  - a first live run with a real SimplePay key;
  - a Sage Payroll API, if Sage publishes one for South Africa;
  - pushing hours from timesheets to SimplePay (SimplePay's bulk input exists, but its input names need confirming against a live account).

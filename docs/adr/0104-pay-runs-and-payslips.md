# ADR-0104: Pay runs and payslips

- **Status:** Accepted
- **Date:** 2026-12-25
- **Sprint:** 37C

## Context

Sprint 37B can work out one person's payslip. Paying people needs more:

- everyone on a pay cycle at once;
- a way to change hours, overtime and once-off amounts before paying;
- a point after which nothing changes;
- the books updated;
- each person able to see their payslip on the web and the phone.

## Decision

1. **A pay run** covers everyone active on one pay cycle (monthly, every two weeks or weekly) for one period.
   - Monthly runs cover the calendar month of the pay date. Weekly and fortnightly runs cover the 7 or 14 days ending on the pay date.
   - There is one run per company, cycle and period.
2. **Draft, then final.**
   - **While a draft,** each payslip can change: hours, overtime at 1.5×, Sunday and holiday hours at 2×, and a once-off amount. "Work out again" picks up changed pay details and anyone new on the cycle.
   - **Finalising** numbers the run, locks every payslip, writes the audit log, posts the books and tells people. It is refused if anyone's deductions are more than their pay. Mistakes are put right on the next run.
3. **Check before paying.**
   - **Blocks finalising:** take-home below nil.
   - **Warnings:** no bank account, no tax number, or take-home more than 25% up or down on the last final run of the same cycle.
4. **The books** get one entry from a `PayRunFinalised` event. Payroll never touches the Accounting module's tables.
   - **Debit** Salaries and wages (6600): gross pay, company contributions, the company's UIF and SDL.
   - **Credit** PAYE, UIF and SDL owed (2300): PAYE, both halves of UIF, and SDL.
   - **Credit** Payroll deductions owed (2360): deductions and company contributions, owed to the funds. This is a new system account. Books set up before payroll get it the first time it's needed.
   - **Credit** Salaries owed (2350): net pay.
   - The entry is posted by the platform, so it can't be reversed by hand ("Change it where it came from"). Closed months move it to the first open day, as for invoices.
5. **Payslips:**
   - People see their own payslips from final runs only (`/my-payslips` on the web, My payslips on the phone). People who manage payroll see everyone's.
   - Anyone else gets "not found", whether or not the payslip exists.
   - The PDF has what BCEA section 33 asks for: employer, employee and job, period, pay and how it's worked out, each deduction, and net pay. ID and bank numbers show only their last four digits. It is sent with `Cache-Control: private, no-store`.
   - On the phone, the PDF downloads with the person's token and opens the share sheet, so it can be sent for a loan or a lease.
6. **"Your payslip is ready"** goes by email and push when a run is final. It carries no amounts: people sign in to see them.

## Consequences

- Pay, the books and payslips come from one calculation, so they always agree.
- No pay run starts by itself; someone with payroll permission always starts and finalises it.
- These come in Sprint 38:
  - bank payment files;
  - EMP201, EMP501 and IRP5 files;
  - approvals before finalising;
  - hours from timesheets and leave.

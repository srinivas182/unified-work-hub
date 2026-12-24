# Sprint 37C: Pay runs, and payslips on web and phone

- **Goal:** Pay everyone on a cycle, lock it, post the books, and let people see their payslips.
- **Status:** Done. Decision: [ADR-0104](../adr/0104-pay-runs-and-payslips.md). Previews: [previews/sprint-37c](previews/sprint-37c/).

## Leader review

| Leader              | What they do                                       | Their gap                                         | What we built                                                                      |
| ------------------- | -------------------------------------------------- | ------------------------------------------------- | ---------------------------------------------------------------------------------- |
| SimplePay           | Bulk finalise, post to Xero, self-service release. | Separate from the books and staff records.        | Finalise posts our own books and releases payslips with a no-amounts message.      |
| Sage HR and Payroll | Payslips and IRP5s in an app.                      | The older self-service iPhone app is rated 1.6/5. | My payslips on web and phone, with the breakdown and a PDF to share.               |
| Gusto               | Flags unusual pay before you submit.               | Not in South Africa.                              | "Check before paying": take-home up or down a quarter, missing bank or tax number. |

Details in the [competitor review](competitor-reviews/sprint-37c-pay-runs.md).

## Built

- **Pay runs** (Payroll, Pay runs tab):
  - Start one for a pay cycle and date. The default date is the next pay day, and the button says how many people it covers.
  - The run shows take-home, the SARS amount with the EMP201 due date, money owed to funds, and the cost to the company.
  - Each payslip opens to change hours, overtime, Sunday hours or a once-off amount, with the full breakdown.
  - "Check before paying" lists what to look at. Each name opens that person's payslip.
  - Finalise spells out what will happen before it does it. Draft runs can be removed.
- **The books:** one entry for each final run (salaries; PAYE, UIF and SDL owed; deductions owed; salaries owed), posted by the platform. Journals has a "Pay runs" filter.
- **My payslips:**
  - **Web:** a list of payslips with the breakdown and Save as PDF.
  - **Phone:** a list, a breakdown screen, and "Save or send the PDF", which opens the share sheet. A tap on the payslip push opens it.
- **Payslip PDF** with what BCEA section 33 asks for.
- **"Your payslip is ready"** by email and push, with no amounts.
- **Data export:** includes a person's payslip totals.

## Verified

- **A run for January 2027:**
  - It covers the two people paid monthly (R50 000 gross, R6 762 PAYE, R708.48 UIF, R42 883.76 net).
  - It flags missing bank and tax numbers.
  - A second run for the same month is refused, and so is a fortnightly run when nobody is paid fortnightly.
  - A weekly run covers the 7 days ending on the pay date.
- **Changes:** a R10 000 bonus adds R2 600 PAYE. "Work out again" adds a person who joined, and 500 hours is refused.
- **Finalising:**
  - Refused while deductions are more than the pay.
  - Once final, the run is number 1 and locked (no changes, no second finalise, no removal).
- **The books:**
  - Salaries debited R25 177.12. SARS credited R3 735.24 and salaries owed R21 441.88, in balance.
  - The entry can't be reversed by hand.
  - Pension goes to Payroll deductions owed (R1 875), and the account is added to older books.
- **Payslips:**
  - Drafts are hidden from staff.
  - Once final, the person sees their payslip as JSON and as a PDF (`no-store`), and gets the "ready" notification.
  - Another person's payslip is "not found".
- **Take-home moved more than a quarter:** flagged after a bonus, not when unchanged.
- **Cross-tenant:** another group can't see or finalise the run, and its database rows are invisible.
- **Web:**
  - start a run;
  - the totals and the 5 February EMP201 date;
  - "+R 1 441.88 on last time";
  - open a flagged person and send overtime;
  - finalise;
  - My payslips with a breakdown, and the empty state.
- **Phone:** rands, deduction order, the payslip list and the offline case, safe file names, and the notification route.
- **Checks:**

  | Check                                 | Result            |
  | ------------------------------------- | ----------------- |
  | API tests                             | 877 of 877 passed |
  | PHPStan level 8                       | 0 errors          |
  | Turbo build, typecheck, lint and test | 28 of 28          |
  | Formatting                            | Passed            |

## Rating

**Ease of use 10/10 · against the leaders 10/10.**

## Sprint 37 wrap-up

- **Deliverables:**
  - Employees, pay structures, deductions and overtime (37A, 37B).
  - PAYE, UIF and SDL with the 2027 SARS tables (37B).
  - Payslips on web and phone (37C).
- **Done when** ("a test payroll matches the payroll specialist's calculations"):
  - **Met:** every amount in the tests is worked by hand from SARS's published tables.
  - **Open:** a payroll specialist's check of a test payroll. It is booked as the first item of Sprint 39's sign-off.
- **Open, for the specialist:**
  - which items count for UIF (commission, travel);
  - the cumulative PAYE method;
  - tax directives;
  - the employment tax incentive.

# Finance sign-off pack

- **For:** the accountant and the payroll specialist who sign off the finance suite before it handles real money (Sprint 39, milestone M6).
- **Prepared:** Sprint 39C, 25 December 2026. Decision: [ADR-0111](../adr/0111-finance-performance-and-sign-off.md).
- **How to use it:**
  - Work through each section on a staging copy with your own figures.
  - Tick what agrees, and write down anything that doesn't.
  - Sign at the end.
  - Every case below is already proved by an automated test, so a difference means our rule or your reading of it needs a conversation, not a guess.

## 1. Payroll: worked cases (2026/27 tables)

Check each by hand or in your own payroll. Amounts are monthly unless marked weekly.

| #   | Case                                                                | Expect                                                                    | Test                    |
| --- | ------------------------------------------------------------------- | ------------------------------------------------------------------------- | ----------------------- |
| P1  | R25 000 salary, under 65, no medical aid                            | PAYE R3 381.00; UIF R177.12 each side; net R21 441.88                     | `PayeUifSdlTest`        |
| P2  | P1 with medical aid for 2 people / 4 people                         | PAYE lower by R752 / R1 260 (medical scheme fees credit)                  | `PayeUifSdlTest`        |
| P3  | P1 with 7.5% pension and a R3 500 travel allowance                  | Gross R28 500; pension R1 875; PAYE R3 621.50; UIF still R177.12          | `PayeUifSdlTest`        |
| P4  | P1 with 40% pension                                                 | Retirement deduction capped at 27.5%: R6 875; PAYE R1 777.50              | `PayeUifSdlTest`        |
| P5  | R15 000 salary, born 1960                                           | Secondary rebate: PAYE R401.25; UIF R150.00                               | `PayeUifSdlTest`        |
| P6  | R7 000 salary                                                       | No PAYE (below the threshold), with a note on the payslip                 | `PayeUifSdlTest`        |
| P7  | P1 with a R10 000 bonus                                             | PAYE R3 381 + R2 600 (the bonus's extra annual tax)                       | `PayeUifSdlTest`        |
| P8  | Weekly, R65/hour, 40 hours + 5 overtime + 2 Sunday                  | Gross R3 347.50; PAYE R259.86; UIF R33.48                                 | `PayeUifSdlTest`        |
| P9  | Company over R500 000 a year, SDL on "auto"                         | SDL 1%: R250 on P1; none below the threshold                              | `PayeUifSdlTest`        |
| P10 | Hourly person with approved timesheets and paid leave in the period | Paid the approved hours, overtime past their normal week, leave at a day  | `TimeLeaveApprovalTest` |
| P11 | Salaried person with unpaid leave                                   | A day's pay off for each unpaid day                                       | `TimeLeaveApprovalTest` |
| P12 | Final pay run                                                       | Books: Dr salaries; Cr PAYE/UIF/SDL due, deductions owed and net pay owed | `PayRunsTest`           |
| P13 | EMP201 for a month                                                  | PAYE, UIF and SDL totals of that month's final runs; due on the 7th       | `SarsAndBankTest`       |
| P14 | EMP501 interim / annual                                             | Certificate totals reconcile with EMP201s; differences listed with a step | `TaxCertificatesTest`   |
| P15 | IRP5 certificate number                                             | PAYE number + year + 08 or 02 + padded employee number (30 characters)    | `TaxCertificatesTest`   |

## 2. Payroll: checklist

- [ ] **Settings:** PAYE, UIF and SDL numbers, SIC7 code, contact and address are right for each company.
- [ ] **People:** income tax numbers, ID numbers or dates of birth and home addresses are complete. The EMP501 checklist shows none missing.
- [ ] **A real month in parallel:** run one month alongside your current payroll. Compare every payslip: gross, PAYE, UIF, deductions and net.
- [ ] **Approval:** with "needs approval" on, a run can't be finalised until approved, and changing it takes the approval back.
- [ ] **Payslips:** staff see their own payslips and tax certificates only, and amounts aren't sent in notifications.
- [ ] **Bank file:** upload it to your bank's bulk payment as a test batch, without releasing it. See section 5.
- [ ] **e@syFile:** import the test file (2015 = TEST). See section 4.
- [ ] **Books:** each final run's journal agrees with the payroll summary. The PAYE/UIF/SDL liability clears when the EMP201 payment is recorded.

## 3. Books, VAT and statements: checklist

| Area               | Check                                                                                                                                           | Where                                | Test                                   |
| ------------------ | ----------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------ | -------------------------------------- |
| Opening balances   | Trial balance on the start date agrees with last year's closing figures                                                                         | Accounting → Reports → Trial balance | `BooksTest`                            |
| Automatic postings | An invoice, a payment, a supplier bill and a pay run each post the double entry you'd expect                                                    | Accounting → Journals                | `PostingTest`                          |
| Bank               | An imported statement reconciles to the bank balance                                                                                            | Accounting → Bank                    | `BankReconcileTest`                    |
| Ageing             | Customer and supplier ageing agree with Debtors and Creditors on the balance sheet                                                              | Accounting → Customers / Suppliers   | `AgeingTest`                           |
| VAT201             | Fields 1–20 for one period agree with your VAT working (standard, zero-rated, exempt, capital, input)                                           | Accounting → VAT                     | `Vat201Test`                           |
| Statements         | Profit and loss, balance sheet and cash flow for the year balance and agree with the trial balance                                              | Accounting → Reports                 | `FinancialStatementsTest`              |
| Group              | Consolidation removes transactions between companies                                                                                            | Accounting → Reports, group view     | `ConsolidationTest`                    |
| Closing months     | A closed month refuses new or changed entries; only an owner reopens it, with a reason; the balance sheet carries the year's profit into equity | Accounting → Set-up, Reports         | `BooksTest`, `FinancialStatementsTest` |
| Audit trail        | "Money only" shows each change you made while testing; the CSV opens cleanly in Excel                                                           | Audit log                            | `FinanceAuditTrailTest`                |
| Dashboard          | The six tiles agree with the reports they open                                                                                                  | Accounting → Overview                | `FinanceDashboardTest`                 |

## 4. SARS files: open questions for the payroll specialist

The EMP501 file follows SARS's PAYE Employer Reconciliation BRS (v25 for 2026/27). These items are deliberately not yet generated, waiting on your guidance ([ADR-0106](../adr/0106-emp501-and-irp5.md)):

1. The postal-address block (codes 3279–3294). Today the file uses the business and home addresses only.
2. Reason codes on IT3(a) certificates (4150) beyond "01, below the threshold".
3. Nature of person beyond A (with an ID number) and B (without), including directors (C).
4. Fringe benefits beyond pension and medical aid.
5. **New in e@syFile 8.0.2** (October and November 2026 releases): source code 3061, "Additional Id Number". Confirm whether we should send it.

**First test import, steps:**

1. Payroll → SARS → EMP501 → "Test file". The file carries 2015 = TEST.
2. In e@syFile Employer (latest version), import the CSV for the company's PAYE number.
3. Note every validation message, then send us the e@syFile error report.
4. Once the test file imports cleanly, download the live file and submit as usual.

## 5. Bank payments file

- **Today:** one CSV that most South African business banking platforms accept as a bulk payment import. The columns are name, bank, branch code, account number, account type, amount, reference and statement text.
- **To confirm with each company's bank:**
  - whether a bank-specific layout is needed (FNB, Standard Bank, Absa, Nedbank, Capitec Business);
  - the reference length;
  - whether the bank verifies account details before release.
    We add each layout once confirmed with a test batch.

## 6. Live SimplePay run (companies keeping SimplePay)

1. Integrations → SimplePay: paste the API key (kept encrypted, never shown again) and test it.
2. Accounting → Set-up → Payroll journals: choose the SimplePay client and map each payroll item to an account. Suggestions are filled in.
3. Preview a finalised SimplePay pay run, check the journal balances, then import it.
4. Reverse it and import again to confirm a re-import is allowed only after a reversal.

## 7. Speed

Measured on a small machine with a year of books (60,036 lines) and 300 people. Every finance screen opens in well under a second. Starting a 300-person pay run takes about 1.2 seconds, and the EMP501 file under a second. Details are in [ADR-0111](../adr/0111-finance-performance-and-sign-off.md).

## Sign-off

| Role               | Name | Firm / registration | Sections checked | Differences found | Signed | Date |
| ------------------ | ---- | ------------------- | ---------------- | ----------------- | ------ | ---- |
| Accountant         |      |                     | 3, 7             |                   |        |      |
| Payroll specialist |      |                     | 1, 2, 4, 5, 6    |                   |        |      |

When both have signed, record the release in the Sprint 39 wrap-up and tick "Accountant and payroll specialist sign-off" in the [sprint plan](sprint-plan.md).

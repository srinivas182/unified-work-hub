# ADR-0102: Payroll foundations

- **Status:** Accepted
- **Date:** 2026-12-25
- **Sprint:** 37A

## Context

South African small businesses pay people with SimplePay, Sage Payroll or PaySpace next to their accounting software. Xero has no South African payroll of its own and points to apps such as SimplePay. We want payroll inside the platform, built on the staff records that already exist (Sprint 26), with the strictest care for the most sensitive data we hold.

## Decision

1. **A new optional module, Payroll** (`app/Modules/Payroll`):
   - It depends on Staff.
   - It has one permission, `payroll.pay.manage` ("Set up pay and see everyone's salaries", marked sensitive). This goes to group admins, group finance, company owners and finance.
   - Everyone sees their own payslips without it (37C).
2. **Settings per company:** pay day, PAYE/UIF/SDL references (checked as 7xxxxxxxxx, Uxxxxxxxxx, Lxxxxxxxxx), and SDL as "work it out" (over R500 000 a year), always or never.
3. **Earnings, deductions and company contributions are data:**
   - Each has its IRP5 source code, the share that is taxed (travel allowance 80%), whether it counts for UIF, whether it lowers taxable pay (pension and retirement funds), and whether it is a fixed amount or a percentage of basic.
   - A company starts with 13 common ones: basic 3601, overtime 3607, commission 3606, bonus 3605, travel 3701, cellphone 3713, pension 4001, retirement annuity 4006, medical aid 4005, loan, garnishee, company pension 3817 and company medical 3810.
   - Basic and overtime can be renamed but not put away. Others can be added.
4. **People come from staff records:**
   - Each person has a pay basis (monthly salary, or hourly), how often they are paid, normal hours a week (the base for overtime), and the number of people on a medical scheme (for the tax credit).
   - **ID numbers** are checked (13 digits, a real date of birth, the Luhn check digit). The date of birth comes from the ID, and is needed for the age rebates.
   - **Income tax numbers** are checked (10 digits starting with 0–3 or 9, the Luhn check digit).
   - **Bank details:** bank, account number, account type, and the universal branch code filled in.
   - Each person also has regular earnings and deductions, as amounts or percentages of basic.
5. **Sensitive data:**
   - Tax numbers, ID numbers and bank account numbers are encrypted at rest. They are never sent back, only "on file" and the last four digits. Leaving a field empty keeps what is stored.
   - The audit log records which fields changed, never their values.
   - A person's export shows only last digits.
   - Pay records are kept for five years (Tax Administration Act, section 29), which the erasure answer explains.
   - All tables are company-scoped with RLS.

## Consequences

- The tax engine (37B) and pay runs and payslips (37C) build on this data.
- These come later: leave and timesheets feeding pay, submissions (EMP201, EMP501, IRP5) and links to Sage Payroll and SimplePay (Sprint 38).

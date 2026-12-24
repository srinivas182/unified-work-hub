# Sprint 37A: Employees and pay structures

- **Goal:** Everyone's pay set up correctly, with their sensitive details kept safe.
- **Status:** Done. Decision: [ADR-0102](../adr/0102-payroll-foundations.md). Previews: [previews/sprint-37a](previews/sprint-37a/).

## Leader review

| Leader       | What they do                                               | Their gap                                                     | What we built                                              |
| ------------ | ---------------------------------------------------------- | ------------------------------------------------------------- | ---------------------------------------------------------- |
| SimplePay    | SA payroll per employee. Self-service. IRP5/EMP201/EMP501. | A separate system. Reviewers call it best for basic payrolls. | Payroll on the staff records and books already here.       |
| Xero (SA)    | Points to payroll apps.                                    | No SA payroll of its own.                                     | Built in, with SA earnings, deductions and SARS codes.     |
| Sage Payroll | Full SA payroll.                                           | Separate product, expert-facing set-up.                       | Plain words, checks as you type, sensitive numbers hidden. |

Details in the [competitor review](competitor-reviews/sprint-37a-payroll-employees.md).

## Built

- **Payroll** (People and clients menu), for people who manage payroll:
  - **People:** everyone on the payroll with their pay and what's still needed (tax number, bank account). Staff not on the payroll can be added with one tap.
  - **A person's pay:** salary or hourly rate, how often, normal hours, ID number (or date of birth), tax number, medical scheme members and bank details. Numbers on file show only their last digits.
  - **Every pay day:** regular earnings, deductions and company contributions, as amounts or a percentage of basic.
  - **Earnings and deductions:** the 13 starting ones with SARS codes and tax rules in plain words. You can add your own.
  - **Settings:** pay day, the PAYE, UIF and SDL references, and SDL (work it out, always or never).

## Verified

- **Starting set:** 13 items in order, with the right SARS codes, 80% travel allowance and pension that lowers taxable pay.
- **References:** a wrong PAYE reference is refused, and a UIF reference is saved in upper case.
- **Items:** a duplicate name is refused, and basic can be renamed but not put away.
- **Adding someone:**
  - A wrong ID check digit or tax number is refused. Without an ID number or a date of birth, adding is refused.
  - Lerato is added as E001 with date of birth 1988-04-12 from her ID, FNB branch 250655 and account ending 4417.
  - No full number appears in the answer, and the database holds them encrypted.
  - Adding the same person twice is refused.
- **Changes:** changing salary keeps the stored numbers. The audit says "salary_minor, medical_members", without the values.
- **Regular items:** pension must be a percentage, and basic can't be added again.
- **Access:** staff and finance in another company can't see pay. Another group sees nothing, even in the database.
- **Web:** adding from staff, last digits only, regular items, and the tax rules in the list.

## Rating

**Ease of use 10/10 · against the leaders 10/10.**

## Still to come

- PAYE, UIF and SDL with the 2026/27 tables, and overtime (37B).
- Pay runs and payslips on the web and phone (37C).

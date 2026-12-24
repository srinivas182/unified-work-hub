# Sprint 37B: PAYE, UIF and SDL, and overtime

- **Goal:** Pay worked out exactly as SARS expects, and explained.
- **Status:** Done. Decision: [ADR-0103](../adr/0103-paye-uif-sdl.md). Previews: [previews/sprint-37b](previews/sprint-37b/).

## Leader review

| Leader       | What they do                         | Their gap                      | What we built                                                     |
| ------------ | ------------------------------------ | ------------------------------ | ----------------------------------------------------------------- |
| SimplePay    | PAYE, UIF, SDL and SARS submissions. | A separate system.             | The same rules next to the person's pay, with the PAYE explained. |
| Sage Payroll | Full statutory calculations.         | Separate, expert-facing.       | A live "What they'd get" as hours, overtime or a bonus change.    |
| Calculators  | One-off sums.                        | By hand, no trail, no payslip. | One tested calculator for every person and pay run.               |

Details in the [competitor review](competitor-reviews/sprint-37b-paye.md).

## Built

- **SARS tables for the 2027 tax year:** brackets, rebates by age, thresholds, the medical credit, the UIF ceiling, the SDL threshold, the retirement cap and the BCEA threshold. Pay dates outside the tax years we have are refused.
- **The pay calculator:**
  - **PAYE:** worked out the annualising way, with bonuses taxed as irregular pay.
  - **Retirement funds:** contributions are capped at 27.5% and R430 000.
  - **UIF:** 1% each, up to the ceiling.
  - **SDL:** 1%, worked out automatically.
  - **Overtime:** 1.5 times, with double for Sundays and public holidays.
  - **Hourly pay:** paid on the hours worked.
- **"What they'd get"** on each person's pay:
  - pay date, overtime and Sunday hours, and anything once-off;
  - earnings, deductions (PAYE, UIF and others) and net pay into the bank;
  - what the company also pays (UIF, SDL, contributions) and the cost to the company;
  - "How the PAYE was worked out".
- **Pay day** moves to the working day before a weekend or a fixed public holiday.

## Verified (each amount worked by hand from SARS's figures)

- **R25 000 a month:** R3 381.00 PAYE, R177.12 UIF each, R21 441.88 net.
- **Medical credit:**
  - With two people on a medical scheme, PAYE is R752 less.
  - With four people, it's R1 260 less.
- **Pension, travel allowance and cap:**
  - 7.5% pension and a R3 500 travel allowance (80% taxed): R3 621.50 PAYE. UIF leaves the allowance out.
  - 40% pension is capped at 27.5%: R1 777.50 PAYE.
- **Age and threshold:**
  - Aged 66 on R15 000: R401.25 PAYE, using the over-65 rebate.
  - R7 000 a month: no PAYE, with a note.
- **Bonus:** R10 000 on R25 000 adds R2 600 PAYE that month.
- **Hourly, weekly:** R65 an hour for 40 hours, with 5 overtime hours and 2 Sunday hours:
  - gross R3 347.50;
  - PAYE R259.86;
  - UIF R33.48.
- **BCEA:** a salaried manager above the threshold gets the overtime note.
- **SDL:**
  - 1% (R250) when set to always.
  - With "work it out", nothing at a R300 000 payroll, then charged once a second person takes it over R500 000.
- **Tax tables:** a March 2027 pay date is refused. The bracket boundaries, rebates and credits match SARS.
- **Web:**
  - net pay and PAYE shown;
  - overtime and a bonus are sent to the calculator;
  - pay day skips Christmas, Heritage Day and weekends.

## Rating

**Ease of use 10/10 · against the leaders 10/10.**

## Still to come

- Pay runs, and payslips on web and phone (37C).
- The payroll specialist's check of a test payroll (the Sprint 37 done-when).

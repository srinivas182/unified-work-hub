# ADR-0103: PAYE, UIF and SDL

- **Status:** Accepted
- **Date:** 2026-12-25
- **Sprint:** 37B

## Context

Pay has to match what SARS expects to the cent. The figures for the 2027 tax year (1 March 2026 to 28 February 2027) were gazetted with Budget 2026.

**Income tax brackets:**

| Taxable income   | Tax                                           |
| ---------------- | --------------------------------------------- |
| Up to R245 100   | 18%                                           |
| From R245 100    | R44 118 + 26% of the amount above R245 100    |
| From R383 100    | R79 998 + 31% of the amount above R383 100    |
| From R530 200    | R125 599 + 36% of the amount above R530 200   |
| From R695 800    | R185 215 + 39% of the amount above R695 800   |
| From R887 000    | R259 783 + 41% of the amount above R887 000   |
| Above R1 878 600 | R666 339 + 45% of the amount above R1 878 600 |

**Other figures:**

- **Rebates:** R17 820 for everyone, plus R9 765 from age 65, plus R3 249 from age 75.
- **Thresholds:** R99 000 under 65, R153 250 from 65, R171 300 from 75.
- **Medical scheme fees tax credit:** R376 a month for each of the first two people, R254 for each more.
- **UIF:** 1% from the employee and 1% from the employer, on pay up to R17 712 a month (unchanged since 1 June 2021).
- **SDL:** 1% of pay for employers whose payroll is over R500 000 a year.
- **Retirement fund deduction:** up to 27.5% of pay, capped at R430 000 a year (Budget 2026).
- **BCEA earnings threshold:** R269 600.90 a year from 1 May 2026.

## Decision

1. **Tax years are data** (`TaxYear`): brackets, rebates, thresholds, credits, the UIF ceiling, the SDL threshold and the retirement cap, in cents. Each year is added when it is gazetted. A pay date in a year we don't have is refused ("Tax tables not loaded"), never guessed.
2. **PAYE uses SARS's annualising method:**
   - The period's regular taxable pay is turned into a year: earnings by their taxed share, plus taxable company contributions (3817 retirement, 3810 medical).
   - Retirement fund contributions come off: the person's own, and the company's, which counts as theirs. They are capped at 27.5% and R430 000.
   - The year is taxed with the brackets, less the rebates for the person's age on the last day of the tax year.
   - The result is shared over the pay days in a year (12, 26 or 52), less the medical credit, and never goes below nil.
   - Bonuses are irregular. They are taxed as the extra tax they add to the year, all in the period they're paid.
3. **UIF** is 1% each on the earnings that count for UIF, up to the ceiling for the period (R17 712 × 12 ÷ pay days a year).
4. **SDL** is 1% of pay plus taxable company contributions when the company pays it. In "work it out" mode, that is once active people's yearly pay passes R500 000.
5. **Overtime:**
   - The hourly rate is the hourly pay, or the monthly salary × 12 ÷ 52 ÷ normal weekly hours.
   - Overtime is paid at 1.5 times, and Sundays and public holidays at double (BCEA sections 10 and 16).
   - Someone earning above the BCEA threshold can still be paid overtime, with a note saying it isn't required by law.
6. **Rounding:** tax on the year is in cents, and each period's PAYE, UIF and SDL is rounded to the nearest cent.
7. **"What they'd get"** shows one person's payslip for a pay date, with overtime and anything once-off. It is worked out on the server by the same calculator the pay runs will use (37C).

## Consequences

- Each amount can be explained in one paragraph. "How the PAYE was worked out" shows the figures.
- These come later, or when a payroll specialist asks for them:
  - the cumulative (year-to-date) method;
  - tax directives;
  - fringe benefits beyond retirement and medical;
  - the employment tax incentive.
- The specialist's sign-off on the test payroll is the Sprint 37 done-when.

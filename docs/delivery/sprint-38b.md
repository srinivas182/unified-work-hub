# Sprint 38B: EMP501 reconciliation and IRP5 tax certificates

- **Goal:** The twice-yearly SARS reconciliation from the pay runs, with tax certificates for everyone.
- **Status:** Done. Decision: [ADR-0106](../adr/0106-emp501-and-tax-certificates.md). Previews: [previews/sprint-38b](previews/sprint-38b/).

## Leader review

| Leader              | What they do                             | Their gap                                        | What we built                                                   |
| ------------------- | ---------------------------------------- | ------------------------------------------------ | --------------------------------------------------------------- |
| SimplePay           | A checklist, then export to e@syFile.    | Checking against the EMP201s is a separate step. | The checklist, the file and the EMP201 match on one screen.     |
| SARS e@syFile       | Checks and submits the certificate file. | Doesn't make the file.                           | The file in SARS's layout, with a test file first.              |
| Sage HR and Payroll | IRP5s in the employee app.               | The older self-service app is rated 1.6/5.       | Tax certificates in My payslips with plain names for each code. |

Details in the [competitor review](competitor-reviews/sprint-38b-emp501.md).

## Built

- **EMP501 and tax certificates** (SARS tab):
  - Choose the tax year and interim or annual. The one that's due next opens first.
  - Totals: how many IRP5s and IT3(a)s, the due date, and PAYE, UIF and SDL on the certificates against the EMP201s declared, with the difference.
  - "SARS needs these before the file can be made" lists what's missing for the company and for each person.
  - A table of certificates, each with a PDF.
  - "File for e@syFile" and "Test file".
- **Settings, for the EMP501:** contact person, phone and email, SIC7 code, business address.
- **People:** home address (the street is encrypted).
- **My payslips:** tax certificates for each tax year, with "so far" until the year ends.

## Verified

- **The checklist:** a missing PAYE number, SIC7 code, tax number and home address are each listed, and the file is refused.
- **Interim period (March to August):**
  - Two people over two months, plus a September run that's left out.
  - PAYE is R6 762.00. UIF is R988.48: Thabo R708.48 and Lerato R280.00.
  - The difference from the one EMP201 recorded is shown.
  - Thabo gets an IRP5 and Lerato (below the threshold) an IT3(a).
- **The file:**
  - **Header:** starts `2010,"Ekasi iT Solutions",2015,"TEST",2020,7000000006`, with the period 202608 and SIC7, and ends `2081,"ZA",9999`.
  - **Thabo's record:**
    - certificate `70000000062027080000000000E001`, ID, date of birth, tax number;
    - 12 pay periods with 2 worked;
    - home address and bank details;
    - `3601,50000,3699,50000,4102,6762.00,4141,708.48,4149,7470.48,9999`.
  - **Lerato's record:** IT3(a), nature B, no bank (3240 0), UIF R280.00, reason 4150 "01", no PAYE code.
  - **Trailer:** `6010,3,9999`.
- **Company pension (annual):** 7.5% from the employee and 10% from the company on R25 000 gives `3601,25000,3817,2500,3699,27500,4001,4375,4472,2500`.
- **People's certificates:**
  - The person sees their 2027 certificate and gets the PDF (`no-store`).
  - Someone else's, or a year with no pay, is "not found".
  - Staff can't see the EMP501, and another group can't see any of it.
- **Web:** the reconciliation due next, the checklist with the file blocked, and "everything is here" with the difference.
- **Checks:**

  | Check                                 | Result            |
  | ------------------------------------- | ----------------- |
  | API tests                             | 885 of 885 passed |
  | PHPStan level 8                       | 0 errors          |
  | Turbo build, typecheck, lint and test | 28 of 28          |
  | Formatting                            | Passed            |

## Rating

**Ease of use 10/10 · against the leaders 10/10.**

## Still to come

- **Next (38C):** timesheets and leave feeding pay runs, and approvals before finalising.
- **With the specialist (Sprint 39):** a first test import into e@syFile, plus the open BRS items in ADR-0106.

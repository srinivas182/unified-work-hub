# Sprint 38D: Sync with Sage Payroll and SimplePay

- **Goal:** Companies that keep payroll elsewhere get it into their books without retyping.
- **Status:** Done. Decision: [ADR-0108](../adr/0108-payroll-from-elsewhere.md). Previews: [previews/sprint-38d](previews/sprint-38d/).

## Leader review

| Leader                      | What they do                                           | Their gap                                | What we built                                                           |
| --------------------------- | ------------------------------------------------------ | ---------------------------------------- | ----------------------------------------------------------------------- |
| SimplePay and Xero          | Pay runs posted to Xero; an API with accounting lines. | Only for Xero users.                     | SimplePay pay runs into our books, with each line's account remembered. |
| Syft, Puzzle                | Payroll data into reporting or books.                  | A separate tool, or not in South Africa. | Built in, plus a file route for any payroll.                            |
| Sage Payroll, PaySpace, VIP | Journal exports.                                       | Retyped by hand.                         | Read, checked and posted once.                                          |

Details in the [competitor review](competitor-reviews/sprint-38d-payroll-journals.md).

## Built

- **SimplePay on the Integrations page** (key checked by listing SimplePay companies; read-only).
- **Accounting → Set-up → Payroll journals:**
  - **SimplePay:** choose the SimplePay company, then see its pay runs, each marked "In the books" or with "Bring in".
  - **Any other payroll:** upload its journal CSV with a pay date and description.
  - **The check screen:**
    - each line's debit or credit and where it lands;
    - first guesses, which you can change and which are remembered;
    - the totals, with posting refused if they don't balance.
  - **Posting:** one journal, which can be reversed and brought in again.

## Verified

- **Connecting:** SimplePay connects on the Integrations page and the company list shows.
- **A SimplePay pay run (R50 354.24):**
  - Basic and the company's UIF go to 6600.
  - PAYE and both UIF halves go to 2300, pension to 2360, and net pay to 2350.
  - The company's UIF is moved to its own cost account, and that choice is remembered for the debit side only.
  - Bringing the run in twice gives the same journal, and the run shows "In the books".
- **Reversing:** a reversed import shows as not in the books, and bringing it in again makes a new journal.
- **A Sage-style file:**
  - The account and description columns, `50 000,00` and the totals row are read correctly.
  - The lines balance and are posted once.
  - A file without the right columns is refused, and so is one that doesn't balance.
- **A changed key:** "SimplePay refused the key". Staff can't import, and another group sees nothing.
- **Web:**
  - the connect prompt and the file form;
  - Bring in, changing net pay's account, and posting with mappings keyed by side and label.
- **Checks:**

  | Check                                 | Result            |
  | ------------------------------------- | ----------------- |
  | API tests                             | 895 of 895 passed |
  | PHPStan level 8                       | 0 errors          |
  | Turbo build, typecheck, lint and test | 28 of 28          |
  | Formatting                            | Passed            |

## Rating

**Ease of use 10/10 · against the leaders 10/10.**

## Sprint 38 wrap-up

- **Done when** ("a month's payroll runs from timesheets and leave, approved, with submission files ready"): met in tests.
  - Hours and leave come from approved timesheets and leave (38C).
  - The run is approved under the group's rules (38C).
  - The EMP201 figures, bank file, EMP501 file and IRP5s are ready (38A, 38B).
- **Deliverables:**
  - Monthly and annual SARS files (38A, 38B).
  - Leave and timesheets feeding payroll (38C).
  - Approvals (38C).
  - SimplePay sync and Sage Payroll by file (38D).
- **Open, for Sprint 39:**
  - **With the specialist:**
    - the first test import into e@syFile;
    - bank-specific file layouts;
    - the BRS items in ADR-0106.
  - **With keys provided as secrets:** a first live SimplePay run.

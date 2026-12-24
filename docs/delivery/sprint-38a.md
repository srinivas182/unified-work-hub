# Sprint 38A: EMP201 each month and bank payment files

- **Goal:** After finalising, pay staff and SARS quickly and correctly.
- **Status:** Done. Decision: [ADR-0105](../adr/0105-emp201-and-bank-payments.md). Previews: [previews/sprint-38a](previews/sprint-38a/).

## Leader review

| Leader       | What they do                                                 | Their gap                         | What we built                                                                               |
| ------------ | ------------------------------------------------------------ | --------------------------------- | ------------------------------------------------------------------------------------------- |
| SimplePay    | One EFT file for the bank and EMP201 figures.                | A separate system from the books. | A bank file and the EMP201 straight from final runs, with the payment matched in our books. |
| SARS eFiling | Where the EMP201 is declared, with SARS's payment reference. | Figures are typed in by hand.     | Copy buttons, the due date, the payment reference kept, and later changes flagged.          |
| Spreadsheets | Totals by hand.                                              | Easy to miss a run.               | Every final run paid in the month added up.                                                 |

Details in the [competitor review](competitor-reviews/sprint-38a-sars-and-bank.md).

## Built

- **SARS tab** (Payroll):
  - Each month has its EMP201: PAYE, SDL, UIF, ETI (nil) and the total, each with a copy button. It also shows the references, the due date (or "Late") and an "Open SARS eFiling" link.
  - "Submitted? Add SARS's payment reference" checks the reference and marks the month as submitted.
  - "Changed since submitting" shows the difference after a later run.
- **Pay the bank and SARS,** on each final run:
  - **The bank payments file:** shows how many people it covers and the total, and the reference staff will see. People with no bank account are named.
  - **The SARS amount:** shown with its due date.

## Verified

- **The EMP201:** two people on R25 000 in January give PAYE R6 762.00, UIF R708.48, SDL R500.00 and a total of R7 970.48, due 5 February 2027 (the 7th is a Sunday).
- **Payment reference:**
  - A reference that doesn't start with the company's PAYE number is refused. Lower case is accepted and saved in capitals.
  - A month with no runs can't be marked.
  - A weekly run finalised later shows a difference.
- **Bank file:**
  - Refused for a draft run.
  - Lists 2 people (R42 883.76) and leaves out the person with no bank account.
  - Has full account numbers and the reference "Ekasi iT Sol Jan 27".
  - A name starting with `=` gets an apostrophe.
  - Sent `no-store`, and recorded in the audit log.
- **Access:** staff can't see the EMP201 or download the file. Another group gets "not found" and can't see the records.
- **Web:**
  - the EMP201 figures and the reference sent cleaned up;
  - the "changed" warning;
  - the bank-file summary with who's left out and the SARS due date.
- **Checks:**

  | Check                                 | Result            |
  | ------------------------------------- | ----------------- |
  | API tests                             | 881 of 881 passed |
  | PHPStan level 8                       | 0 errors          |
  | Turbo build, typecheck, lint and test | 28 of 28          |
  | Formatting                            | Passed            |

## Rating

**Ease of use 10/10 · against the leaders 9.5/10.** SimplePay's bank-specific EFT layouts are still ahead of our single CSV.

## Still to come

- The EMP501 reconciliation and IRP5 tax certificates (38B).
- Bank-specific layouts, with the specialist (Sprint 39).

# ADR-0105: EMP201 and bank payments

- **Status:** Accepted
- **Date:** 2026-12-25
- **Sprint:** 38A

## Context

After a pay run is final, two payments are still to make: the net pay into staff's bank accounts, and PAYE, UIF and SDL to SARS.

SARS's monthly declaration, the EMP201, is made on eFiling or e@syFile. SARS then gives a 19-character payment reference (PRN), and the payment must use it. SARS has no public interface to submit an EMP201 from other software. The amount is due by the 7th of the next month, or the last working day before it.

Online banking takes bulk payment files. Each bank has its own layouts, and most also accept a CSV import.

## Decision

1. **The EMP201 for a month** adds up every final pay run whose pay date falls in that month:
   - PAYE;
   - SDL;
   - UIF (both halves);
   - ETI, which is always nil until we support the incentive.

   The SARS tab shows each figure with a copy button, the PAYE, SDL and UIF references, the due date, and a link to eFiling.

2. **Recording the submission:**
   - **The PRN:** we check that it's 19 characters and starts with the company's PAYE number. We keep it with the amounts as declared (`pay_submissions`) and write the audit log.
   - **Changes afterwards:** a run finalised later that changes the month shows "Changed since submitting" and the difference, so a corrected EMP201 can go in.
   - **Paying SARS:** we don't make the payment. It is matched by the Sprint 33 bank matching against "PAYE, UIF and SDL owed".
3. **Bank payments file:**
   - **What it is:** a CSV for each final run, one row per person: name, bank, branch code, full account number, account type, amount, their reference and our reference.
   - **Who's left out:** people without a bank account, or with no take-home. The run lists them so they can be paid another way.
   - **References:** "their reference" is the company name and the month, at most 20 characters.
   - **Spreadsheet safety:** cells starting with `= + - @` get a leading apostrophe.
   - **Protection:** it is the one place full account numbers leave the platform. Only people who manage payroll can download it; each download is in the audit log; it is sent `no-store`; draft runs can't be downloaded.
4. **Nothing is sent to SARS or a bank by itself.** A person submits and pays, as the leaders do.

## Consequences

- Paying people and SARS takes minutes after finalising, with the right figures and references.
- **Still to come:**
  - bank-specific file layouts, in Sprint 39 with the specialist;
  - the EMP501 and IRP5 tax certificates (38B);
  - ETI.

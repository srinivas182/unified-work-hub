# Sprint 34B: The VAT201 from the books

- **Goal:** The VAT return worked out for you, checked, and posted the way an accountant would.
- **Status:** Done. Decision: [ADR-0094](../adr/0094-vat201-from-the-books.md). Previews: [previews/sprint-34b](previews/sprint-34b/).

## Leader review

| Leader               | What they do                                                         | Their gap                                                     | What we built                                                                     |
| -------------------- | -------------------------------------------------------------------- | ------------------------------------------------------------- | --------------------------------------------------------------------------------- |
| Sage Accounting (SA) | VAT201 report in SARS's layout from transaction tax codes.           | The report alone; checking it against the books is up to you. | Two checks next to the return, and the invoices and entries behind each field.    |
| Xero (SA)            | VAT return report from tax rates.                                    | Capital goods depend on picking a special tax rate.           | Field 14 split out by where the cost went (fixed assets), automatically.          |
| Odoo (SA add-on)     | VAT201 fields and an eFiling-ready export (paid third-party module). | Not built in.                                                 | Built in, and marking it submitted moves the VAT to VAT control with one journal. |

Sources: SARS VAT201 form and guide; Odoo app store listing; NetSuite's South Africa VAT box mapping. Details in the [competitor review](competitor-reviews/sprint-34b-vat201.md).

## Built

- **VAT tab** in Accounting:
  - first, "How often do you submit VAT to SARS?" with categories A, B and C explained;
  - the periods: "Due 30 November 2026", "Still running", or "Submitted";
  - the return in SARS's sections, with field numbers: A. Output tax (1, 1A, 2, 2A, 3, 4, 4A, 13) and B. Input tax (14, 14A, 15, 15A, 19), then **20: Pay SARS** or **SARS owes you**;
  - checks in plain words, and what's in each field (invoices with links; entries with capital goods marked);
  - **Download for Excel**;
  - "I've submitted it on eFiling" with the eFiling reference; owners can take it back with a reason.
- **Journals** can carry a VAT code, so VAT adjustments show on the return.
- Shorter tab names so all Accounting tabs fit on one line.

## Verified

- **Periods:** A, B and C periods are right across year ends.
- **A full return:** R 1 000 standard, R 500 zero-rated and R 200 exempt on one invoice, R 2 000 on another, a R 100 credit note; a laptop to a fixed asset and stationery from suppliers:
  - field 1 R 3 335.00, 2 R 500.00, 3 R 200.00, 4 R 435.00, 14 R 1 500.00, 15 R 60.00, 19 R 1 560.00, 20 −R 1 125.00 (SARS owes you);
  - both checks pass; the CSV has the field names and amounts;
  - it can't be marked submitted before the period ends, or twice;
  - the journal is Dr VAT output R 435, Cr VAT input R 1 560, Dr VAT control R 1 125; the category can't then change;
  - only an owner takes it back, and the journal is reversed.
- **VAT not from invoices:** a cash sale put to Sales with VAT at the bank, and a VAT correction journal, both count, and the checks still agree.
- **Access:** staff and other groups can't see VAT.
- **Web:** choosing the category, the return with field numbers, "SARS owes you", marking it submitted with the reference.

## Rating

**Ease of use 10/10 · against the leaders 10/10.**

## Still to come

- Statements and reminders (34C). The accountant's sign-off on a real return is part of Sprint 39.

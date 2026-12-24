# Sprint 32D: E-invoices and the group view

- **Goal:** Invoices ready for SARS's planned e-invoicing, and the books ready for the group.
- **Status:** Done. Decision: [ADR-0089](../adr/0089-e-invoices-and-group-books.md). Previews: [previews/sprint-32d](previews/sprint-32d/).

## Leader review

| Leader                | What they do                                                                                               | Their gap                                                       | What we built                                                                                                 |
| --------------------- | ---------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------- |
| SARS (the rule maker) | August 2026 consultation on a digital VAT model: e-invoicing, interoperability, e-reporting; Peppol-based. | Not mandatory yet; businesses don't know what to prepare.       | Every invoice downloads now as an EN 16931 / Peppol BIS Billing 3.0 UBL e-invoice.                            |
| Sage Accounting (SA)  | PDF tax invoices and VAT returns.                                                                          | No structured e-invoice yet.                                    | A plain checklist ("Add the client's order number or reference, or their email") instead of validator errors. |
| Multi-company tools   | One file per company; group figures added up in spreadsheets.                                              | Loans between companies that don't agree are found at year end. | The group's companies side by side, with "Loans between companies don't agree: R 50 000 apart".               |

Sources: SARS (VAT Modernisation Consultation Paper, August 2026); KPMG, Sovos and Fiscal Requirements on the SARS consultation and the Peppol-based five-corner model.

## Built

- **E-invoice on every invoice:** shows "Ready as an e-invoice (EN 16931 · Peppol BIS Billing 3.0)" with _Download e-invoice (XML)_, or a short list of what's missing. It appears on drafts too, so gaps are fixed before issuing. Credit notes become UBL CreditNotes pointing at the invoice they credit.
- **Bill-to "Their order number or reference":** e-invoices route on it.
- **Group tab in Accounting:**
  - each company's assets, liabilities, income, costs, profit and closed-up-to month, with group companies' loans noted under each name;
  - totals for all companies;
  - companies without books, with _Set them up_;
  - a check that loans between companies agree.

## Verified

- **The checklist** names what's missing, and downloading is refused until the list is empty.
- **The XML** is well-formed even with `&` and `<` in names. It carries:
  - the Peppol customisation and profile ids;
  - the invoice number and type code;
  - ZAR, the buyer reference, the seller VAT id `ZA4123456789`, the registration number and email endpoint;
  - the buyer name and country;
  - VAT category S at 15%;
  - HUR and C62 unit codes.
- **The standard's sums hold:** the lines add up to the total before VAT, and the total before VAT plus VAT equals the payable total (R 16 531.25).
- **Credit notes** are UBL CreditNotes (381) with the billing reference and reason.
- **Isolation:** another workspace can't see or download e-invoices.
- **Group view:**
  - each company's assets, profit and loans to and from group companies;
  - the R 10 000 gap between the two sides of the loans;
  - a company without books;
  - a finance person sees only their company, and staff see none.
- **Web:** the checklist and download; the group mismatch warning and _Set them up_.

## Rating

**Ease of use 10/10 · against the leaders 10/10.**

## Still to come

- Run the XML through the official Peppol validator (needs network access) before offering e-invoices to clients.
- Sending through a Peppol access point once SARS sets the rules.
- Consolidated statements (Sprint 35).

## Sprint 32 wrap-up

All four deliverables are done: chart of accounts per industry; journals, ledger and periods; books per company, ready for the group; Peppol / EN 16931 invoice data. "Done when" is met: invoices and purchases post to the ledger automatically (32C).

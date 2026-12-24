# ADR-0089: EN 16931 / Peppol e-invoices, and the group's books side by side

- **Status:** Accepted
- **Date:** 2026-12-24
- **Sprint:** 32D

## Context

South Africa has no e-invoicing mandate yet, but it is coming:

- SARS and National Treasury confirmed plans for mandatory e-invoicing and near-real-time VAT reporting in February 2026, through a Peppol-based five-corner model.
- SARS's VAT Modernisation Consultation Paper (August 2026) proposes a digital VAT model built on e-invoicing, an interoperability framework and e-reporting.
- Comments closed in October 2026. Market trackers report mandatory phases from 2030 to 2033.

Our invoices should already be producible in the structure that model builds on: EN 16931, the European semantic standard, as carried by Peppol BIS Billing 3.0 in UBL 2.1.

Sprint 32 also promised "books per company, ready for the group".

## Decision

1. **E-invoices are generated from issued invoices and credit notes in Billing** (`EInvoices`). The output is UBL 2.1 Invoice or CreditNote, with:
   - the Peppol BIS Billing 3.0 customisation and profile ids;
   - type codes 380 and 381;
   - seller and buyer parties (name, address with country ZA, VAT id as `ZA` + number, registration number, email endpoint);
   - a buyer reference;
   - for credit notes, a billing reference to the credited invoice;
   - a VAT breakdown per category (S, Z, E, O) and rate;
   - totals;
   - lines with UN/ECE unit codes.

   XML is written with `XMLWriter`, so all text is escaped.

2. **A plain checklist instead of validation errors.** Before an invoice is a valid e-invoice the page lists what's missing, in words: issue it; your VAT number; your address; the client's name; their order number or reference, or their email (Peppol needs a buyer reference). Bill-to gains "Their order number or reference". Downloading is refused (422) until the list is empty.
3. **The group's books side by side** (`GroupBooks`, `GET accounting/group`). For each company the person may see:
   - what it owns, what it owes, income and costs this year, profit, and the month it's closed up to, all from its own trial balance;
   - companies without books, with _Set them up_.

   It also checks the loans between companies: intercompany receivables against payables across the group. "Loans between companies don't agree: … R 50 000 apart" tells the owner to fix it before consolidation (Sprint 35).

## Consequences

- The tests check the XML structure and the standard's sums (BR-CO-10, BR-CO-15). It has not yet been run through the official Peppol validator, which needs a network connection this environment doesn't have; that check is on the plan before e-invoices are offered to clients.
- Sending through a Peppol access point (an integration) waits until SARS names the framework and access-point rules.

# ADR-0046: Quotes, South African VAT and the Billing module

- **Status:** Accepted
- **Date:** 2026-12-23
- **Sprint:** 22A

## Context

Sprint 22 takes a deal from quote to payment. Quotes come first. They must carry South African VAT correctly, belong to the right company in a group, and be quick to write. Accounting proper (ledgers, VAT returns) comes in Sprint 32, so quotes and invoices here are sales documents that the ledger will later post from.

## Decision

1. **New `Billing` module** ("Quotes and invoices"). Sprint 22 adds approval and sending (22B), invoices and credit notes (22C), and payments (22D) to it.
2. **Each company has its own details** (`billing_settings`, company-scoped row-level security):
   - legal name, registration number, address, email and phone;
   - whether it is registered for VAT, and its VAT number (10 digits starting with 4);
   - the quote number prefix, how many days a quote stays valid, default terms, and whether new quotes start with prices that include VAT.
   - Until someone answers, VAT is off (`vat_registered` is null), and the first quote asks the question once.
3. **Numbers per company and kind** (`billing_sequences`): the counter row is locked while a number is taken, inside the transaction that saves the document. Quotes take a number when they start; invoices (22C) will take theirs only when issued, so their numbers have no gaps.
4. **VAT is worked out per line on the server** (`Vat`):
   - quantity × unit price, less the line's discount, rounded half up to the cent;
   - prices excluding VAT: VAT = net × rate; prices including VAT: VAT = total × rate ÷ (100% + rate);
   - each line is standard (15%), zero-rated or exempt; a company not registered for VAT charges none;
   - the totals are the sum of the lines, so a quote always adds up;
   - the rate is configuration (`uwh.billing.vat_rate_bp`, 1500), and each line stores the rate it used.
   - Money is in minor units, quantities in thousandths, rates in basis points.
   - The web editor runs the same sums so totals move as you type; the server's figures are the ones kept.
5. **Quotes keep their own copy of "Bill to"** (name, email, phone, address, VAT number), so a document never changes when a client record does. Each company remembers what it last used for a client to fill the next quote.
6. **The editor saves the whole draft** (details and all lines) as the person types. A `lock_version` stops two people overwriting each other: an older copy is refused with 409. Changes by the same person within 10 minutes make one audit entry, not one per keystroke.
7. **Saved items** (`billing_items`) hold a name, unit, price and VAT kind per company, most used first. Lines link to an item only if it belongs to the quote's company.
8. **"Write the lines for me"** (AI drafts, people approve, ADR-0011): the AI suggests lines from a description, using the company's saved items. Prices come only from a saved item or an amount written in the description; anything else is left at zero and marked "needs a price". Nothing is saved until the person adds the lines. Without AI, a simple reader splits the description into lines and reads leading quantities.
9. **Quotes start from a deal or a client.** Sales publishes `DealDirectory` (only deals the person may see). A quote from a deal takes its client, title and value. Quotes show on the client's page through `ClientTimelineSource`.
10. **Printing** is the page itself: "Print or save as PDF" prints only the quote. A PDF made on the server comes with sending in 22B.

## Consequences

- One group runs several VAT entities with separate numbers and details, under one login.
- Rounding per line matches what the client sees on each line; the total can differ by a cent from rounding the sum once, which is the accepted way to show line VAT.
- 22B adds statuses after draft; sent quotes can't be changed, only duplicated.
- Sprint 32's ledger will post from invoices (22C) through events, not by reading Billing's tables.

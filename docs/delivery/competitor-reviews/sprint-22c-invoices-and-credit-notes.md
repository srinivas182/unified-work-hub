# Competitor review: Sprint 22C, quote to invoice, credit notes, numbering and VAT summary

## What the leaders do

- **Xero:** find the quote, "Create Invoice", then add, edit or remove items. VAT calculated on transactions and VAT201 returns prepared and filed through SARS eFiling.
- **Quotient + Xero:** accepted quotes go to Xero as invoices without retyping. A reviewer notes the quote's date gets carried into the invoice, so the due date has to be fixed by hand.
- **Sage Business Cloud Accounting (SA):** quotes and estimates to invoices; VAT submission on the Standard plan.
- **Zoho Books:** estimates to invoices, credit notes, VAT reports.

## SARS rules we build in

- A full tax invoice above R5 000 (VAT included); an abridged one is allowed at R5 000 or less.
- "Tax invoice", the seller's name, address and VAT number, a unique number, the date, a description, and the VAT charged.
- A full tax invoice also needs the buyer's name, address and (if registered) VAT number.
- Issue within 21 days of the supply.
- Credit notes say "Credit note", refer to the invoice and give the reason.

## Gaps

- Invoicing is a separate app or plan from quoting; the quote's dates and choices don't carry over cleanly.
- Groups need a separate subscription (and numbering) per company.
- Nothing stops you issuing a tax invoice over R5 000 without the buyer's address.
- Fixing a mistake means hunting for "credit note" in another menu.

## What we build (22C)

- **"Make the invoice" on an accepted quote:** the lines the client chose, the client and the deal carry over; today's date and the company's due days are set for you.
- **Numbers with no gaps:** a draft has no number; the number is given when you issue it, per company (INV-0001, CN-0001).
- **"Tax invoice" or "Invoice"** chosen from the company's VAT registration; issuing a tax invoice over R5 000 asks for the client's address first.
- **Issued invoices are locked;** "Credit note" fills in the invoice's lines to reduce, with the reason; credits can't exceed what's left on the invoice.
- **VAT summary** for any months: output VAT by standard, zero-rated and exempt, credit notes taken off, every document listed, and a CSV for your accountant or eFiling.

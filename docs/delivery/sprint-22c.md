# Sprint 22C: Quote to invoice, credit notes, numbering and the VAT summary

- **Goal:** One click from an accepted quote to a SARS-ready tax invoice, numbered per company with no gaps, and the VAT for any period.
- **Status:** Done.
- **Done when:** An accepted quote becomes an invoice with the chosen lines; issuing gives the next number; a credit note corrects it; the VAT summary adds it all up and downloads.

Competitor review: [sprint-22c](competitor-reviews/sprint-22c-invoices-and-credit-notes.md). Previews: [previews/sprint-22c](previews/sprint-22c/). Decision: [ADR-0048](../adr/0048-invoices-credit-notes-and-vat-summary.md).

## Leader review (summary)

| Leaders do                                                                                                                                                                                    | Their gap                                                                                                                                                                                                           | We built                                                                                                                                                                                                                                         |
| --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Xero: "Create Invoice" from a quote, VAT201 prepared and filed. Quotient + Xero: accepted quotes go across without retyping. Sage and Zoho: estimates to invoices, credit notes, VAT reports. | Quoting and invoicing in separate apps; the quote's date carried into the invoice so the due date has to be fixed; a subscription per company; nothing stops a tax invoice over R5 000 without the buyer's address. | "Make the invoice" with today's date and the company's due days; numbers given only on issue, per company; "Tax invoice" and the R5 000 address check built in; credit notes from the invoice with a reason and a limit; a VAT summary with CSV. |

## Delivered

- **API:**
  - invoices and credit notes: drafts that save as you type, issue (number, lock, `InvoiceIssued`), credit notes (reason, limit), remove drafts, PDF;
  - "Make the invoice" from an accepted quote, once;
  - company details: invoice and credit prefixes, days to pay, invoice terms, bank details;
  - VAT summary by period and VAT kind, with documents and a safe CSV;
  - invoices on the client's page; shared PDF renderer.
- **Web:**
  - Invoices in the menu: list with Draft, Issued, Overdue, Partly credited and Credited; VAT summary tab;
  - the invoice page on the same paper as quotes: "Tax invoice", due date, "How to pay", "Issue invoice" with a plain confirmation (and the address check), "Credit note";
  - credit notes with their reason and "For invoice …";
  - "Make the invoice" and "Open the invoice" on accepted quotes;
  - invoice settings in Quote and invoice details.

## Verified

- **API:** 6 feature tests:
  - an accepted quote invoiced once with only the chosen lines and the right dates;
  - numbers only on issue with no gaps after a removed draft, locks, the event and the PDF, and Julocode's own numbers;
  - the R5 000 address rule;
  - credit notes needing a reason and never exceeding what's left;
  - the VAT summary taking credit notes off, ignoring drafts, and a CSV that can't run formulas;
  - other companies and groups get "not found" or "not allowed".
- **Web:** SARS titles and statuses; the address check before issuing, then issuing; starting a credit note; overdue in the list and the VAT summary.

## Rating (ease of use / against the leaders)

**9 / 9.**

- **Why:** an accepted quote is one click from a correct tax invoice, numbering and SARS rules are taken care of, and corrections are guided rather than hunted for.
- **Not 10:** input VAT from supplier invoices joins the summary in 23C, and payments and reminders come in 22D.

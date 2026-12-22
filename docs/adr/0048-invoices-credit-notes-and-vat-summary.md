# ADR-0048: Invoices, credit notes and the VAT summary

- **Status:** Accepted
- **Date:** 2026-12-23
- **Sprint:** 22C

## Context

Accepted quotes need to become tax invoices that satisfy SARS (VAT Act s20 and s21), numbered per company in a group, and corrected only by credit notes. The ledger arrives in Sprint 32; until then, VAT vendors need their output VAT for each period.

## Decision

1. **One table for invoices and credit notes** (`billing_invoices`, `kind` invoice or credit_note, company-scoped RLS) with their own lines (`billing_invoice_lines`), same line maths as quotes (`Vat`, ADR-0046).
2. **Numbers only when issued:** a draft has no number. "Issue" takes the next number for the company and kind (`INV-`, `CN-`, each company's own prefix) inside the transaction, from the locked counter (`Numbering`). Removed drafts leave no gaps.
3. **Issued documents are locked.** Corrections are credit notes: "Credit note" starts a draft with the invoice's lines, a reason is required, and its total can't exceed what is left on the invoice (total less issued credit notes).
4. **SARS checks at issue:** "Tax invoice" for VAT vendors, "Invoice" otherwise; a tax invoice over R5 000 (VAT included) can't be issued without the client's name and address. The seller's legal name, address and VAT number come from the company's details.
5. **From an accepted quote:** "Make the invoice" copies the lines the client chose (optional lines only if chosen), the client, deal and notes; dates are today and today plus the company's due days. A quote is invoiced once (`billing_quotes.invoice_id`).
6. **Company details** gain invoice and credit note prefixes, days to pay, default invoice terms and bank details (printed under "How to pay" with the invoice number as reference).
7. **VAT summary:** issued invoices less issued credit notes, by issue date, grouped by VAT kind, with every document listed and a CSV download. CSV cells that could run as spreadsheet formulas are prefixed with an apostrophe. Input VAT joins with supplier invoices in Sprint 23C.
8. **`InvoiceIssued` is published** (credit notes with negative amounts) for the ledger in Sprint 32.
9. **The PDF renderer is shared** (`DocumentPdf`) by quotes, invoices and credit notes; the web "paper" components are shared the same way.

## Consequences

- Invoice numbers per company have no gaps, which auditors and SARS expect.
- Nothing posts to a ledger yet; Sprint 32 subscribes to `InvoiceIssued`.
- Payment status ("paid", "who owes us") arrives with 22D.

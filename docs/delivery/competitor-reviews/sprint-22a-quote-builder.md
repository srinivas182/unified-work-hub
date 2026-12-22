# Competitor review: Sprint 22A, quote builder

## What the leaders do

- **Xero:**
  - Quotes start from a template or a copy of an earlier quote.
  - Contact details, items and prices fill in from records.
  - Sent as a PDF or an online link the customer accepts with a click; an accepted quote turns into an invoice.
  - Many SA businesses add apps such as Quotient for better-looking quotes.
- **Zoho Books / Zoho Invoice:**
  - Item lines with taxes, discounts, terms and notes, in a branded layout from a template gallery.
  - Customers approve in a portal, and quotes can be signed with Zoho Sign.
  - Internal approval workflows by role (Zoho Billing).
- **Sage Business Cloud Accounting (SA):** quotes and estimates that turn into invoices; quotes and invoices are on the Start and Standard plans, VAT submission on Standard.

## Gaps

- You edit a form and look at the quote in a separate preview, so you can't see what the client will get while you type.
- Writing lines is still typing: nothing turns "24 access points installed at the school" into priced lines from your price list.
- Groups of companies need one subscription (and one template set) per company.
- Quotes don't sit with the deal, the client's page and the job.
- VAT-inclusive pricing, which SA small businesses think in, is a setting buried in the form.

## What we build (22A)

- **The quote is the page you edit:** company logo, details and VAT number at the top, the client below, lines you type straight onto the page, totals that update as you go, and "Prices include VAT" as a switch on the page. It prints cleanly to PDF.
- **SA VAT built in:** 15% standard, zero-rated and exempt per line, VAT worked out per line and shown by rate; a company not registered for VAT gets no VAT.
- **Saved items** with prices: pick them as you type, or save a line as an item.
- **"Write the lines for me":** describe the work, the AI suggests lines from your saved items and prices, and you check them before they go on the quote (ADR-0011). Nothing is saved until you add them.
- **Each company its own numbers, details and terms,** all in one group.
- **Quotes start from a deal or a client's page,** with the client filled in, and show on the client's timeline.
- Duplicate a quote; drafts save as you type.

## Later in Sprint 22

- 22B: approval before sending, and the client accepts and signs online or on WhatsApp.
- 22C: quote to invoice, credit notes, VAT summary.
- 22D: payment links and reminders.

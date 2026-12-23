# Competitor review: Sprint 23C, the supplier invoice inbox

## What the leaders do

- **Xero with Hubdoc, Dext or add-ons (Gennai, dexIQ):** watch an inbox or give a forwarding address, read the invoice with AI (supplier, tax number, number, dates, totals, lines), and push a draft bill with the PDF attached for a person to approve. Some route to the right Xero organisation and block duplicates.
- **Zoho vendor portal:** suppliers upload an invoice against a PO.
- **dexIQ:** checks Australian tax rules and drafts a summary before anyone opens the email.

## Gaps

- It's a separate paid app per inbox and organisation, and groups set it up once per company.
- Questions to the supplier happen in someone's personal mailbox, away from the invoice.
- Input VAT is only seen after the books sync; there's no "what do we owe SARS" next to sales.

## What we build (23C)

- **Addresses for each company and the group, built in.** Forward or give them to suppliers; the portal takes invoices too.
- **The AI reads every invoice and finds the company** (from the order number, the billed-to VAT number, the address, or the supplier) and says how. A person checks it beside the invoice, with the AI-read fields marked.
- **Questions and replies stay on the invoice,** sent from the company's own email.
- **The VAT summary shows output VAT, input VAT and what's due to SARS.**
- **Clients can ask questions on quotes** and get answers by email.

# ADR-0052: The supplier invoice inbox

- **Status:** Accepted
- **Date:** 2026-12-23
- **Sprint:** 23C

## Context

Suppliers send invoices by email to whoever they know. Groups don't know which company an invoice is for. Input VAT has to reach the VAT summary. ADR-0019 set out the direction: hosted addresses, AI reading, people confirming.

## Decision

1. **Invoice addresses:** each company, and the group as a whole, gets `{slug}.{token}@in.…` (same format and edge path as forwarding addresses). The Inbox publishes `InboundMailHandler` so another module can own addresses; the Inbox reads the MIME and hands over an `InboundEmail`. The token table is read before the workspace is known, so it sits outside RLS and holds no personal data.
2. **Every PDF or photo attached becomes a supplier invoice** (status `reading`). A background job reads it with `DocumentReader`: supplier, VAT number, number, dates, the buyer's order number, who it's billed to, and amounts. Nothing is guessed. The status then becomes `to_check`. If the AI is unavailable, the invoice still lands with its fields empty.
3. **Routing to a company, in order:**
   - the order number on the invoice (a PO in the group; if two companies have that number, the supplier decides);
   - the VAT number it's billed to (company VAT numbers from Billing's `BusinessDirectory`);
   - the address it was sent to;
   - the only company that buys from that supplier;
   - otherwise it waits for a person to pick.

   The page says how each invoice was routed.

4. **People confirm** (permission `purchasing.invoice.manage`). They correct fields (the ones the AI read are marked), pick the company and order, and confirm. Confirming needs the number, date and a total that adds up. It links or adds the supplier and publishes `SupplierInvoiceConfirmed`. Rejecting emails the supplier the reason.
5. **A thread with the supplier on each invoice:** questions go out from the company's email connection, with reply-to set to the invoice address, our own Message-ID, and `[SI-XXXXXX]` in the subject. Replies are matched by In-Reply-To or References, or by the reference in the subject, and only the new part is kept.
6. **The supplier portal takes invoices against an order** (already routed by the order), and shows their status and any rejection reason.
7. **Input VAT:** Purchasing publishes `InputVat`. Billing's VAT summary shows output VAT, input VAT and what's left to pay SARS (or what SARS owes), with the supplier invoices listed.
8. **Questions on quotes:** the client asks on the quote page; the person who wrote it is told; the answer is saved on the quote and emailed with a fresh link.

## Consequences

- 23D adds duplicate checks, bank-detail change verification and three-way matching on these invoices.
- Watching a connected Microsoft or Google mailbox for invoices can reuse the same `take` path later.

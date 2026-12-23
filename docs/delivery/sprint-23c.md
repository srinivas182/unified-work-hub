# Sprint 23C: The supplier invoice inbox, input VAT, and questions on quotes

- **Goal:** Supplier invoices arrive at one address, are read by the AI and routed to the right company, a person confirms them, and their VAT reaches the VAT summary. Questions go back and forth on the invoice (and on quotes).
- **Status:** Done.
- **Done when:** Rectron emails an invoice to the group; it reaches Julocode from the order number on it; finance asks a question, and the emailed reply lands on the same invoice; once confirmed, its VAT shows in Julocode's VAT summary.

Competitor review: [sprint-23c](competitor-reviews/sprint-23c-supplier-invoices.md). Previews: [previews/sprint-23c](previews/sprint-23c/). Decision: [ADR-0052](../adr/0052-supplier-invoice-inbox.md).

## Leader review (summary)

| Leaders do                                                                                                                                                                                   | Their gap                                                                                                                                     | We built                                                                                                                                                                                                                                                                                     |
| -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Hubdoc, Dext, Gennai and dexIQ with Xero: inbox capture, AI extraction, draft bills, routing to an organisation, duplicate blocking. Zoho: invoice upload against a PO in the vendor portal. | Separate paid app per inbox and organisation; supplier queries live in personal mailboxes; input VAT only visible after syncing to the books. | Built-in addresses per company and for the group, plus the portal; AI reads and routes and says how; check beside the invoice with AI fields marked; questions and replies on the invoice from the company's email; the VAT summary with output, input and due to SARS; questions on quotes. |

## Delivered

- **Inbox:** `InboundMailHandler` and `InboundEmail` contracts so modules can own addresses.
- **Purchasing:**
  - invoice addresses;
  - supplier invoices with AI reading in the background, routing (order, VAT number, address, supplier), checking, confirming, rejecting with an email, and an email thread with reply matching;
  - portal invoice upload;
  - the `InputVat` contract;
  - the `SupplierInvoiceConfirmed` event;
  - a new permission `purchasing.invoice.manage`.
- **Billing:** input VAT and VAT due in the VAT summary; questions on quotes (the client asks, the company answers by email).
- **Shared:** document emails can carry a reply-to and their own Message-ID.
- **Web:** the Supplier invoices tab (to-check count, addresses with copy), the invoice check page, input VAT in the VAT summary, invoice sending in the portal, questions on the quote editor and the client's quote page, and invoice addresses on Purchasing settings.

## Verified

- **API:** 7 feature tests:
  - routed by order number, confirmed, input VAT in the summary;
  - routed by billed-to VAT number, a person picks the company, sums must add up, the same email kept once, a company's own address, unknown addresses bounce;
  - a question emailed and replies matched by Message-ID and by subject reference, quoted text stripped;
  - reject with the reason emailed;
  - portal invoice against an order;
  - permissions, companies and workspaces;
  - quote questions both ways.
- **Web:** the invoice check page (AI marks, adds-up warning, company needed, confirm).

## Rating (ease of use / against the leaders)

**9 / 9.**

- **Why:** one address for the group, routing that says how it decided, checking beside the invoice, and VAT owed at a glance. No extra app.
- **Not 10:** duplicate and bank-change checks and three-way matching come in 23D; Microsoft and Google mailboxes aren't watched for invoices yet.

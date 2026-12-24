# ADR-0100: Sage (South Africa) and QuickBooks on the sync engine

- **Status:** Accepted
- **Date:** 2026-12-25
- **Sprint:** 36B

## Context

The sync engine from ADR-0099 talks to each accounting system through `AccountingProvider`. Two more systems matter in South Africa:

- **Sage Business Cloud Accounting (South Africa)** runs on its own API v2.0.0 at accounting.sageone.co.za. Sage's v3.1 API covers only the UK, Ireland and Canada. The South African API signs in with an API key plus a Sage user's username and password (Basic authentication). It has no idempotency key and no webhooks.
- **QuickBooks Online** is still sold in South Africa. It uses OAuth 2. The company (the "realm") is named on the way back from sign-in. It supports a `requestid` that makes retried creates safe, and a query language for "changed since".

## Decision

1. **Interface additions:**
   - `usesSignInPage()` and `login()`, for systems connected with a username and password;
   - `organisations(SyncSession)`, so QuickBooks can use the company id from the sign-in;
   - `taxCodes()`.

   The session carries the group's keys. Creating documents receives the income account and the tax codes as one setup.

2. **Tax codes found per company.** When the sync is set up to send, the engine asks the other system for its codes for 15%, zero-rated and exempt sales and keeps them on the connection (`tax_codes`):
   - **Sage:** by percentage and name.
   - **QuickBooks:** by name.
   - **Xero:** its fixed South African types.
3. **Sage:**
   - The group adds its API key under Integrations.
   - Each company signs in with a Sage user and chooses the Sage company. The sign-in is kept encrypted. A user just for the sync is recommended.
   - Invoices go across as TaxInvoice and credit notes as CustomerReturn, keeping our number (`useSystemDocumentNumber=false`), with the chosen income account and the tax codes found. Payments go across as CustomerReceipt into the chosen bank account, with the invoice number as the reference.
   - Sage receipts aren't tied to an invoice in the API, so a receipt counts for the invoice whose number is its reference.
   - With no idempotency key, the engine's "same number and total already there" check before each create is what keeps a retry from making a copy.
4. **QuickBooks:**
   - The group adds its Intuit app keys. Each company signs in on Intuit's page, and the return page passes on `realmId`.
   - Invoices and credit memos go across tax-excluded, with the chosen service item and tax codes. Payments are linked to the invoice and deposited to the chosen bank account.
   - Every create carries a `requestid` built from our id.
   - QuickBooks gives VAT for a whole invoice, so the VAT on an invoice brought in is shared over its lines by amount.
   - One payment that settles several invoices becomes one payment per invoice. Its id is `payment:invoice`, which is also what we keep when we send a payment, so a second run never mistakes our own payment for a new one.
5. **Same rules as Xero:** start date, both directions, links both ways, matching what's already in both, "Needs a look", a reconnect prompt, and disconnecting keeps the links.

## Consequences

- One screen and one set of rules for Xero, Sage and QuickBooks.
- These are checked on the first live run with real keys, provided as secrets:
  - how Sage allocates a receipt to an invoice;
  - how Sage marks a cancelled invoice;
  - QuickBooks' South African tax-code names.
- Checking for changes every 30 minutes stays the method for Sage, which has no webhooks.

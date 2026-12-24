# ADR-0099: Two-way sync with other accounting software

- **Status:** Accepted
- **Date:** 2026-12-25
- **Sprint:** 36A

## Context

Some companies want to keep using the accounting software their accountant knows. Field-service tools mostly sync one way:

- **Jobber** sends to Xero only, and its forum asks for payments made in Xero to come back.
- **ServiceM8** sends invoices to Xero and brings payments back, but invoices made in Xero don't come to ServiceM8.

Xero's API now has these rules and features:

- **Scopes:** apps made from 2 March 2026 must use granular scopes (`accounting.invoices`, `accounting.payments`, and so on).
- **Retries:** creates accept an `Idempotency-Key` header, so a retried request doesn't make a second record.
- **Changes:** `If-Modified-Since` returns only records changed since a given time.

## Decision

1. **Keys and connections.**
   - The group connects its Xero app keys once under Integrations → Accounting software.
   - Each company then signs in to its own Xero organisation, using OAuth with PKCE. We keep only the refresh token, encrypted, and refresh it on each run.
2. **A provider interface.** The sync engine talks to each system only through plain shapes (`AccountingProvider`). Xero comes first; Sage and QuickBooks plug in next (36B).
3. **What syncs, from a start date the person chooses.**
   - **Sent there:** invoices, credit notes and payments made here, with our number, a contact found by name or created, the chosen income account, and the chosen bank account for payments.
   - **Brought here:** issued invoices and their payments. They keep the other system's number, with the system's name added if the number is already used here. They post to these books like any invoice.
4. **No double capturing.**
   - Every record on both sides has a link (`acc_sync_links`), unique both ways.
   - Before sending, the engine checks for an invoice with the same number and total already there. Before bringing, it checks the same here. Either way it links the two instead of copying.
   - A payment brought from there is matched to an unlinked payment of the same amount on the same invoice.
   - Each create carries an idempotency key built from our id.
   - Each run brings first and sends second, so a record that has just come in is never sent back.
5. **Needs a look.** These go on a list the person can dismiss, and a dismissed item isn't raised again:
   - something the other system refused, with its reason;
   - an invoice voided there after it synced;
   - a payment deleted there;
   - a payment larger than what's owed here.

   Nothing is changed or deleted by itself.

6. **When it runs.**
   - Every 30 minutes per company (the scheduler checks every 5 minutes), plus Sync now.
   - At most 40 documents are sent per run. Xero's per-minute limit is respected, and a 429 waits 5 minutes.
   - A sign-out marks the connection "reconnect".
7. **Disconnecting** stops syncing but keeps the links, so connecting again never copies anything twice.
8. **Permissions and tenancy.**
   - Seeing the sync needs `accounting.books.view`. Changing it needs `accounting.books.manage`.
   - Connections, links and issues are company-scoped with RLS. The scheduler's run list holds ids and times only.

## Consequences

- A company on Xero keeps working there without typing anything twice, and the platform stays the place where jobs become invoices.
- Changes to an invoice that has already synced (other than voiding) aren't carried across. In both systems, corrections are credit notes.
- These are checked against Xero only on the first live run, once the keys are provided as secrets:
  - our South African tax type mapping (OUTPUT, ZERORATEDOUTPUT, EXEMPTOUTPUT);
  - credit-note allocation;
  - the webhooks that could replace polling.

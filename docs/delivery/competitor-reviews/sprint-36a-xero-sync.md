# Competitor review: sync with Xero (Sprint 36A)

Checked 25 December 2026.

| Leader    | What they do                                                                                | Their gap                                                                                                                                                    | What we do                                                                                                                                            |
| --------- | ------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------ | ----------------------------------------------------------------------------------------------------------------------------------------------------- |
| Jobber    | Sends clients, items, invoices and payments to Xero automatically.                          | One way only. Payments made in Xero never come back, according to Jobber's own help and community forum. Two clients with the same name become "John Doe 2". | Both ways. Payments made in Xero mark the invoice paid here. Contacts are found by name before a new one is made.                                     |
| ServiceM8 | Sends approved invoices to Xero. Payments sync both ways. Clients and items sync both ways. | Invoices made in Xero don't come to ServiceM8. Changes stop once a payment is allocated in Xero.                                                             | Invoices made in Xero come here and post to these books. Records already in both are matched.                                                         |
| HubSpot   | Invoices one way or both ways, and payments.                                                | Invoices made in HubSpot must be edited in HubSpot, or the sync fails. Needs a paid tier for custom mappings.                                                | Issued invoices are locked on both sides, and corrections are credit notes, so nothing fails silently. Anything refused is listed with Xero's reason. |

## Gaps we closed

- Both directions for invoices and payments, with a start date.
- Matching records captured in both before syncing, instead of copying them.
- Retries can't create duplicates (Idempotency-Key) or loop back (links checked both ways).
- A "Needs a look" list in plain words, and a reconnect prompt when Xero signs out.

## Not yet

- Sage Business Cloud and QuickBooks (36B), import tools and a side-by-side mode (36C).
- Webhooks instead of polling, and carrying edits to synced invoices across.

## Sources

- Jobber Help Center: "Jobber and Xero Integration"; Jobber Community: "Xero/Jobber integration issues".
- ServiceM8 Help Center: "How the sync with Xero works"; Xero App Store: ServiceM8.
- HubSpot Knowledge Base: "Connect HubSpot and Xero data sync".
- Xero Developer: Granular Scopes FAQ; API changelog; Idempotent requests guide.

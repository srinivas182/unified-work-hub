# Competitor review: Sage and QuickBooks sync (Sprint 36B)

Checked 25 December 2026.

| Leader                 | What they do                                                                                                                            | Their gap                                                                                                                                 | What we do                                                                                                                     |
| ---------------------- | --------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------ |
| Tradify                | Pushes invoices and bills to QuickBooks Online in a click. Payments are recorded back in Tradify. It also links to Xero, Sage and MYOB. | Tradify's own help recommends choosing one numbering sequence if invoices are made in both systems.                                       | Each document keeps its own number, and anything made in both is matched by number and total, so mixed use is safe.            |
| HubSpot                | QuickBooks invoice sync, one way or both ways, plus payments.                                                                           | Non-US QuickBooks needs tax on synced invoices, which HubSpot invoices can't carry. A payment split across several invoices doesn't sync. | South African VAT codes are found from the company's own QuickBooks. A payment settling several invoices is split per invoice. |
| Unified APIs (Apideck) | One API for Sage Business Cloud Accounting, Xero and QuickBooks.                                                                        | Sage's South African edition is "on our radar", not supported.                                                                            | Sage South Africa connects through its own API v2.0.0.                                                                         |

## Gaps we closed

- Sage South Africa and QuickBooks on the same screen and rules as Xero.
- VAT codes found per company instead of typed in.
- Retries are safe with QuickBooks' requestid. For Sage, which has no idempotency key, the engine checks for an invoice with the same number first.

## Not yet

- Allocation of Sage receipts to invoices and Sage's cancelled flag, confirmed on the first live run.
- Webhooks (QuickBooks has them; Sage South Africa doesn't).

## Sources

- Sage Developer: "Regional API to GAC API Guide"; Sage South Africa: "Become a Sage Business Cloud Accounting Developer"; Sage API v2.0.0 reference.
- Apideck: "Sage Accounting (South Africa)".
- Tradify: QuickBooks add-on pages and help centre.
- HubSpot Knowledge Base: "Connect HubSpot and QuickBooks Online".

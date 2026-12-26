# Record of processing

> Status: **Draft** (Sprint 31D). Engineering record for the Information Officer and the external POPIA review before launch. Not legal advice.

What personal information Unified Work Hub processes, why, where, and for how long. The field-by-field list of data stores is in [POPIA requirements → where personal data lives](popia.md); this page is the summary a reviewer or the Regulator would ask for.

## As operator (our customers' data)

| Category                               | People                    | Purpose (set by the customer)     | Where                           | Kept                                         |
| -------------------------------------- | ------------------------- | --------------------------------- | ------------------------------- | -------------------------------------------- |
| Staff accounts, roles, sign-in details | The customer's staff      | Running the workspace; security   | The group's cell (South Africa) | While a member; blanked on approved deletion |
| Staff records, leave                   | The customer's staff      | Employment administration         | The group's cell                | 3 years after leaving (BCEA s31)             |
| Messages: email, WhatsApp, chat        | Staff, clients, suppliers | Doing the work                    | The group's cell                | "Messages and jobs" retention                |
| Everything in a cancelled workspace    | All of the above          | None after cancelling             | The group's cell                | 90 days after cancelling, then deleted       |
| Clients and contacts                   | Clients' people           | Serving clients                   | The group's cell                | "Messages and jobs" retention                |
| Documents, photos, signatures          | Staff, clients            | Quotes, agreements, proof of work | The group's cell, private disk  | "Messages and jobs" retention                |
| Audit log                              | Staff                     | Accountability, security          | The group's cell                | 90 days to 7 years (default 1 year)          |

## As responsible party (our own customers)

| Category                            | People           | Purpose                    | Where                             | Kept                                        |
| ----------------------------------- | ---------------- | -------------------------- | --------------------------------- | ------------------------------------------- |
| Account owner and billing contact   | Customer owners  | Contract, billing, support | HQ (control plane)                | Life of the account, then tax law (5 years) |
| Invoices and payments               | Customer owners  | Billing, tax               | HQ; card details only at Paystack | 5 years (tax law)                           |
| Website questions and demo requests | Visitors         | Answering, booking demos   | HQ                                | Purged by `hq:purge-website`                |
| Ideas and problems (no names)       | Customers' staff | Improving the product      | HQ                                | Life of the product                         |

## Operators we use (sub-processors)

| Who                         | What they get                                                      | Where                     |
| --------------------------- | ------------------------------------------------------------------ | ------------------------- |
| DigitalOcean                | Hosting, databases, backups (encrypted)                            | South Africa / EU backups |
| Meta (WhatsApp)             | Messages the customer sends and receives                           | Global                    |
| Anthropic (AI)              | Only the text a person asks AI to work on; never used for training | United States             |
| Paystack                    | Card payments                                                      | South Africa / Nigeria    |
| Customers' own mail servers | Their email                                                        | Their choice              |

Cross-border transfers rely on POPIA s72 (contract and adequate protection); the external review will confirm each.

## Security measures (s19)

Tenant isolation by row-level security on every request, signed internal calls, encryption at rest and in transit, encrypted off-region backups, two-person quarantine, audit log, internal penetration test (Sprint 31A), and an independent one before launch.

## People's rights (s23–s25)

- **Copy:** self-service, immediate (Preferences → Your data).
- **Correction:** people edit their own details; owners edit records.
- **Deletion:** asked in the app; owners answer within 30 days; what the law keeps is named.
- **Complaints:** the Information Officer (website `/privacy`), then the Information Regulator.

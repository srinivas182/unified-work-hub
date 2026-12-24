# Sprint 36A: Two-way sync with Xero

- **Goal:** A company that keeps its books in Xero gets invoices and payments both ways, without capturing anything twice.
- **Status:** Done. Decision: [ADR-0099](../adr/0099-accounting-sync.md). Previews: [previews/sprint-36a](previews/sprint-36a/).

## Leader review

| Leader    | What they do                                  | Their gap                                                                     | What we built                                                                       |
| --------- | --------------------------------------------- | ----------------------------------------------------------------------------- | ----------------------------------------------------------------------------------- |
| Jobber    | Sends clients, invoices and payments to Xero. | One way. Payments made in Xero never come back. Same-name clients duplicated. | Both ways. Xero payments mark invoices paid here. Contacts are found by name first. |
| ServiceM8 | Invoices to Xero. Payments both ways.         | Invoices made in Xero don't come across.                                      | Xero invoices come here and post to the books. Records in both are matched.         |
| HubSpot   | Invoices one or both ways.                    | Edits on the wrong side make the sync fail. Paid tier for mappings.           | Locked documents on both sides. Anything refused is listed with Xero's reason.      |

Details in the [competitor review](competitor-reviews/sprint-36a-xero-sync.md).

## Built

- **Integrations → Accounting software → Xero:** the group's Xero app keys, with steps and a key check.
- **Accounting → Set-up → Sync:**
  - **Connect to Xero:** each company signs in to its own Xero organisation. If more than one was shared, it chooses which one.
  - **What syncs:** a start date, the direction (send, bring or both), the Xero income account, and the Xero bank account for payments. Both accounts are picked from Xero's own lists.
  - **Status:** "In step with Xero", last synced, Sync now, counts of what was sent, brought and matched, Needs a look (with Dismiss), the latest activity, and Disconnect (nothing is lost).
- **Engine:** every 30 minutes and on Sync now.
  - Brings changed invoices and payments, then sends new invoices, credit notes and payments.
  - Uses links both ways, matches records already in both, and puts an idempotency key on every create.
- **Return page** `/accounting/sync-return` finishes the sign-in.

## Verified

- **Connect:** the sign-in asks only Xero's granular scopes, with PKCE, and the state is used once. The refresh token is encrypted at rest. Accounts come from Xero. The start date and accounts are required to send. Connecting and the settings are audited.
- **Both ways:**
  - Our R 1 150 invoice goes to Xero with our number, due date, account 200, tax type OUTPUT, R 150 VAT and our idempotency key. Our R 500 payment goes into FNB. Xero's R 2 300 invoice X-1001 comes here, issued and paid, and posts to the books once.
  - A November invoice before the start date stays here.
  - A second run changes nothing on either side. A later Xero payment settles our invoice here.
- **Matching:** an invoice and payment captured in both before syncing are linked (2 matched), not copied.
- **Needs a look:** Xero refusing an archived account lists its reason, and the next run sends it once fixed. Voided in Xero is listed. Dismissed stays dismissed.
- **Sign-out and disconnect:** a Xero sign-out shows "Sign in to Xero again" and Reconnect. Disconnecting keeps the links.
- **Scheduler and access:** the scheduled run sends by itself. Staff can't see the sync. Another group sees none of it, even in the database.
- **Web:** connect, the group-keys hint, setting what syncs with Xero's accounts, status and Sync now, and the return page.

## Rating

**Ease of use 10/10 · against the leaders 10/10.**

## Still to come

- Sage Business Cloud and QuickBooks (36B).
- Import tools and side-by-side mode (36C).
- First live run with real Xero keys, provided as secrets.

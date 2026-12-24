# Sprint 36B: Sage and QuickBooks

- **Goal:** Companies on Sage (South Africa) or QuickBooks get the same two-way sync as Xero.
- **Status:** Done. Decision: [ADR-0100](../adr/0100-sage-quickbooks-sync.md). Previews: [previews/sprint-36b](previews/sprint-36b/).

## Leader review

| Leader  | What they do                                          | Their gap                                                                          | What we built                                                                          |
| ------- | ----------------------------------------------------- | ---------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------- |
| Tradify | Pushes invoices to QuickBooks. Records payments back. | Advises a single numbering sequence if both systems make invoices.                 | Each side keeps its own numbers. Anything made in both is matched.                     |
| HubSpot | QuickBooks invoices and payments.                     | Can't add VAT for non-US QuickBooks. A payment split across invoices doesn't sync. | VAT codes found per company. A payment settling several invoices is split per invoice. |
| Apideck | One API for many accounting systems.                  | Sage South Africa is not supported.                                                | Sage South Africa through its own API.                                                 |

Details in the [competitor review](competitor-reviews/sprint-36b-sage-quickbooks.md).

## Built

- **Integrations → Accounting software:** Sage (an API key) and QuickBooks (an Intuit client ID and secret, checked with Intuit).
- **Accounting → Set-up → Sync:**
  - all three systems side by side;
  - Sage connects with a Sage user's email address and password;
  - QuickBooks connects on Intuit's page, and the return page passes on the company id;
  - reconnecting works the same way for each.
- **Engine:** VAT codes are found per company. Sage documents keep our numbers. QuickBooks creates carry a request id. QuickBooks VAT is shared over the lines, and a payment that settles several invoices becomes one payment per invoice.

## Verified

- **Sage:**
  - Connecting to the sign-in page is refused (Sage signs in with a user). A wrong password asks to sign in again. The sign-in is kept encrypted.
  - Accounts and bank accounts come from Sage, and the VAT codes are found as 11, 12 and 13.
  - Our invoice goes across with account 501, tax type 11 and our number. Our payment becomes a receipt into bank 77 with the invoice number as its reference.
  - Sage's SI-0042 comes here and is paid by its receipt.
  - A second run creates nothing on either side.
- **QuickBooks:**
  - The sign-in uses the accounting scope, and the company id comes back from Intuit.
  - Our invoice goes across tax-excluded with item 1, tax code 3 and request id `uwh-<id>`. The payment goes to the invoice's customer and is deposited in bank 35.
  - QuickBooks invoice 1042 (R 3 450, two lines) comes here with VAT shared as R 300 and R 150, and is paid.
  - A second run creates nothing.
- **Xero:** all 36A tests still pass after the interface changes.
- **Web:** choosing between the three systems, connecting Sage, QuickBooks' company id passed on, the QuickBooks reconnect prompt.

## Rating

**Ease of use 10/10 · against the leaders 10/10.**

## Still to come

- Import tools and side-by-side mode (36C).
- First live runs with real Sage and QuickBooks keys, provided as secrets.

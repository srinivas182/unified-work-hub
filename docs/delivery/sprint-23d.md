# Sprint 23D: Protecting supplier payments

- **Goal:** The wrong supplier invoices don't get paid: bank changes are checked by phone by a second person, duplicates are blocked, and invoices are matched to the order and to what arrived.
- **Status:** Done.
- **Done when:** A supplier asks in the portal to change bank details; their invoices show "Don't pay yet" until a colleague phones the number on file and confirms. The same invoice sent again is blocked. An invoice for more than has arrived needs a reason to confirm.

Competitor review: [sprint-23d](competitor-reviews/sprint-23d-payment-protection.md). Previews: [previews/sprint-23d](previews/sprint-23d/). Decision: [ADR-0053](../adr/0053-payment-protection.md).

## Leader review (summary)

| Leaders do                                                                                                                                                                                                             | Their gap                                                                                                                   | We built                                                                                                                                                                                                                                                                                                                                 |
| ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| AP automation (Corpay, Tipalti, Payhawk, ApprovalMax): bank changes held and verified out of band with a second approver; duplicates (including reformatted numbers) blocked; PO and receipt matching; full audit log. | Enterprise-priced or add-ons; callbacks are policy, not enforced steps; small suppliers have no safe way to change details. | Bank changes from staff or the portal (with the bank's letter); a second person must phone the number on file before the request; "Don't pay yet" on invoices; duplicates blocked even when reformatted, same file blocked, look-alikes flagged; three-way match with a tolerance per company; warnings need a reason, kept and audited. |

## Delivered

- **API:**
  - supplier bank accounts (encrypted, last four digits only), requested by staff or in the portal with a letter;
  - checked by a different person against the phone number on file at the time;
  - the supplier emailed about every request and change;
  - turn a change down;
  - payment hold on invoices;
  - checks on invoices: duplicate (normalised number), same file (SHA-256), look-alike, no order, more than ordered, more than arrived (three-way), bank change pending;
  - confirmation needs a reason for each warning, kept as overrides;
  - a match tolerance in purchasing settings.
- **Web:**
  - the bank details section on the supplier page (current details; a pending change with a call checklist, or "someone else must check"; adding or changing details);
  - a "Bank change to check" chip on the supplier list;
  - the checks panel with reasons and the "Don't pay yet" banner on the invoice page;
  - bank details and the change form (with the letter) in the supplier portal.

## Verified

- **API:** 5 feature tests:
  - a bank change needs a second person who phoned, and the requester can't confirm their own request;
  - a portal change needs the letter, holds payment, flags the supplier and can be turned down;
  - duplicates are blocked across reformatted numbers, and look-alikes are flagged;
  - the three-way match against what arrived needs a reason, which is kept, and earlier invoices count against the order;
  - a clean match confirms without warnings.

  The 23C tests were updated for the new checks.

- **Web:** 3 tests: the call checklist before confirming, the requester told someone else must check, and reasons sent with the confirmation.

## Rating (ease of use / against the leaders)

**9 / 9.**

- **Why:** the controls leaders sell as add-ons are built into everyday screens. The callback is a step you can't skip, and each warning reads in plain words with the amounts.
- **Not 10:** there's no confirmation-of-payee check with the bank yet, and paying invoices arrives with the ledger (Sprint 32).

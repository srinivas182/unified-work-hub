# Competitor review: Sprint 23D, bank changes, duplicates and three-way matching

## What the leaders do

- **AP automation (Corpay, Tipalti, Payhawk, ApprovalMax, HighRadius):**
  - Hold vendor bank changes and verify them out of band, with a second approver, before any payment.
  - Block duplicates, including reformatted invoice numbers.
  - Match invoices to the PO and goods receipt.
  - Keep an audit log with before and after values.
- **Guidance for small businesses:**
  - Never accept a bank change based on an email.
  - Match the bill, the purchase order and the delivery record, so you pay only for what arrived.
- **Xero:** these controls mostly come from add-ons (ApprovalMax flags bank-detail changes and duplicates).

## Gaps

- These controls are enterprise-priced, or add-ons on top of the accounting package.
- Callback rules are a policy document, not a step the software enforces (who phoned, which number).
- Small suppliers can't safely tell you about a real bank change.

## What we build (23D)

- **Bank changes from staff or the supplier portal** (portal requests need the bank's letter). Only the last four digits are ever shown.
- **Someone else must phone the number that was on file before the request** and tick that they did. The supplier's contact on file is emailed about every request.
- **"Don't pay yet" on the supplier's invoices** until the change is checked, and a flag in the supplier list.
- **Duplicates blocked,** even when the number is written differently or the same file is sent again. Look-alikes are flagged.
- **Three-way match on every invoice** against the order and what arrived (with earlier invoices counted), within a tolerance each company sets.
- **Warnings need a reason,** kept with the invoice and in the audit log.

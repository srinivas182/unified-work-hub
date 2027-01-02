# ADR-0169: Paying suppliers

- Status: accepted (owner's decision, 2 January 2027)

## Context

The hub reads, checks and confirms supplier invoices (ADR-0052) and holds payment when a supplier's bank details change until a second person phones them (ADR-0053). It couldn't pay them: finance had to rebuild the list in their banking app, nobody could see at a glance what was overdue, and nothing stopped a big payment going out without an okay. ADR-0167 said supplier payments would follow in R3.

The owner's bar is ease of use: someone with no training must understand every screen, with fewer steps than Xero, Zoho Books or Odoo.

## Decision

**The hub never moves money.** It prepares the payment and records what the bank did. People upload a file to their own bank.

**One "To pay" page per company** (Money and stock → To pay, permission `purchasing.payment.view`): confirmed supplier invoices not yet paid, grouped by what happens next — Ready to pay, New, Waiting for approval, In a bank batch — with totals at a glance (overdue, due in the next 7 days, everything we owe), a "What we owe each supplier" view by how late (not due yet, 1–30, 31–60, 61–90, over 90 days; by due date, or 30 days after the invoice when it has none), and "Paid lately" with Undo. The supplier's page shows what we owe them. Words on screen are plain: never "AP", "creditors" or "SLA".

**States on the invoice** (`pay_status`): not started (shown "New") → `waiting` (for approval) → `ready` → `in_batch` → `paid`. Part payments from bank lines keep the state and show what's already paid.

**Approval by amount uses the Approvals module** ("Who approves what") with a new subject type `supplier_payment`. Only a rule made for exactly that type counts (a general "any type" rule doesn't stop everyday payments); without one, anyone with `purchasing.payment.manage` marks invoices ready, and the page says how to set a limit. Over the limit, "Mark ready to pay" asks for approval (`ApprovalRequests::askFor`, source `supplier_payment`). The person who asked is never an approver; if the Approvals fallback ever makes them the only approver, their own approval is refused and the invoice goes back with a note.

**Bank batches** (`purchasing_payment_batches`, `purchasing_payment_batch_items`): pick invoices that are ready, make a batch (PB-0001 per company), download the bulk payment file, press "Mark sent to bank" (the batch then can't change), and "Mark paid" once the bank pays (the day, the bank's reference, and any invoices the bank didn't pay, which go back to Ready). Each supplier gets one "you've been paid" email listing the invoices (ADR-0166 skips made-up and test addresses).

- An invoice is in one batch at a time: row locks in one order, and a partial unique index on `(invoice_id) WHERE holds`.
- Paid can't be paid again: the invoice row is locked and its state checked; payments from a batch are unique per `(batch_id, invoice_id)`, and from a bank line per `bank_line_id`.
- Only invoices with checked (verified) bank details go in. Each item keeps the account it pays. A pending bank change holds payment; if the supplier's details change after the batch was made, the file can't be downloaded and the batch can't be sent until that invoice is taken out and put in a new batch.

**The bank file is one generic CSV**, one row per invoice so each bank statement line matches one invoice by amount and reference: Beneficiary name, Bank, Branch code, Account number, Account type, Amount (rand, two decimals), Beneficiary reference (company and invoice number, at most 20 characters), Our reference (the invoice number, at most 20). It follows the payroll bank file (ADR-0105). We are not yet confident of each bank's own import layout (FNB, Standard Bank, ABSA, Nedbank), so bank-specific layouts are left for later, once tested with each bank. Full account numbers leave the hub only in this file: it needs `purchasing.payment.manage`, is audited (`purchasing.batch.downloaded`) and is never cached; spreadsheet formulas are neutralised.

**Marking paid** happens three ways, all recorded as `purchasing_supplier_payments` (source `hand`, `batch` or `bank`):

- by hand ("Already paid it?": the day and the bank's reference; not for invoices waiting for approval or over the limit without one, nor when a bank change is pending);
- from a batch marked paid;
- from a bank statement line matched in Accounting (ADR-0091): `Matcher` calls the new `Purchasing\Contracts\SupplierPayments::paidFromBank`, and undoing the match calls `bankMatchUndone`.

**The books**: Purchasing publishes `SupplierInvoicePaid` and `SupplierPaymentRemoved`. When the company keeps its books in the hub, Accounting posts hand and batch payments (debit what we owe suppliers, credit the bank account) and reverses them on Undo; bank-line payments are already posted by the match, so they're skipped. Accounting's ageing and bank matching subtract payments made outside bank matching (`paidOutsideBank`), so a payment is never counted twice and a later bank line matches the entry already in the books. "Post what's missing" posts hand and batch payments too.

**Each invoice is confirmed once**: a partial unique index on confirmed invoices per `(group, company, supplier, number_key)` closes the gap when two people confirm the same invoice at the same moment; the error says "This invoice from <supplier> is already in the hub (<reference>)". Duplicates confirmed before this are never deleted or unconfirmed (the books may have them): the migration flags the later copies (`duplicate_of`), which are left out of the index and can't be paid.

**Permissions and the assistant**: `purchasing.payment.view` and `purchasing.payment.manage` (sensitive), on by default for finance, owners and admins. Every change is audited (`purchasing.payment.*`, `purchasing.batch.*`). My Buddy can show what's to pay, mark invoices ready, make a bank batch and show what we owe each supplier; the bank file stays a person's download.

## Consequences

- Paying a supplier is: confirm → Mark ready to pay → Make a bank batch → Download → upload at the bank → Mark sent → Mark paid. If the bank statement comes into Accounting, matching can replace the last step.
- Partial payments come only from bank lines; hand and batch payments pay what's owed in full.
- One row per invoice means more bank lines (and possibly fees) than one payment per supplier; matching stays exact.
- Bank-specific file layouts, payment dates planned ahead, and foreign-currency suppliers are later work.

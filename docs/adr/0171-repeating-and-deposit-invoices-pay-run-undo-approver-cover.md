# ADR-0171: Repeating and deposit invoices, undoing a pay run, and approver cover

- Status: proposed (Batch C, 2 January 2027)

## Context

The module review (Billing, Payroll, Approvals) found four gaps that real businesses hit in their first month:

- Monthly retainers, support contracts and rent mean typing the same invoice again every month (Xero and Zoho Books repeat invoices).
- Trades and builders ask for a deposit (for example 50% upfront) before starting, then invoice the rest. The hub could only turn a whole accepted quote into one invoice.
- A finalised pay run couldn't be corrected: a wrong salary meant hand-made journals.
- An approver on leave held up every request until escalation (16 working hours by default).

The bar is the owner's: each must be understandable by someone with no training.

## Decision

### 1. Repeating invoices (Billing)

- **"Repeat this invoice"** on any invoice (not credit notes or deposits): weekly, monthly, every three months or yearly; a first date (today or later); and no end, a last date, or a number of invoices. Monthly, three-monthly and yearly repeats keep a day of the month; **29, 30 and 31 fall on the last day of shorter months** (28 or 29 February, 30 April) and go back to the chosen day when the month has one.
- Each date either **finishes the invoice** (numbered, and optionally **emailed** to the client with the PDF and pay link) or **saves a draft for me to check** (the person who set it up gets an email and push). Drafts are never emailed.
- A repeat is a snapshot (`billing_recurring_invoices`): client, bill-to, title, lines, terms and "due N days after" copied from the invoice when it's set up. Changing the original invoice later doesn't change the repeat.
- **The daily run** (`billing:repeat-invoices`, 06:05 South African time, `onOneServer`, `withoutOverlapping`) queues one job per workspace. Each date is made once: the repeat row is locked while its invoice is made, and `billing_recurring_runs` is **unique per repeat and date**, so a second run, a retry or two servers can't make it twice. After a gap (servers down) it catches up at most 12 dates.
- The invoice is made through `Invoices`, as the person who set the repeat up, so **numbering, VAT, the R5 000 full-tax-invoice check, reminders and `InvoiceIssued` are the ordinary ones** — workflows (ADR-0170), the books and webhooks see a normal invoice. It carries `recurring_id`.
- If finishing fails a check (for example the client's address on a tax invoice over R5 000), the invoice is **kept as a draft** and the person is told why. If the person can no longer write invoices, the repeat **pauses itself** with the reason on screen. If the email fails, the invoice stays issued and the person is told.
- Invoices → **Repeating** lists each repeat with the next date, how many were made, the last few invoices, and **Pause, Resume, Stop**. Resuming skips dates missed while paused (nothing is back-dated). Stopping is final; invoices already made stay.
- My Buddy can repeat an invoice, list repeats, pause and resume them (it drafts; a person confirms, ADR-0011).

### 2. Deposit invoices (Billing)

- On an accepted quote, **"Ask for a deposit"** (a percentage or an amount, VAT included) makes a draft **deposit invoice** (`is_deposit`, `quote_id`). Several deposits are allowed; together they can't be more than the quote. Once the final invoice exists, no more deposits.
- **VAT:** a deposit is a payment for the supply, so it's a tax invoice with VAT (time of supply). The deposit is split over the quote's kinds of VAT in proportion (a quote with zero-rated freight gets a zero-rated part), and deposit invoices are priced VAT-included so each line's total is exactly its share.
- **The final invoice** ("Turn into invoice") keeps every line of the quote and adds, per issued deposit and kind of VAT, a line **"Less deposit paid (INV-0004)"** (or "Less deposit (INV-0004, not paid yet)") whose before-VAT, VAT and total are exactly the deposit's (less any credit note on it), as negatives. These lines are fixed amounts (`billing_invoice_lines.deposit_invoice_id`), worked out again whenever the draft is saved, and can't be typed over. So the two invoices together charge the quote once, and **output VAT over both equals the quote's VAT**.
- The final invoice waits until every deposit is issued (or removed). A deposit taken off a final invoice can't be credited (credit the final invoice instead). A final invoice whose deposits are more than its lines can't be issued.
- **The books:** nothing changes in Accounting. The deposit posts as an ordinary invoice (debtors, sales, VAT output); the final invoice posts its net, with the deduction lines reducing sales and VAT. Over both, sales and VAT are the quote's. We recognise the deposit as income when it's invoiced rather than as "income received in advance"; for the small businesses we serve the period difference is usually nil (deposit and final invoice in the same VAT period), and it keeps the books, VAT201 and ageing simple. An accountant who wants a deposits liability account can map it later.
- The quote shows its deposits (paid or not) and what's left to invoice.

### 3. Undoing a pay run (Payroll)

- **"Undo this pay run"** on a finalised run, with a reason, makes it a draft again so it can be fixed and locked again. It keeps its number (numbers stay gapless) and needs approving again if the company approves pay runs.
- It's offered only while nobody can have acted on it; otherwise the page says why in plain words and suggests putting it right on the next run:
  - no "your payslip is ready" email has gone out;
  - the bank payments file hasn't been downloaded (`bank_file_at`);
  - the EMP201 for its month isn't marked submitted;
  - it's the latest run of its kind (no later run, draft or final).
- **Payslip emails now go out 10 minutes after locking** (`uwh.payroll.payslip_delay_minutes`), so there's time to undo a mistake. The job checks the run is still final (and the same finalising) under a row lock before sending, and records `payslips_sent_at`.
- **The books:** Payroll publishes `PayRunUndone`; Accounting reverses the entry the run posted (on its date if the month is open, else today). Each finalising has its own books source id (`posting_ref`: the run's id the first time, a new id after an undo), because the ledger allows one entry per source and kind; the reversed entry stays for the record. `PayRunFinalised` carries the id (`postingRef`, defaulting to the run id).
- Finalising and undoing lock the company's payroll settings row and the run, and check the state again, so double clicks or two admins do it once. `recent-auth` applies, as for finalising.
- Not covered: money already paid by other means outside the bank file (the person is told to check), and EMP501 files already downloaded.

### 4. Approver cover (Approvals)

- Anyone can set **"While I'm away, send my approvals to X"** from one day to another (`approval_covers`, group-wide, one person's covers can't overlap). The cover must be a colleague in the group, and for each request must work in its company.
- While a cover is on (South African dates), **new requests** that would go to the away person go to the cover instead (`approval_decisions.covering_for`), and the cover's message says "You're deciding for Lerato while they're away." Escalations follow the same rule.
- **Requests already waiting** go to the cover too: at once when the cover starts today, otherwise at the first reminder after it starts. The away person can still answer; whichever of the two answers first settles it for both (their other decision is skipped), including "everyone must approve" steps.
- **Nobody approves their own request:** if the cover is the person who asked, the request stays with the away approver. Covers can chain (up to three people); loops stop.
- **Leave suggests it:** when leave is approved for someone who decides approvals (asked in the last six months, named in a rule, or an owner or admin) and no cover covers those days, the "leave approved" email links to Approvals with the dates and their leave cover filled in (`Approvals\Contracts\ApprovalCover`). The Leave page shows the same hint.
- My Buddy can set cover and say who covers whom.

### Feature flags

These follow the R-series pattern (ADR-0167 to ADR-0170): new screens and buttons with no change to existing behaviour apart from the 10-minute payslip delay, so they aren't behind flags.

## Consequences

- New tables: `billing_recurring_invoices`, `billing_recurring_runs`, `billing_recurring_due` (scheduler only, no RLS, listed in the RLS catalogue test), `approval_covers`. New columns: `billing_invoices.recurring_id`, `is_deposit`; `billing_invoice_lines.deposit_invoice_id`; `pay_runs.payslips_sent_at`, `bank_file_at`, `posting_ref`, `undo_count`; `approval_decisions.covering_for`. All additive.
- Staff see "your payslip is ready" 10 minutes later than before.
- Property rent and device contract fees can reuse repeating invoices through a Billing contract later; progress invoices ("30% on completion of phase 1") can reuse the deposit lines.
- A per-company "deposits received in advance" account, and undo after the bank file (as "correct on the next run" lines), are later work.

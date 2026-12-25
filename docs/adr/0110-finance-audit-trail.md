# ADR-0110: The finance audit trail

- **Status:** Accepted
- **Date:** 2026-12-25
- **Sprint:** 39B

## Context

Before the finance suite is released for real money, every change to money (the books, invoices, purchases and payroll) must be traceable to who did it and when. Accountants and auditors also need to take the trail away to review it.

## Decision

1. **The review:** every route that changes finance data (142 routes across Accounting, Billing, Purchasing and Payroll) was reviewed. Each is either:
   - recorded in the audit log, with the event named; or
   - exempt, with the reason. The exemptions:
     - previews and reads that save nothing;
     - draft edits, where the issued document is recorded;
     - AI drafts;
     - messages kept on their own record;
     - provider webhooks, where the resulting payment is recorded.
2. **Gaps found and closed:**
   - renaming a bank account;
   - putting back an ignored bank line;
   - changing a budget line;
   - changing the VAT period category;
   - dismissing a sync problem;
   - working a pay run out again;
   - taking back a pay run's approval request.
3. **Kept true by tests** (`FinanceAuditTrailTest`):
   - every finance event the code records is declared, so it reads in plain words;
   - every declared finance event is recorded somewhere;
   - the list of finance write routes matches the reviewed list (`tests/Feature/Audit/finance-write-routes.php`), so a new route fails until it's reviewed.
4. **For accountants:**
   - **Money only:** the audit log gains a filter for the books, invoices, purchases and payroll.
   - **Download (CSV):** with the same filters, up to 20 000 events.
   - **Columns:** when, who, what (plain words), action, company, record, changes, IP address.
   - **Protection:** the download is recorded, spreadsheet-safe and not cached. It needs the same permission as the log.
5. **Retention:** finance events (`accounting.`, `billing.`, `purchasing.`, `payroll.`) are kept at least five years.
6. **Platform postings:** entries the platform posts by itself (from invoices, payments, pay runs) are traced through their source document, which is itself recorded. They can't be changed by hand.

## Consequences

- The trail is complete for today's routes and stays complete as routes are added.
- **Five-year minimum:** finance events are never pruned before five years, whatever the group's retention setting (90 days to 7 years, default one year). Other events follow the setting as before. The Tax Administration Act (section 29) asks for records to be kept for five years. Before this review, a group on the default would have lost finance events after a year.

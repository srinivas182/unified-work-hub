# ADR-0095: Client statements and reminders

- **Status:** Accepted
- **Date:** 2026-12-25
- **Sprint:** 34C

## Context

Sprint 34's last deliverable is statements and reminders. Billing already sends payment reminders per invoice on chosen days (Sprint 22D). Statements were missing. Xero users ask for 30/60/90-day ageing on customer statements, and third-party apps add it along with monthly sending.

## Decision

1. **Statements live in Billing**, beside invoices. They are client-facing paper that uses the company's details, bank details, branding and email connection.
2. **Content:**
   - the amount brought forward at the start date;
   - every invoice, credit note and payment in the period, with a running balance;
   - how late what's left is on the statement date (by due date: not due, 1–30, 31–60, 61–90, over 90), and the amount due;
   - how to pay (the company's bank details).
     The default period is the last three months.
3. **Delivery:**
   - Download as a PDF (Dompdf, same safe settings as invoices: nothing remote, no scripts). `PaperPdf::html` is shared.
   - Email one client, to the address on their latest invoice or one typed in, with an optional note.
   - Email everyone who owes on a date. Clients with no email address are listed, not skipped silently.
     Emails go through the company's own email connection (Integrations), with the PDF attached.
4. **Monthly:** the company picks a day (1–28). The scheduler (`billing:send-statements`, daily at 07:40) sends statements up to the end of the last month on that day. Nobody runs anything by hand. A run list of ids and dates (`billing_statement_due`) lets the scheduler find due companies.
5. **Reminders** use Billing's existing reminder service. From a customer's panel in Accounting, "Remind about N late invoices" sends them now.
6. **Audit:** each statement sent, each bulk run and schedule change.

## Consequences

- Collecting is one place: who owes (34A), the statement and the reminder.
- Statements use Billing's documents, so they include invoices from before the books started; Accounting's ageing ties those to the opening balance.

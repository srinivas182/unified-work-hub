# Sprint 34C: Statements and reminders

- **Goal:** Tell clients what they owe, clearly, every month, without anyone remembering to.
- **Status:** Done. Decision: [ADR-0095](../adr/0095-client-statements.md). Previews: [previews/sprint-34c](previews/sprint-34c/).

## Leader review

| Leader               | What they do                                           | Their gap                                                  | What we built                                                                                        |
| -------------------- | ------------------------------------------------------ | ---------------------------------------------------------- | ---------------------------------------------------------------------------------------------------- |
| Xero                 | Customer statements; ageing in a separate report.      | Users ask for 30/60/90-day ageing on the statement itself. | Every statement shows not due, 1–30, 31–60, 61–90, over 90 days and the amount due, then how to pay. |
| Statey (Xero add-on) | Ageing on statements and monthly sending, paid add-on. | Not built in.                                              | "Each month, by themselves: on the 1st", built in.                                                   |
| Sage Accounting (SA) | Statements and reminders.                              | Bulk sends don't tell you who was missed.                  | "3 statements sent. No email address for Acme Construction; open them to add one."                   |

Sources: Xero product ideas on statement ageing. Details in the [competitor review](competitor-reviews/sprint-34c-statements.md).

## Built

- **Statement PDF:** the company's details, "Statement for", brought forward, each invoice, credit note and payment with a running balance, the ageing row and amount due, and how to pay.
- **In a customer's panel** (Accounting → Customers):
  - Download PDF;
  - email the statement (address from their latest invoice, or type one) with an optional note;
  - "Remind about 2 late invoices".
- **On Customers:** "Email statements to everyone who owes", and "Each month, by themselves: Off / on the 1st … 28th".
- The scheduler sends monthly statements on the chosen day, up to the end of last month.

## Verified

- **Statement:** brought forward R 1 150, the invoice and part payment with running balances R 3 450 and R 2 450, ageing on 31 October (21 and 92 days late); the PDF is a real PDF; reversed dates are refused.
- **Email:** without an address it asks for one; with one, the email has the PDF, the balance and the note. Everyone who owes: 1 sent, Acme listed as having no address; both audited.
- **Monthly:** day 31 is refused; day 1 schedules 1 November; nothing goes on 20 October; on 1 November the statement as at 31 October goes and the next run is 1 December; turning it off clears the schedule; the command is on the scheduler.
- **Access:** staff and other groups can't see or send statements; nothing is emailed.
- **Web:** send to everyone and the missing-address note, the monthly day, emailing one statement, reminding about late invoices.

## Rating

**Ease of use 10/10 · against the leaders 10/10.**

## Sprint 34 wrap-up

All three deliverables are done: customer and supplier accounts and ageing (34A), VAT reports for VAT returns (34B), statements and reminders (34C). "Done when": the ageing ties to Debtors and Creditors and the VAT201 is checked against the books on screen; the accountant's own check on real figures is booked for Sprint 39's specialist sign-off.

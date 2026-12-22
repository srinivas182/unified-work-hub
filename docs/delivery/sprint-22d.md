# Sprint 22D: Payment links, who owes us, and polite reminders

- **Goal:** Clients pay invoices in a tap, owners see who owes what at a glance, and late payers get polite reminders without anyone chasing.
- **Status:** Done.
- **Done when:** An invoice goes out with a pay link; the client pays with Paystack or Payfast (or by EFT, recorded by hand); the "who owes us" board shows what's late; reminders go out on the chosen days and stop when it's paid.

Competitor review: [sprint-22d](competitor-reviews/sprint-22d-payments-and-reminders.md). Previews: [previews/sprint-22d](previews/sprint-22d/). Decision: [ADR-0049](../adr/0049-payments-receivables-and-reminders.md).

## Leader review (summary)

| Leaders do                                                                                                                                                                                                                            | Their gap                                                                                                                      | We built                                                                                                                                                                                                        |
| ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------ | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Xero: Pay now through Stripe or GoCardless, friendly reminders, opened/paid/overdue. Paidnice and Chaser: reminders and aged debt as paid add-ons. Paystack invoices: pay link by email. Ozow and Netcash: WhatsApp payment requests. | Pay buttons, reminders and aged debt in separate apps and fees; Stripe-first; reminders by email; companies set up one by one. | Pay with Paystack or Payfast from the company's own connections, EFT details too; payments confirmed by the provider; "who owes us" by days late; reminders on chosen days, WhatsApp first, stopping when paid. |

## Delivered

- **Integrations:** `PaymentLinks` with Paystack (initialize, verify, signed webhook) and Payfast (signed form, signed and validated notification).
- **API:**
  - send invoices by email with the PDF, WhatsApp or link;
  - the client's invoice page: what's owed, pay online, EFT details, PDF;
  - payment attempts and payments, recorded only for the exact amount the provider confirms;
  - EFT, cash and card payments by hand (never more than owed), and removing mistakes;
  - "who owes us" board;
  - reminders on each company's days, WhatsApp first, then email, stopping when paid; "Remind now";
  - `PaymentReceived` published; the writer told when paid online.
- **Web:** Send, the payments panel (owed, paid, Record a payment, Remind now, last and next reminder) on issued invoices; "Who owes us" tab; the client's invoice page on the phone; reminder days in Quote and invoice details.

## Verified

- **API:** 7 feature tests:
  - email with PDF and pay link, and what the client sees;
  - Paystack for exactly what's owed, confirmed with Paystack, a short payment ignored, repeats recorded once;
  - forged Paystack webhook refused and the signed one accepted;
  - Payfast signed form, bad notification refused, signed and validated one recorded;
  - EFT never more than owed, and removal;
  - the board's buckets, reminders on the right day on WhatsApp, "Remind now", stopping once paid;
  - other companies and groups kept out.
- **Web:** paid and part-paid labels; recording an EFT payment; the client entering an email and going to Paystack; the return check; the board's reminder.

## Rating (ease of use / against the leaders)

**9 / 9.**

- **Why:** getting paid, seeing who owes what and chasing politely are all in one place, using the SA providers the company already has, and nobody needs to remember to chase.
- **Not 10:** Ozow, Yoco and Peach don't take invoice payments yet, and the WhatsApp templates need Meta approval once.

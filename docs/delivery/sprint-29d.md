# Sprint 29D: WhatsApp credit wallet

- **Goal:** Every company knows what WhatsApp costs before sending, and credit never runs out by surprise.
- **Status:** Done. Live once our Meta credit line is set up and HQ switches it on per customer. Decision: [ADR-0077](../adr/0077-whatsapp-credit-wallet.md). Previews: [previews/sprint-29d](previews/sprint-29d/).

## Leader review

| Leader     | What they do                                                                                       | Their gap                                                                                 | What we built                                                                                                   |
| ---------- | -------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------- |
| Wati       | Prepaid wallet; buy credit; auto recharge below a threshold with an email; campaigns stop at zero. | One balance; per-country cost shown on a rate card when topping up, not before each send. | A wallet per company in rand; the cost of a send shown before sending; replies to customers never stop.         |
| Respond.io | Passes Meta's fees through with no markup; balance alerts and auto-recharge; usage history.        | Two bills to reconcile; trial plans can't top up; the balance is per WhatsApp account.    | One invoice with VAT from the same card or debit order as the package; split and move credit between companies. |
| Gallabox   | Prepaid message credits; a broadcast fails rather than sending partly when credit is short.        | You find out at send time; no per-company split.                                          | Credit is checked before a template is sent, with a plain way to top up; a monthly statement per company.       |

Sources: Wati support (top up, auto recharge), Respond.io help (WhatsApp fees) and blog, Gallabox docs (message credits), Meta's pricing page, Wati/Respond.io/SendPulse on the 1 October 2026 service-message change, Sleekflow and Whautomate on South African rates.

## Built

- **Credits module (core):**
  - wallets and a record of every charge;
  - charges from Meta's own pricing on status webhooks, once per message;
  - 1,000 free service replies a month on each number;
  - South African and other-country prices.
- **Estimate:** "This costs about R204 for 240 people. You have R42.10." It shows on Settings → WhatsApp credit and under a template in the inbox. A template the credit can't cover is refused at once.
- **Top-ups** split between companies, through billing: VAT invoice, saved card or debit order, signed confirmation to the cell.
- **Alerts and automatic top-up**; moving credit between companies; a monthly statement (email and CSV).
- **HQ:**
  - Platform keys → WhatsApp prices (rand per message by category, South Africa and other countries);
  - feature "WhatsApp messages paid from credit" per customer or package;
  - credit invoices.

## Verified

- **API:** 11 new tests, full suite passing:
  - top-ups added once per company;
  - one charge per delivered message by Meta's category, the other-country rate, free service replies and not-billable messages;
  - service charged after the free allowance;
  - nothing charged when Meta bills the customer;
  - a template refused when credit is short, with replies never stopped;
  - the estimate;
  - one low alert, then an automatic top-up;
  - top-ups through billing with the minimum and permissions;
  - moving credit and the statement (JSON and CSV);
  - cross-tenant isolation;
  - HQ credit invoice with VAT pushed to the cell, and automatic top-ups never redirecting.
- **Web:** balances and this month, the estimate, a top-up with VAT shown, and the message when Meta bills the customer.

## Rating

**Ease of use 10/10 · against the leaders 10/10.** Each company sees its own balance and this month's spend in rand. Every send shows its cost first, and replies to customers never stop. Top-ups come on the same invoice and card as the package, with VAT, and can top themselves up.

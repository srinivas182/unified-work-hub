# ADR-0080: Rewards for accepted ideas and confirmed bugs

- **Status:** Accepted
- **Date:** 2026-12-24
- **Sprint:** 30D

## Context

We want customers to tell us what to build and what's broken. Leaders pay for this in different ways. Security bug bounties pay cash, but only for security findings, through a separate platform. Netlify pays credits for non-critical findings. Billing systems like Stripe keep a customer balance that comes off the next invoice on its own. Nobody joins the idea board to the bill.

## Decision

1. **A ledger in HQ** (`hq_rewards`). Earned rows are positive: `idea`, `bug`, and `goodwill` from staff. Rows used on an invoice are negative (`applied`). If that invoice is cancelled unpaid, they come back (`returned`). The balance is the sum, in cents before VAT.
2. **Earned once, on HQ's answer.** An idea earns when HQ moves it to Planned or later. An issue earns when it moves to Being worked on or Done. A unique index makes it once per item, however often its status changes. Items merged into another earn nothing; the kept one does. A monthly cap per workspace (default 5) stops farming. Amounts and the cap are in HQ → Platform keys → Rewards (R100 an idea, R50 a bug by default).
3. **Taken off the next renewal on its own.** The renewal invoice gets a "Rewards" line for up to its subtotal. VAT is worked out on what's left, and what's left over carries on. If rewards cover the whole invoice, it's marked paid without touching the card. The first payment is never reduced, so the card is still checked and saved.
4. **The workspace hears about it.** HQ sends the amount with its answer. The cell keeps it on the idea, shows "R100 off your next invoice" on the card, and adds a thank-you line to the email and push the author and voters already get (ADR-0079).
5. **Visible both sides.** The package page shows the balance, what it's for, and each line earned or used. The next charge shows the amount after rewards. HQ's customer page shows the same, and billing staff can add thank-you credit with a reason, which is audited.

## Consequences

- Rewards are a discount on our invoice, not money paid out, so there's no payout or tax-reporting process.
- A cancelled customer's unused balance simply stays; there's no cash value.

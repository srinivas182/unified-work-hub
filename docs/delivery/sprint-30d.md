# Sprint 30D: Rewards for accepted ideas and confirmed bugs

- **Goal:** Customers earn money off their package for helping us, and it comes off the bill on its own.
- **Status:** Done. Decision: [ADR-0080](../adr/0080-rewards-for-ideas-and-bugs.md). Previews: [previews/sprint-30d](previews/sprint-30d/).

## Leader review

| Leader                  | What they do                                                               | Their gap                                                             | What we built                                                                                |
| ----------------------- | -------------------------------------------------------------------------- | --------------------------------------------------------------------- | -------------------------------------------------------------------------------------------- |
| Netlify bug bounty      | Cash for critical and high security findings; credits for everything else. | Security reports only; ideas earn nothing.                            | Accepted ideas earn as well as confirmed bugs, from the board people already use.            |
| Paddle (YesWeHack)      | Cash bounties by severity through a bug-bounty platform.                   | A separate platform and sign-up; aimed at researchers, not customers. | Nothing to join: HQ's answer gives the reward, once per item, with a monthly cap.            |
| SnapDeploy              | Credits to the account for confirmed bugs, amount set by the team.         | Decided case by case; no rule the customer can see.                   | Fixed amounts shown on the package page and the ideas board; staff can add thank-you credit. |
| Stripe customer balance | A credit balance that comes off the next invoice by itself.                | Not joined to feedback; the customer can't see what earned it.        | Every line says which idea or bug earned it; the next charge shows the amount after rewards. |

Sources: Netlify bug bounty page; Paddle's YesWeHack programme; SnapDeploy blog; Stripe docs on customer balance.

## Built

- **Earned on HQ's answer:** an idea moved to Planned or later earns R100; an issue moved to Being worked on or Done earns R50 (set in Platform keys → Rewards). Once per item, at most 5 a month per workspace, nothing for merged copies.
- **Off the next renewal on its own:** a "Rewards" line on the invoice, VAT on what's left, the rest carried over. A fully covered month is paid without touching the card. Unpaid invoices give their rewards back.
- **Your package:** "R 250.00 in rewards", what earns them, every line earned or used, and the next charge after rewards. "Suggest an idea" is one tap away.
- **Ideas board:** "R 100.00 reward" on the idea; the author and voters get a thank-you line in the email and push.
- **HQ:** the reward shows on the idea in the inbox; each customer's page shows their rewards, and billing staff can give thank-you credit with a reason.

## Verified

- **API:** earned once per idea; new issues earn nothing until confirmed; cap per month resets with the month; merged copies earn nothing; renewal takes R150 off, VAT on the rest; a renewal covered in full is marked paid without charging a declining card; rewards come back when an unpaid invoice is cancelled; the cell keeps the reward once and thanks the author once; support staff can view but not give credit.
- **Web:** rewards card with balance, lines and the next charge after rewards.

## Rating

**Ease of use 10/10 · against the leaders 10/10.** Customers do nothing extra: they suggest or report as before, see the reward on the idea, and pay less next month without asking.

## Still to come

- A first payment isn't reduced, so the card is still checked. Rewards earned in the trial come off the first renewal.

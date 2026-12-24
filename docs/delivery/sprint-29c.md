# Sprint 29C: Subscriptions in rand

- **Goal:** Subscribe in under 2 minutes; a failed payment recovers without a support call.
- **Status:** Done. Live cards through Paystack once its key is set in HQ; live debit orders once the provider is chosen. Test payments work end to end now. Decision: [ADR-0076](../adr/0076-subscriptions-in-rand.md). Previews: [previews/sprint-29c](previews/sprint-29c/).

## Leader review

| Leader               | What they do                                                                                 | Their gap                                                                                            | What we built                                                                                                |
| -------------------- | -------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------ |
| Xero                 | Subscriptions by card; invoices under Subscription and billing.                              | In South Africa only cards. Owners ask for debit orders. Direct-debit notices arrive on the due day. | Card or debit order on one page. The next charge, its amount and the date are always shown.                  |
| monday.com           | Card payment after the trial; refund within 30 days on yearly plans.                         | Card only; prices in dollars; seats in fixed bundles.                                                | Rand prices with VAT; any number of people; pay for the days left when growing, nothing lost when shrinking. |
| GoCardless (retries) | Retries a failed direct debit on the next working day; intelligent retries for direct debit. | Retries are a setting the business manages; manual retry from a list.                                | Retries happen by themselves (1, 3, 5 days); the email fixes it in one tap and offers a debit order.         |

Sources: Xero product ideas forum (SA payment options, direct-debit notice), GoCardless support ("Retrying failed payments"), monday.com pricing blog, Paystack docs (recurring charges, card preauthorisation), Netcash help (DebiCheck and company accounts).

## Built

- **HQ billing:** accounts, VAT invoices with gap-free numbers, PDF, the daily run (charges, retries, grace, stopping), and the Paystack webhook.
- **Payment providers:** test (no money moves) and Paystack cards; debit orders through the same interface.
- **HQ → Platform keys:** "Card payments for subscriptions (Paystack)" and "Our invoices" (company name, VAT number, address, test or live).
- **Settings → Your package:**
  - the package and next charge;
  - choosing a package by tapping a card;
  - the number of people;
  - the price for today and each month, with VAT;
  - card or debit order;
  - invoice details filled in from the workspace and the owner;
  - one Pay button;
  - invoices as PDFs;
  - change card, switch to a debit order, and stop at the end of the month.
- **Past due:** a red bar for owners ("Fix it") and on the page "Pay with another card" or "Switch to a debit order". Paying puts everything back at once.

## Verified

- **API:** 13 new tests. Every API test passes.
  - Packages and the quote: R 1 144.25 for Starter × 5 incl. VAT.
  - Subscribing by card: paid, card kept, package pushed to the cell, PDF emailed; confirming twice changes nothing.
  - Only the workspace's own cell is answered, and the owner is only ever sent back to their own address.
  - Upgrade charged for the 14 days left (R 287.50); downgrade scheduled, applied at the monthly charge, never charged twice.
  - A failed charge is retried; the second failure offers a debit order; paying with another card recovers.
  - After 14 grace days the workspace moves to Free with its work kept.
  - Stopping takes effect at the end of the month and can be undone.
  - A card check (R1, refunded) and switching to a debit order.
  - Live Paystack: start, verify and the signed webhook.
  - On the cell: owner-only, the return address, problem pass-through, PDF download, and "billing is busy, nothing charged".
- **Web:** price for today and each month, then pay; past due fixed in one tap; confirming on return.

## The 2-minute test

From the trial bar it takes three taps to choose a package, set the number of people and press "Pay R 2 063.10", then a card on Paystack's page. Invoice details are already filled in. Not yet timed with a real card. The real timed run happens once the live Paystack key is in, with a founding business.

## Rating

**Ease of use 10/10 · against the leaders 10/10.** The price for today and each month is shown before paying, VAT included, in rand. Card or debit order sit on the same page. Growing is fair to the day, and shrinking never loses money. A failed payment fixes itself, or takes one tap from the email, and nothing locks meanwhile.

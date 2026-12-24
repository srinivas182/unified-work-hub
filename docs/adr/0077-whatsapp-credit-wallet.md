# ADR-0077: WhatsApp credit wallet

- **Status:** Accepted
- **Date:** 2026-12-24
- **Sprint:** 29D

## Context

Meta charges per delivered WhatsApp message, by category and the recipient's country. Since 1 October 2026 service replies are charged too, after 1,000 free a month on each business number, and utility templates inside the customer-service window are charged. Leaders (Wati, Respond.io, Gallabox) run a prepaid wallet: you top up and watch the balance. Most show the cost only after sending, and a group of companies shares one balance.

## Decision

1. **A wallet in rand for each company**, plus one for the group's own inbox. The cell keeps them in `credits_wallets` and records every top-up, charge, free reply and move in `credits_entries` (both company-scoped RLS, group rows allowed). The `Credits` module is core and offers `Credits\Contracts\WhatsAppCredits` to the inbox.
2. **On only when HQ says so**, through the `whatsapp-credits` feature per customer or package. That means the customer's WhatsApp is paid through our credit line. Otherwise Meta bills the customer's own card, nothing is charged here, and the page says so.
3. **Charged as Meta bills.** The status webhook carries Meta's own `pricing` (category, billable). We charge once per message id, at HQ's price for that category and market (South Africa or other countries). Service replies are free until the number's 1,000 for the month are used. Anything Meta marks not billable is free.
4. **Prices are set in HQ**, in rand per message before VAT, under Platform keys → WhatsApp prices. They are sent to every cell, so a quarterly Meta change needs no deploy.
5. **The cost before sending.** `POST /credits/estimate` turns recipients and a category into "This costs about R204 for 240 people. You have R42.10." The inbox shows it under a chosen template, and the credit page has the same calculator. A template the credit can't cover is refused at once, with a plain way out. Replies to customers are never stopped.
6. **Top-ups go through billing (ADR-0076).**
   - A top-up can be split between companies.
   - It is charged to the saved card or debit order, or paid on the provider's page the first time.
   - The invoice adds VAT; the credit itself is before VAT.
   - HQ confirms each paid top-up to the cell with a signed call. The call is idempotent per invoice and wallet.
7. **Alerts and automatic top-up.**
   - One alert (email and push) to owners and that company's admins when a wallet drops below its alert level.
   - With an automatic amount set, it tops up by itself, at most once an hour.
   - An automatic top-up never redirects, and a failed one is reported.
8. **Moving credit** between companies (group owners and admins) never goes below zero. **A monthly statement** (CSV) is emailed on the 1st and downloadable any time.

## Consequences

- Live charging needs our Meta credit line or tech-provider billing setup. Until then customers stay on Meta billing, and the feature is off.
- Broadcasts (sending one template to many people) arrive with the marketing tools. The estimate endpoint is ready for them.

# ADR-0092: Reconciling a month, and bank feeds through Stitch

- **Status:** Accepted
- **Date:** 2026-12-24
- **Sprint:** 33C

## Context

Sprint 33 is done when a month of bank transactions is reconciled, with most matched automatically. 33A brought statements in and 33B matched them. Two things are left: proving that a month agrees with the bank, and getting transactions without downloading files.

- Direct bank feeds in South Africa run through accounting vendors' agreements with banks (Sage lists direct feeds with FNB, Nedbank and Standard Bank).
- Stitch is a South African open-banking platform with one GraphQL API. Its docs say that reading a user's bank data needs a user access token (OAuth authorisation code with PKCE), while client tokens (client credentials) cover payments.
- CLAUDE.md: payments and email (and so other providers) are connected under Integrations, with no manual command runs; secrets are encrypted; webhooks and internal calls are signed.

## Decision

1. **Reconciliation per bank account per month** (`Reconciliation`):
   - The bank's balance is taken from the last statement line in the month that carries a balance, or typed in when the file has none.
   - The books' balance is the bank account's balance in the ledger at month end.
   - The gap is explained by amounts in the books that aren't on the statement yet (not linked to any bank line, dated from the first statement line), lines not matched yet, and lines left out.
   - The difference is: bank − (books − not on the statement yet + not matched + left out).
2. **Sign-off** only when nothing is left to match and the difference is nil. It stores the balances, the number matched and how many matched by themselves, who signed and an optional note. Matching or undoing inside a signed month is refused. Only people with `accounting.periods.reopen` (owners) take a sign-off back, with a reason; both are audited.
3. **Stitch under Integrations → Bank feeds:**
   - It is a key provider: client ID, client secret and test/live. The check gets a client token.
   - A bank account is linked once: the person is sent to Stitch's authorise page (scopes `openid offline_access accounts transactions balances`, PKCE S256, a 40-character state kept for 15 minutes and tied to the person). The return page on our web app posts the code, and the API swaps it for tokens.
   - Only the refresh token is kept, encrypted. It is replaced on every use.
   - The shared account is chosen by the id linked before, else the last 4 digits, else the only account shared.
4. **Fetching:**
   - The scheduler runs `accounting:sync-bank-feeds` every 15 minutes. It queues one job per workspace with feeds due, and each feed is fetched every six hours. People can also press "Get new transactions".
   - The last 45 days are fetched each time. Stitch transaction ids become fingerprints, so nothing comes in twice.
   - Fetched lines go through the same store and auto-match as imported statements.
   - When the bank asks to sign in again (the token is refused), the feed shows "Reconnect".
   - A small run list (`acc_bank_feed_runs`: feed id, group id, next run) lets the scheduler find due feeds without reading tenant data.

## Consequences

- A month can be proved and locked, and most lines match without anyone (33B's auto-match).
- Feeds need the group's Stitch account and keys. They are built and tested against Stitch's documented flow with faked responses; the first live run waits for real keys (provided as secrets, never in chat).
- Other aggregators can be added as providers in the same category without changing Accounting's tables.

# Sprint 33C: Reconciling a month, and bank feeds

- **Goal:** Prove a month agrees with the bank, lock it, and stop downloading statements.
- **Status:** Done. Decision: [ADR-0092](../adr/0092-reconciliation-and-bank-feeds.md). Previews: [previews/sprint-33c](previews/sprint-33c/).

## Leader review

| Leader               | What they do                                                                      | Their gap                                                                                      | What we built                                                                                               |
| -------------------- | --------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------- |
| Sage Accounting (SA) | Direct feeds with the big banks through bank agreements; a reconciliation report. | Feeds depend on Sage's agreements with each bank; the report is separate from where you match. | Feeds under Integrations through Stitch (one bank sign-in per account); the month's proof beside the lines. |
| Xero                 | Daily feeds; reconciliation reports; AI reconciles when confident.                | Reports show balances, not a plain "what explains the gap".                                    | "The bank says / The books say / What explains the gap / The bank and the books agree", then sign off.      |
| QuickBooks Online    | Feeds; a reconcile screen where each item is ticked against the statement.        | Ticking everything again after matching.                                                       | No ticking: the month is ready the moment every line is matched and the difference is R 0.00.               |

Sources: Sage South Africa (connect my bank, supported banks); Stitch docs (bank data needs a user token; client tokens for payments); Xero bank reconciliation pages. Details in the [competitor review](competitor-reviews/sprint-33c-reconcile-feeds.md).

## Built

- **Reconcile a month** (beside Lines on each bank account):
  - months with "9 to match", "Ready" or "Signed off";
  - the bank's balance (from the statement, or typed in), the books' balance, and what explains the gap: amounts in the books not on the statement yet (listed, like a cheque not yet cleared), lines not matched yet (with "Match them"), lines left out;
  - "The bank and the books agree" at R 0.00, or "Difference to find";
  - **Sign off** with an optional note; matches in that month are then locked; owners take a sign-off back with a reason.
- **Bank feeds:**
  - **Stitch** under Integrations → Bank feeds: paste the client ID and secret, Test and connect;
  - on each bank account, "Connect a bank feed": sign in to the bank on Stitch's page, come back to "Connected. 2 transactions came in, 1 matched by themselves";
  - "Bank feed on · last fetched 2 hours ago · Get new transactions · Turn off"; "Reconnect" when the bank asks to sign in again;
  - new transactions arrive every six hours by themselves and match like statements do.

## Verified

- **Reconciliation:** opening R 10 000, a fee and a deposit on the statement, a R 500 cheque in the books only: the gap is explained exactly (difference R 0.00) but sign-off is refused while 2 lines are to match; after matching, it signs off with the note, can't be signed twice, locks matching, and only an owner takes it back with a reason (both audited).
- **Typed balance:** with no balance in the file, sign-off asks for it; R 50.00 apart is refused with the amount; the right balance signs off.
- **Feeds** (Stitch faked):
  - Integrations checks the keys by getting a client token;
  - the authorise address carries PKCE S256 and the scopes; a return address outside this workspace is refused;
  - a wrong state is refused; the code is swapped with the 64-character verifier;
  - the account is picked by its last 4 digits; 2 transactions come in, the TELKOM rule matches 1 by itself;
  - the refresh token is encrypted in the database and replaced on every use; fetching again adds nothing; a refused token marks "reconnect"; turning off removes the schedule.
- **Schedule:** the command is on the scheduler, queues due workspaces, and the next fetch is six hours later.
- **Access:** staff can't see or sign; another group gets not found and sees nothing.
- **Web:** the month's proof and sign-off; typing the balance and seeing the difference; Stitch link when feeds aren't connected; the bank-feed return page, including a cancelled sign-in.

## Rating

**Ease of use 10/10 · against the leaders 10/10.**

## Still to come

- The first live Stitch run, once the group's Stitch account and keys are in (as secrets).

## Sprint 33 wrap-up

All three deliverables are done: bank feeds and statement import (33A, 33C); reconciliation rules and matching (33B); payments matched to invoices and bills (33B). "Done when" is met: a month reconciled with most lines matched by themselves (amounts already in the books and rules on import, the rest in one press), proved to R 0.00 and signed off (33C).

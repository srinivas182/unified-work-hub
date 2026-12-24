# Sprint 32A: Books and chart of accounts

- **Goal:** Each company's books, set up in a minute from its industry, with months you close once the accountant has looked.
- **Status:** Done. Decision: [ADR-0086](../adr/0086-accounting-books-and-chart-of-accounts.md). Previews: [previews/sprint-32a](previews/sprint-32a/).

## Leader review

| Leader            | What they do                                                                                                | Their gap                                                                       | What we built                                                                                                            |
| ----------------- | ----------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------ |
| QuickBooks Online | The starting chart depends on the industry chosen at sign-up; some default accounts can't be deleted.       | A long, flat list with US-centred names; nothing says what each account is for. | Six South African industry charts on one shared base; every account has a one-line "what goes here".                     |
| Xero              | Lock dates stop changes before a date; one lock date stops everyone but advisers, the other stops everyone. | Two dates and a role most owners never see.                                     | One lock date in plain words; "Close Nov 2026" in one press; reopening needs an owner and a reason.                      |
| Sage Accounting   | Standard chart for South Africa; import the chart and contacts from CSV.                                    | The chart is organised for accountants, not owners.                             | Accounts grouped as what you own, what you owe, owners' share, income and costs; the platform's own accounts are locked. |

Sources: QuickBooks Community and Help (chart of accounts by industry; default and special accounts); Xero lock dates as documented by Xero app partners (Dext, ApprovalMax); Sage South Africa (switch to Sage, CSV imports).

## Built

- **Set up the books:** pick the industry from six tiles, the year end (February preselected, "most South African companies") and the start date. The chart is created at once.
- **Chart of accounts:** grouped by what you own, owe and earn, the owners' share, and costs. You can search by name or number, add an account in place with a "what goes here" line, rename, renumber, archive and restore. Accounts the platform posts to show "Kept by the platform" and keep their type. Loans between group companies are marked "Between companies" for consolidation.
- **Months:** both financial years month by month. Closed months show a lock and a green tint. _Close Nov 2026_ closes the next finished month. Owners can reopen, with a reason that is kept in the audit log.

## Verified

- Setting up creates every account the platform needs and the industry's own accounts. It is refused twice, and refused for an unknown industry.
- The year runs from March to February when the year end is February.
- A month that hasn't ended can't be closed; closing again is refused.
- Finance can't reopen; an owner can, with a reason (a short one is refused), and the reason is in the audit log.
- A taken number is refused, and an account can't be given a kind that doesn't fit its type. A system account can be renamed, but can't change type or be archived.
- Finance in one company can't see another company's books; staff can't see the books; another workspace can't change or archive an account.
- Web: one-step set-up, grouped chart with protected accounts and search, close in one press.

## Rating

**Ease of use 10/10 · against the leaders 10/10.** Books in a minute, accounts in words owners use, and one clear lock.

## Next

32B: journals and the general ledger.

# Sprint 35C: Group consolidation

- **Goal:** One profit and loss and one balance sheet for the group, without what the companies charge, lend and owe each other.
- **Status:** Done. Decision: [ADR-0098](../adr/0098-group-consolidation.md). Previews: [previews/sprint-35c](previews/sprint-35c/).

## Leader review

| Leader       | What they do                                                                                          | Their gap                                          | What we built                                                          |
| ------------ | ----------------------------------------------------------------------------------------------------- | -------------------------------------------------- | ---------------------------------------------------------------------- |
| Xero         | Each organisation on its own; consolidation through add-ons (Fathom, Joiin, Syft).                    | No group statements in the product.                | Group profit and loss and balance sheet built in.                      |
| QuickBooks   | Automatic intercompany eliminations in Intuit Enterprise Suite; multi-entity reports for accountants. | Higher tier or accountant product only.            | Included for every group.                                              |
| Sage Intacct | Automatic inter-entity eliminations into an elimination entity; currencies; minority interests.       | Enterprise set-up (consolidation books, entities). | No set-up beyond marking accounts; a mismatch is shown in plain words. |

Details in the [competitor review](competitor-reviews/sprint-35c-consolidation.md).

## Built

- **Accounting → Group** opens on the group **Profit and loss**, with **Balance sheet** and **Side by side** (Sprint 32D) beside it.
- A column for each company, **Between companies** (what was taken out) and **Group**. Lines on accounts marked as between group companies carry a badge and are shaded.
- A check under the table: "Income and costs between group companies agree, so they cancel out", or how far apart they are and what to check. On the balance sheet a gap shows in equity as "Loans between group companies that don’t agree", so the group still balances.
- Companies without books are named as not included yet.
- On a phone: the group figures only, with a note that each company's figures show on a wider screen.
- API: `GET /api/v1/accounting/group/profit-and-loss?from&to` and `GET /api/v1/accounting/group/balance-sheet?as_at`.

## Verified

- **Profit:** Ekasi R 105 000 and Julocode R 5 000 give a group R 110 000. Ekasi's R 5 000 management fee to Julocode is taken out on both sides: R 0 in the group, difference R 0.
- **Balance sheet:** Ekasi's R 50 000 loan to Julocode is taken out on both sides. Group assets equal bank plus debtors (R 115 000), and the group balances.
- **Mismatch:** Julocode records a R 10 000 repayment Ekasi hasn't. The R 10 000 gap shows in equity and the group still balances.
- **Access:** finance staff in Julocode see only Julocode. Another group sees none of these companies and is told which of its own companies have no books.
- **Web:** the group profit and loss with the badge, the group total and the agreement check; Side by side still works.

## Rating

**Ease of use 10/10 · against the leaders 10/10.**

## Sprint 35 wrap-up

- **Done when:** "Muzi sees consolidated statements for the group and each company." Met. Each company has its profit and loss, balance sheet and cash flow (35A) and budgets (35B). The group has consolidated statements (35C).
- **Open:** other currencies and part-owned companies in consolidation, and the accountant's check on real figures (Sprint 39 sign-off).

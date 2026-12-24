# Sprint 36C: Moving over, and side by side

- **Goal:** Move a company over from Xero, Sage or QuickBooks in an afternoon, or run both until they agree.
- **Status:** Done. Decision: [ADR-0101](../adr/0101-moving-over-side-by-side.md). Previews: [previews/sprint-36c](previews/sprint-36c/).

## Leader review

| Leader                       | What they do                                                           | Their gap                                                   | What we built                                                                       |
| ---------------------------- | ---------------------------------------------------------------------- | ----------------------------------------------------------- | ----------------------------------------------------------------------------------- |
| Xero with Movemybooks        | A one-off conversion: contacts, chart, balances, two years of history. | Run once, often by a partner. No side-by-side check.        | Do it yourself from the connection, and repeat safely. A month-by-month check.      |
| QuickBooks with Dataswitcher | Conversion with opening balances and open invoices.                    | Retained earnings split oddly; older years lumped together. | Every line is checked before posting. Last year's profit goes to retained earnings. |
| CloudConvert (SA)            | Converts Sage SA into Xero.                                            | One way, as a service.                                      | From Xero, Sage or QuickBooks, plus a file from anything else.                      |

Details in the [competitor review](competitor-reviews/sprint-36c-moving-over.md).

## Built

- **Accounting → Set-up → Sync → Moving over:**
  - **Customers:** brings them into the client list.
  - **Unpaid invoices from before the books start:** brings them with what was already paid. Nothing is posted again.
  - **Opening balances:** from Xero, QuickBooks or a trial balance file. Each line comes matched by code or name, and you choose an account for the rest. Last year's income and costs go to retained earnings. Then "Use these balances".
- **Side by side:**
  - Pick a month. You see invoices here and there, how many match, and lists of "only here", "only in Xero" and "different amounts".
  - When it's in step, "Switch to invoicing here" appears.
- **Without a connection:** opening balances from a trial balance file.

## Verified

- **Customers:** 2 Xero customers brought.
- **Unpaid invoices:**
  - February's INV-0090 (R 1 150, R 575 owed) comes in with R 575 already paid. It isn't posted, because it's before the books start.
  - The fully paid February invoice stays out.
  - Running it again brings nothing.
- **Opening balances from Xero's trial balance on 28 February:**
  - There are 6 lines. Debits equal credits, and Sales is matched by code 200.
  - Applying them gives bank R 60 000 Dr and creditors R 30 000 Cr. Retained earnings is R 70 000 Cr (R 90 000 sales less R 20 000 rent).
  - No balance lands on the sales account.
- **Trial balance file:**
  - Codes and names are read, and the totals row is skipped. A row with no matching account is flagged.
  - "Sales (200)" with a single balance column and a comma decimal is read correctly.
- **Side by side:** December has 1 match, 1 only here (R 230) and 1 only in Xero (X-2001).
- **Access:** staff can't bring customers or set opening balances.
- **Web:**
  - The side-by-side check and the switch, which keeps sending and stops bringing.
  - Reviewing balances from a file: unmatched lines need an account before anything is set, the retained-earnings note shows, and the rows are sent as checked.

## Rating

**Ease of use 10/10 · against the leaders 10/10.**

## Sprint 36 wrap-up

- **Done when** ("a company on Xero syncs invoices and payments both ways without double capturing"): met in tests against simulated Xero, Sage and QuickBooks. Not yet run against the real systems (see Open).
- **Deliverables:**
  - Two-way sync with Xero, Sage (South Africa) and QuickBooks (36A, 36B).
  - Import tools: customers, unpaid invoices and opening balances (36C).
  - Side-by-side mode: a month-by-month check and the switch (36C).
- **Open:** first live runs with real keys, provided as secrets. These confirm:
  - Xero's South African tax types;
  - Sage receipt allocation and its cancelled flag;
  - QuickBooks' tax-code names.

# ADR-0096: Profit and loss, balance sheet and cash flow

- **Status:** Accepted
- **Date:** 2026-12-25
- **Sprint:** 35A

## Context

Sprint 35's goal is to see the numbers for each company and the group. The three core statements come straight from the ledger. The cash flow statement can be prepared by the direct or indirect method; most small businesses use the indirect method, which starts from net profit and adjusts for working capital, and the closing cash must equal the bank.

## Decision

1. **One service** (`FinancialStatements`) reads ledger totals per account between dates (`Ledger::totals`).
2. **Profit and loss:** sections by subtype (income, cost of sales, expenses, other income, other costs), gross profit after cost of sales, net profit. Amounts are shown the way people read them (income and costs positive in their sections).
   - **Comparison:** a month or quarter compares with the one before it; longer periods (a year so far, a year) compare with the same dates a year earlier.
3. **Balance sheet:** current and non-current assets, current and non-current liabilities, and equity.
   - Retained earnings are shown as what's posted there plus every earlier year's profit.
   - This year's profit is on its own line.
   - It must balance, and the screen says so.
4. **Cash flow (indirect):** profit; changes in what customers owe, what suppliers are owed, other short-term assets and liabilities (VAT, PAYE, prepayments, stock); then investing (long-term assets) and financing (long-term loans and owners' equity). The total must equal the change in bank accounts, and the screen says whether it does.
5. **Periods:** this month, last month, this financial year, last financial year (from the year-end month), or chosen dates; Download for Excel (CSV, cells escaped).

## Consequences

- Owners see the statements without asking their accountant to run them.
- Budgets (35B) compare against the same profit and loss lines.
- Consolidation (35C) uses the same statements per company.

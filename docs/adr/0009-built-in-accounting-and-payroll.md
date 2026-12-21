# ADR-0009: Built-in accounting and payroll, with optional sync

- **Status:** Accepted
- **Date:** 2026-12-20
- **Deciders:** Product owner, CTO/architect

## Context

Customers want work, money and people in one place. Many already use Sage, Xero, QuickBooks or SimplePay and may not switch immediately. South African tax and payroll rules (VAT, PAYE, UIF, SDL, SARS submissions) are detailed and change regularly.

## Decision

Build **Accounting** (ledger, banking and reconciliation, debtors and creditors, VAT, financial statements, budgets, group consolidation) and **Payroll** (payslips, PAYE, UIF, SDL, SARS submission files) as modules. Each company chooses: built-in, sync with an external tool (two-way), or both during migration. Both modules are validated by a registered accountant and payroll specialist; tax tables are updated annually before they take effect.

## Alternatives considered

- Integrate only. Rejected by product owner: goal is everything in one place.
- Build only, no sync. Rejected: blocks adoption by businesses tied to existing tools.

## Consequences

- Largest single build (Phase 7, ~8 sprints).
- Ledger must be double-entry, immutable (corrections by reversing entries), fully audited.

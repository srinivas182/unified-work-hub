# ADR-0101: Moving over, and side by side during migration

- **Status:** Accepted
- **Date:** 2026-12-25
- **Sprint:** 36C

## Context

Companies arrive with years of records in Xero, Sage or QuickBooks. The leaders move customers between systems with conversion services:

- **Movemybooks** (Xero's partner), **Dataswitcher** (QuickBooks') and **CloudConvert** (which converts from Sage Business Cloud Accounting SA) move customers, account balances, outstanding invoices and history.
- These are one-off conversions, often run by a partner, and they don't help a business that wants to run both systems for a while before switching.

## Decision

1. **Moving over runs from the connection the company already has** (ADR-0099/0100). Each step can be run again safely:
   - **Customers:** every customer there is added to the client list. Existing ones, matched by email, are left as they are.
   - **Unpaid invoices from before the books start here:** each comes in with the other system's number. What was already paid is recorded as a payment marked "Paid before moving over". Each is linked, so the sync never brings it again and later payments made there still come across. Nothing is posted, because documents dated before the books start are part of the opening balances. Statements and ageing (Sprint 34) are right from day one.
   - **Opening balances:** see point 2.
2. **Opening balances come as a proposal, never posted directly.**
   - **Sources:** each account's balance on the day before the books start, taken from:
     - Xero's trial balance, which adds the `accounting.reports.trialbalance.read` scope; connections made before need a reconnect to use it;
     - QuickBooks' trial balance report;
     - a CSV file from any system. The file needs an account name, and either debit and credit or one balance. Codes may also appear in brackets. Totals and empty rows are skipped.
   - **Matching:** each line is matched to this chart by code, then by name.
   - **Checking:** the person checks every line and chooses an account for any that didn't match. Then the existing opening-balances posting runs. Last year's income and costs are added into retained earnings, and any difference goes to the opening balances account, as when balances are typed in.
   - Sage South Africa's API gives no trial balance we rely on, so Sage uses the file.
3. **Side by side.** While both systems are in use, a month is compared:
   - invoices here and there (count and total);
   - matched pairs, by link or by number;
   - invoices only here, only there, or with different amounts.

   When a month is in step, "Switch to invoicing here" stops bringing from the other system and keeps sending everything made here.

4. **Permissions.** Bringing customers and invoices needs `accounting.books.manage`. Opening balances need `accounting.journals.post`. The comparison needs `accounting.books.view`. Each import is audited.

## Consequences

- A company can move over in an afternoon, or run both systems for a few months and switch when the comparison is clean.
- These are left out: unpaid supplier bills (Purchasing has no import yet), detailed historical transactions (the opening balances carry the history), and other currencies.

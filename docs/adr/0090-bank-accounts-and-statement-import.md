# ADR-0090: Bank accounts and statement import

- **Status:** Accepted
- **Date:** 2026-12-24
- **Sprint:** 33A

## Context

Sprint 33 matches money in and out. The first step is getting the bank's transactions in.

- South African banks offer direct feeds to some accounting packages. Sage lists direct feeds with FNB, Nedbank, Standard Bank and others; Standard Bank says its feed can only be created from a Sage package. Feeds need bank or aggregator agreements, which come later (33C, as an integration).
- Every bank lets a business download transactions. The formats are OFX (versions 1 and 2) and CSV, and CSV layouts differ: one amount column or debit/credit columns, Capitec's separate fee column, preamble lines before the header, comma or semicolon separators, comma decimals, `Dr`/`Cr` suffixes.
- Duplicates are the main complaint with imports elsewhere. Xero does not remove duplicate statement lines by itself and offers a report instead; users report trouble with overlapping date ranges.

## Decision

1. **A bank account links to one bank account in the chart.** The first one uses the books' main Bank account (1000). Each later one gets the next free 10xx account of the Bank kind. We store the bank, a name and at most the last four digits of the number, never the full number.
2. **Statements are parsed in one place** (`StatementParser`):
   - OFX v1 (SGML) and v2 (XML), keeping the bank's transaction id (`FITID`);
   - CSV with the separator detected, the header found within the first 30 lines by common column names, or columns guessed from the data when there is no header;
   - amounts and dates in the forms South African banks use, with the day before the month;
   - rows that can't be read are listed by row number, never dropped quietly.
     A person can correct the column choice; the choice is sent with the file.
3. **Preview, then import.** The preview saves nothing and marks lines already here. The import saves only new lines, in one transaction, and records what came in. An import can be removed while none of its lines are matched.
4. **Fingerprints stop duplicates.** Each line's fingerprint is the bank's transaction id when there is one; otherwise date, amount, normalised description and the count of identical lines before it in the same file. A unique index on bank account and fingerprint means the same statement, or an overlapping one, adds nothing, while two real R50 fees on one day stay two.
5. **Lines have a status:** new, matched (33B) or ignored with an optional reason. Ignored lines can be put back.
6. **Tenancy:** `acc_bank_accounts`, `acc_bank_imports` and `acc_bank_lines` carry `group_id` and `company_id` with RLS. Uploads are limited to 5 MB and 5 000 lines, CSV/OFX/QFX/TXT only, and are read in memory; the file itself is not kept.

## Consequences

- Statement import works for every bank today, without agreements.
- Feeds in 33C will reuse `BankStatements::store`, so duplicates between a feed and an earlier file are caught by the same fingerprint when the feed provides the same transaction id, or the same date, amount and description.
- Lines carry descriptions that can include the names of people paid, so they are personal information (see POPIA).

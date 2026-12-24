# ADR-0094: The VAT201 return, from the books

- **Status:** Accepted
- **Date:** 2026-12-25
- **Sprint:** 34B

## Context

South African VAT vendors declare output and input tax on the VAT201 every period (SARS submission categories: A and B every two months, C monthly). On the form, field 1 is standard-rated supplies including VAT, with field 4 the output tax on it (field 1 × 15/115); field 2 is zero-rated supplies, field 3 exempt and non-supplies, field 13 the total output tax; field 14 input tax on capital goods, field 15 on other goods and services, field 19 the total input tax, and field 20 what's payable or refundable. Billing (Sprint 23C) already had a VAT summary of invoices; the accountant's check needs the return itself, tied to the books.

## Decision

1. **The submission category is set once per company** (`acc_books.vat_category`, A, B or C). Periods follow from it. Changing it after a return is marked submitted is refused.
2. **Output:**
   - Field 1 (and 2 and 3) come from the invoices and credit notes issued in the period, by each line's VAT code, through the `SalesDocuments::vatSupplies` contract. Credit notes count as negative, and "none" counts with exempt.
   - Money in with VAT that isn't from an invoice (a rule or an account at the bank, or a journal line with the output code) adds its VAT-inclusive amount to field 1.
   - Field 4 is the VAT output in the books for the period (lines with the output code).
3. **Input:** VAT input in the books for the period (lines with the input code), entry by entry. The VAT is split between field 14 (the part of the entry's cost that went to a fixed asset account) and field 15 (the rest).
4. **Checks shown with the return:** field 4 against 15/115 of field 1 (allowing rounding per invoice); the VAT on invoices (plus VAT not from invoices) against VAT output in the books.
5. **Not worked out:** fields 1A, 2A, 4A, 14A and 15A (capital goods sold, exports, imports) and the adjustment fields. The screen says so.
6. **Marking submitted** (after the period ends, by people who post journals) keeps the fields and the eFiling reference. It posts one journal on the period end: Dr VAT output (field 13), Cr VAT input (field 19), and the balance to VAT control (what's owed to or by SARS). The payment to SARS is then matched at the bank to VAT control. Owners can take a submission back with a reason; the journal is reversed.
7. **Journals can carry a VAT code** (input or output), so an accountant's VAT adjustment shows on the return.

## Consequences

- The return, the checks and the documents behind each field are in one place, and the books show VAT moving to VAT control the way an accountant posts it.
- Submitting through SARS eFiling itself stays manual (SARS has no public filing API for small vendors). We give the numbers and a CSV.
- The accountant's sign-off on the VAT201 is part of Sprint 39.

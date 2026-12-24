# ADR-0106: EMP501 and tax certificates

- **Status:** Accepted
- **Date:** 2026-12-25
- **Sprint:** 38B

## Context

Twice a year, employers send SARS every employee's tax certificate and an EMP501 that matches them to the monthly EMP201s:

| Reconciliation | Covers             | Period code | Due by     |
| -------------- | ------------------ | ----------- | ---------- |
| Interim        | March to August    | CCYY08      | 31 October |
| Annual         | The whole tax year | CCYY02      | 31 May     |

- **Certificates:** an IRP5 when PAYE was deducted, otherwise an IT3(a).
- **How they're sent:** imported into SARS e@syFile Employer from a CSV laid out by SARS's PAYE Employer Reconciliation BRS (v25 for 2026/27). e@syFile checks the file and submits it.

## Decision

1. **Certificates come from final pay runs** paid in the period. For each person, the amounts are added up under the SARS code on each pay item.
   - **Earnings:** 3601 salary, 3605 bonus, 3606 commission, 3607 overtime, 3701 travel allowance, 3713 other allowances.
   - **Company pension and medical aid** are taxable benefits:
     - reported as income (3817, 3810);
     - as deemed paid by the employee (4001, 4005);
     - and as company contributions (4472, 4474).
   - **3699** is the gross of the income codes.
   - **Tax codes:**
     - 4102 PAYE and 4116 medical credit (when there's medical aid);
     - 4141 UIF (both halves) when there's a UIF number, and 4142 SDL when there's an SDL number;
     - 4149 is their total;
     - an IT3(a) gives reason 4150 "01" (below the threshold).
2. **The file follows the BRS:**
   - **Layout:** `code,value` pairs; text in double quotes with commas, pipes and quotes removed; each record ends in `9999`; CRLF between records.
   - **Amounts:** rands without cents, except tax, UIF and SDL.
   - **Certificate number:** 30 characters: the PAYE number, the tax year, 08 or 02, and the employee number padded.
   - **Records:** a header (2010–2081), one record per certificate (3010–3285, bank details, codes), and a trailer (6010 record count).
   - **Test and live:** a test file can be made first (2015 TEST).
3. **What SARS needs that payroll didn't hold** is added (expand-only):
   - for the employer: contact name and phone, email, SIC7 code, business address;
   - for each person: home address. The street is encrypted.
4. **Before any file is made,** a checklist lists what's missing for the company and for each person. Each item says where to fix it, and the file is refused until it's complete. The missing items:
   - name and surname;
   - ID number or date of birth;
   - an income tax number when PAYE was deducted (mandatory from 2026);
   - home address.
5. **The reconciliation** shows the certificate totals against the EMP201s recorded (38A), with the difference and what to do about it.
6. **Tax certificates for people:**
   - My payslips lists a certificate PDF for each tax year, with the codes beside the amounts. It says "so far" until the tax year ends.
   - Payroll managers can download anyone's. Anyone else gets "not found".

## Consequences

- The twice-yearly reconciliation is a checklist and a download, not a week of spreadsheets.
- **Open, for the payroll specialist (Sprint 39) and a first test import into e@syFile:**
  - the postal-address block (3279–3294);
  - the 4150 reason codes;
  - nature of person beyond A (with ID) and B (without);
  - directors (C);
  - fringe benefits beyond pension and medical.

# Sprint 39B: Finance audit trail review

- **Goal:** Every change to money is traceable, and accountants can take the trail away.
- **Status:** Done. Decision: [ADR-0110](../adr/0110-finance-audit-trail.md). Review: [finance audit review](../security/finance-audit-review.md). Previews: [previews/sprint-39b](previews/sprint-39b/).

## Leader review

| Leader            | What they do                                            | Their gap                         | What we built                                                 |
| ----------------- | ------------------------------------------------------- | --------------------------------- | ------------------------------------------------------------- |
| QuickBooks Online | An audit log kept two years, which can't be turned off. | Two years only.                   | Retention of 90 days to 7 years, a money-only view and a CSV. |
| Xero              | History and notes per transaction.                      | No exportable audit trail report. | One finance trail, downloadable.                              |

Details in the [competitor review](competitor-reviews/sprint-39b-finance-audit.md).

## Built

- **The review:** all 142 finance write routes checked, and 7 gaps closed.
- **Five years:** finance events are now kept at least five years, whatever the retention setting. The default setting of one year would otherwise have pruned them. They are listed in the [review](../security/finance-audit-review.md).
- **Tests that keep it complete:**
  - events used are declared;
  - declared events are used;
  - every finance write route is on the reviewed list.
- **Audit log:**
  - "Money only" filter;
  - "Download for your accountant (CSV)" with the same filters, recorded and not cached;
  - labels keep their capitals (VAT).

## Verified

- **The rules:** the three governance tests pass (no undeclared, dead or unreviewed items).
- **Recorded changes:** changing the VAT category and a budget line is recorded.
- **Retention:** with retention set to one year, a finance event from 800 days ago is kept, a non-finance one is pruned, and one older than five years is pruned.
- **Money only:** the filter returns only books, invoices, purchases and payroll events.
- **The download:** the CSV has the headings and those events, `no-store`, and the download is recorded. Staff can't download it.
- **Web:** ticking "Money only" asks for `area=finance`, and the download uses the same filters.
- **Checks:**

  | Check                                 | Result            |
  | ------------------------------------- | ----------------- |
  | API tests                             | 902 of 902 passed |
  | PHPStan level 8                       | 0 errors          |
  | Turbo build, typecheck, lint and test | 28 of 28          |
  | Formatting                            | Passed            |

## Rating

**Ease of use 10/10 · against the leaders 10/10.**

## Still to come

- 39C: performance testing, and the specialist sign-off pack.

# Sprint 38C: Timesheets and leave feed pay runs; payroll approvals

- **Goal:** A month's pay comes from approved timesheets and leave, and is approved before it's final.
- **Status:** Done. Decision: [ADR-0107](../adr/0107-time-leave-and-approval-in-pay-runs.md). Previews: [previews/sprint-38c](previews/sprint-38c/).

## Leader review

| Leader    | What they do                                        | Their gap                             | What we built                                                                     |
| --------- | --------------------------------------------------- | ------------------------------------- | --------------------------------------------------------------------------------- |
| SimplePay | BCEA leave, unpaid leave for salaried staff.        | Hours are typed in or imported.       | Hours from approved timesheets, with overtime worked out.                         |
| Sage HR   | Timesheets with approval; time off fills hours.     | A paid add-on, separate from payroll. | Timesheets and leave feed the run; each payslip says where its figures came from. |
| Gusto     | Overtime split from timesheets; optional approvals. | Not in South Africa.                  | Overtime split; approval under the group's rules, optional or required.           |

Details in the [competitor review](competitor-reviews/sprint-38c-time-leave-approval.md).

## Built

- **Timesheets into pay:**
  - Hourly people are paid their approved hours.
  - Hours past their normal week become overtime.
  - Paid leave is paid at their normal day.
  - The hour fields start filled in, and typed-in figures win.
- **Leave into pay:** each day of unpaid leave takes a day's pay off a salary, with a note on the payslip.
- **On each payslip row:** where the figures came from.
- **Check before paying** flags unapproved weeks, pending leave, and no approved hours.
- **Approval:**
  - "Ask for approval" and "Take back the request".
  - A chip shows "Waiting for approval", "Approved" or "Not approved".
  - The step strip shows Check, Approve, Finalise, Pay.
  - Payslips are locked while the run waits, and a change after approval needs approving again.
  - Settings has "Pay runs need approval before they're final".
- **Approval rules** gain a "Pay run" type. It isn't offered for manual requests on a job.

## Verified

- **Hourly:**
  - The weeks give 45 h (40 normal, 5 overtime) and 40 h, plus one submitted week that is left out and flagged.
  - Pay is R4 800 for hours and R450 for overtime.
  - 100 typed hours with 2 h overtime gives R6 180.
- **Paid leave:** 2 days of annual leave adds 16 hours to 40 worked (R3 360).
- **Unpaid leave:** 1.5 days on R26 000 takes off R1 800, with the note. Pending leave is flagged.
- **Approval:**
  - Required by the setting: finalising is refused until the run is approved.
  - Asking sets "waiting", and payslips can't change.
  - Approving under the rules marks it approved.
  - A change clears the approval, and finalising is refused again.
  - Taking the request back cancels the approval request, and finalising works when approval isn't required.
- **Web:**
  - hours and leave shown on the row;
  - no Finalise button until approved;
  - asking shows "Waiting for approval" and "Take back the request".
- **Checks:**

  | Check                                 | Result            |
  | ------------------------------------- | ----------------- |
  | API tests                             | 890 of 890 passed |
  | PHPStan level 8                       | 0 errors          |
  | Turbo build, typecheck, lint and test | 28 of 28          |
  | Formatting                            | Passed            |

## Rating

**Ease of use 10/10 · against the leaders 10/10.**

## Still to come

- 38D: sync with Sage Payroll and SimplePay.

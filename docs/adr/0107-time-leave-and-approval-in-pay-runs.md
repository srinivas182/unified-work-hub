# ADR-0107: Timesheets, leave and approval in pay runs

- **Status:** Accepted
- **Date:** 2026-12-25
- **Sprint:** 38C

## Context

Timesheets (Sprint 24) and leave (Sprint 26) already hold what decides much of a pay run: hours worked, paid leave and unpaid leave. Typing those again into payroll is slow, and it's where mistakes come from. Many companies also want a second person to approve pay before it goes out.

## Decision

1. **Published interfaces only.** Payroll never reads another module's tables.
   - **Time** publishes `ApprovedTime::forPay(user, company, from, to)`: minutes on approved weekly timesheets for each week that starts in the period, and the weeks with hours not yet approved. A week belongs to the period it starts in, so it is paid once, whole.
   - **Leave** publishes `LeaveForPay::inPeriod(staffRecord, from, to)`: approved working days in the period (weekdays that aren't public holidays, half days counted), split into unpaid days and paid days by type, plus days still waiting for approval.
2. **How it lands on a payslip** (worked out on start and on "Work out again"):
   - **Hourly people with a sign-in:** paid their approved hours, up to their normal week. Hours past it are overtime at 1.5×. Paid leave days are paid at their normal day (weekly hours ÷ 5).
   - **Salaried people:** a day's pay (salary × 12 ÷ 260, a five-day week) comes off basic for each day of unpaid leave, with a note on the payslip.
   - **Typed-in hours and overtime win** over timesheets. The fields start filled with the timesheet figures.
   - **Each payslip row** shows where the figures came from, e.g. "152 h from timesheets, 6.5 h overtime" or "Annual leave 2 days".
3. **Check before paying** adds:
   - weeks of timesheets not approved (left out of this pay);
   - leave waiting for approval;
   - hourly people with no approved hours.
4. **Approval:**
   - **Asking:** "Ask for approval" sends the run through the group's approval rules (subject type `payroll`, amount: take-home), with the people, pay date and cost.
   - **While it waits,** payslips can't change, and the request can be taken back.
   - **When it comes back** (`ApprovalDecided`, source `payroll`), the run is marked approved or not approved.
   - **Changing an approved run** clears the approval.
   - **Requiring it:** a company setting "Pay runs need approval before they're final" makes finalising refuse until the run is approved. Without it, asking is optional.

## Consequences

- A month's pay can come from timesheets and leave with no retyping, and it is approved by someone other than the person who ran it.
- **Still to come:**
  - shift allowances and night work;
  - leave paid out on leaving;
  - Sunday hours taken from timesheets (typed for now).

# ADR-0063: Leave types and balances with South African law built in

- **Status:** Accepted
- **Date:** 2026-12-23
- **Sprint:** 26A

## Context

Sprint 26 brings leave. Leaders: Sage HR ships BCEA leave policies (sick leave with the first-six-months rule, annual leave with monthly accrual); SimplePay shows projected balances on a request; BambooHR has a clean "who's out" calendar; Timetastic is the simplest. Gaps: separate HR tools from the work; non-South-African tools don't know the BCEA, public holidays or the October 2025 Constitutional Court ruling on shared parental leave; staff are confused by cycles, accrual and carry-over.

## Decision

1. **A Leave module** (company-scoped, RLS): settings (working week), leave types, company days off, per-person working days, balance corrections, and leave itself (`leave_requests`; requesting and approving in 26B). People come from `Staff\Contracts\StaffDirectory` (new), so balances run from each person's start date.
2. **BCEA presets on for every company:** annual (3 weeks of the person's working days per 12-month cycle, earned monthly, carried over for 6 months), sick (6 weeks per 36-month cycle; 1 day per 26 worked in the first 6 months; a note after 2 days), family responsibility (3 days a cycle, after 4 months, for 4+ days a week), parental (4 months and 10 days shared between parents, calendar days, paid by UIF unless the company pays), unpaid; custom types for anything else. Legal types can be made more generous, never less (refused with the reason).
3. **Public holidays** are computed: the twelve holidays, Easter-based days, Sunday → Monday (and past the Day of Goodwill when Christmas is a Sunday), and declared election days. Company days off add to them.
4. **Counting** skips non-working days, public holidays and company days off, with half days, and explains every day it skipped. `leave/count` returns the days, what's left after, whether a note is needed and one plain sentence.
5. **Who sees what:** everyone their own balances; managers their team's; `leave.settings.manage` (owners, admins, HR) everyone's in the company, plus set-up, balance corrections (audited, with a reason) and per-person working days.
6. Module actions for the assistant: `leave.my-balance`, `leave.count-days`, `leave.team-balances`, `leave.adjust-balance`.

## Consequences

- Staff see a correct, explained balance from day one with nothing to configure.
- Balances are computed, not stored, so a rule change applies at once; corrections are explicit rows.
- Leave doesn't yet feed payroll (Sprint 38) or show on calendars (26B).

# Sprint 26A: Leave types and balances

- **Goal:** Everyone sees a correct, explained leave balance from their start date, with South African law built in.
- **Status:** Done.
- **Done when:** Staff see balances and how many days some dates take in under 30 seconds on a phone; an owner has leave set up with nothing to do; balances match hand-worked BCEA cases.

Decision: [ADR-0063](../adr/0063-leave-types-and-balances.md). Review: [competitor review](competitor-reviews/sprint-26a-leave-balances.md). Previews: [previews/sprint-26a](previews/sprint-26a/).

## Leader review (summary)

| Leaders do                                                                                        | Their gap                                                        | We built                                                                                                                                                    |
| ------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Sage HR BCEA policies; SimplePay projected balances; BambooHR "who's out"; Timetastic simplicity. | Separate tools, per-person cost, not SA-aware, confusing cycles. | BCEA presets on by default (with shared parental leave), computed SA public holidays, explained day counts, balances on web and phone, audited corrections. |

## Verified

- **API:** 3 unit tests (2027 holidays and Sunday moves, Christmas-on-Sunday, election days); 5 feature tests (presets and legal minimums; balances by the BCEA for a long-serving and a new employee; counting with holidays, company days off, half days and notes; HR corrections and per-person working days with manager and staff visibility; isolation). Full suite 587 passed; PHPStan level 8 clean.
- **Web:** 4 tests (words; balances and the day counter; no staff record; set-up with the legal minimum and a company day off). **Mobile:** 2 tests (typed dates; balance hints). 52 mobile tests pass.

## Rating

**10 / 10** on both ratings for this scope. Requesting, approving and calendars are 26B.

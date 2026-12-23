# Sprint 26B: Leave requests, approvals and who's away

- **Goal:** Ask for leave in under a minute, decide in one tap with the full picture, and always know who's away.
- **Status:** Done.
- **Done when:** A staff member asks for leave with a cover on the web or phone; the manager approves from Approvals seeing clashes; it shows on the calendar, the cover gets the tasks, and assign lists say who's away.

Decision: [ADR-0064](../adr/0064-leave-requests-approvals-and-whos-away.md). Review: [competitor review](competitor-reviews/sprint-26b-leave-requests.md). Previews: [previews/sprint-26b](previews/sprint-26b/).

## Leader review (summary)

| Leaders do                                                                                                                        | Their gap                                                                                        | We built                                                                                                                                                     |
| --------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Timetastic chat approvals and max-off rules; Deputy limits; Pacey on WhatsApp; Vacation Tracker context; SimplePay cancellations. | Separate from the work, limits and chat approval on higher plans, clashes found after approving. | Cover and task hand-over, approvals with clashes and limit shown first, one approval path with escalation, who's away grid, away in assign lists, all plans. |

## Verified

- **API:** 7 leave request tests (ask, approve, calendar, hand-over, notices; refusals; clashes and limit; cancel and withdraw; HR recording with a private sick note; WhatsApp "leave"; isolation) and leave can't be changed from the calendar. Full suite 594 passed; PHPStan level 8 clean.
- **Web:** 3 new tests (date words; asking with cover, away people left out, request waiting; deciding with clashes, a reason to say no, the month grid) plus the limit in set-up. 200 web tests pass. **Mobile:** asking and plain-word errors. Turbo 28/28.

## Rating

**10 / 10** on ease of use and against the leaders for this scope. Asking for leave by chatting on WhatsApp comes with My Buddy (47B); the "leave" reply gives balances and a link today.

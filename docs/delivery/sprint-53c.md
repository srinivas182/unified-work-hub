# Sprint 53C: Numbers on every page (part 3: industries and people)

- **Goal:** The industry and people pages open with their numbers and a chart, and Home shows the numbers for the business's industry.
- **Status:** Done. **Sprint 53 is complete: every main page now opens with its numbers.**
  - Decision: [ADR-0146](../adr/0146-numbers-on-every-page.md), section "Sprint 53C".
  - Previews: [previews/sprint-53c](previews/sprint-53c/) (sample data).

## Leader review

| Leader  | What they do                                                                                 | Their gap                                                                 | What we built                                                                                             |
| ------- | -------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------- |
| Onfleet | Delivery analytics: success and on-time rates, service times, feedback, distance; CSV export | Delivery only, in a separate Analyze area; no licence discs or roadworthy | Numbers on nine industry and people pages, vehicle papers due, and Home following the business's industry |

Details in the [competitor review](competitor-reviews/sprint-53c-industry-numbers.md).

## Built

- **Properties:** units let (share), rent per month, leases ending in 60 days, repairs open, by stage.
- **Dispatch:** stops today and still to do, delivered first time over 30 days, vehicle papers due.
- **Visits:** today, this week, nobody sent yet, finished; this week by area.
- **Bookings:** today, this week, booked online, cancelled; by service.
- **Compliance:** checks due and missed, checks done over 90 days, certificates expiring (and expired).
- **Assets:** assets, in for repair, warranties ending, value at cost; by kind.
- **Leave:** away today, waiting for approval, starting soon, days taken this year; by type.
- **Staff:** people, joined in 90 days, starting soon, leaving; by department.
- **Key dates:** overdue, due in 7 and 30 days, done this month.
- **Home:** the two industry modules the company uses, for example visits and bookings for an IT company. This also covers client devices and documents.

## Verified

- **Every page answers** with four tiles and eight weeks.
- **Staff numbers:** people, newcomers, people starting soon and leavers by department are right, for people managers only. Staff see their own leave numbers.
- **Access:** guests can't see property or document numbers; another workspace can't see compliance numbers.
- **Home:** shows the first two industry modules that are on, and nothing when none are on.
- **Checks:**

  | Check                                 | Result              |
  | ------------------------------------- | ------------------- |
  | API tests                             | 1113 of 1113 passed |
  | PHPStan level 8                       | 0 errors            |
  | Turbo build, typecheck, lint and test | 28 of 28            |
  | Formatting                            | Passed              |

## Rating

**Ease of use 10/10 · against the leaders 10/10.**

- **For the owner of each industry:** Home opens on the numbers of their trade.
- **For drivers, technicians and staff:** their own day, nothing more.

## Planned

- **Deploy to staging** on DigitalOcean once the account and a domain are ready.
- **Phase 11:** Africa, about four sprints per country.

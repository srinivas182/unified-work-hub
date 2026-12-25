# Sprint 42A: Field visits and the dispatch board

- **Goal:** Book visits and give them to technicians on one clear board.
- **Status:** Done. Decision: [ADR-0118](../adr/0118-field-visits-and-dispatch-board.md). Previews: [previews/sprint-42a](previews/sprint-42a/).

## Leader review

| Leader    | What they do                                                             | Their gap                                            | What we built                                                  |
| --------- | ------------------------------------------------------------------------ | ---------------------------------------------------- | -------------------------------------------------------------- |
| Jobber    | Drag-and-drop schedule, "Find a time", map and daily route optimisation. | Map and routing only on higher plans; per user.      | Board, Find a time and route order included; leave shown.      |
| ServiceM8 | Drag jobs onto staff and a time, drag to resize, staff told at once.     | Allocation windows are an add-on; no clash warnings. | Lanes for overlaps; warnings for clashes, leave and long days. |

Details in the [competitor review](competitor-reviews/sprint-42a-dispatch.md).

## Built

- **The Field service module**, off until an owner switches it on.
  - **Visits on jobs:** who, when, how long, the address and area, who to ask for, and notes.
  - **Steps on the day:** on the way, arrived, done or couldn't be done.
  - **Closing the job:** when the last visit is done, the job is done (a company setting).
- **The board (Visits):**
  - a row per technician on a 07:00 to 19:00 timeline;
  - drag a visit from "Still to plan" onto a technician at a time, and drag its edge to change the length;
  - clashing visits sit in lanes;
  - warnings for two visits at once, leave and days over nine hours;
  - "Route order" for each technician;
  - a red line for now;
  - missed visits from earlier days.
- **Find a time:** for a visit nobody has, "Thabo Nkosi is free at 11:30", used in one click.
- **The job page:** a Visits card with "Book a visit", each visit's state and its outcome.
- **The technician:**
  - told by push and email when a visit is given to them or moved, and whoever it was taken from is told too;
  - every booked visit goes on their calendar, and to their Outlook or Google calendar if connected.

## Verified

- **Booking:** a visit for Sipho at 09:00 for two hours in "12 Main Rd, Midrand, 1685" gets the area Midrand and a maps link.
  - Sipho hears "New visit: … on Mon 1 Feb, 09:00, 12 Main Rd, Midrand, 1685".
  - It's on his calendar as a site visit for the job; taking it from him cancels the entry.
  - A visit with no time waits in "Still to plan".
- **Warnings:** Thabo has two five-hour visits two hours apart on a day he's on leave. The board warns "away", "overlap" and "long".
- **Route order:** Sandton 08:00, Midrand 09:00, Sandton 10:00 becomes Sandton 08:00, Sandton 09:10, Midrand 10:40.
- **Steps:** Sipho sees the visit in his visits.
  - Arrived, then on the way is refused; couldn't be done without a reason is refused.
  - Done records the outcome, and sending it twice changes nothing.
  - The job is now done.
- **Access:** staff can't open the board or change someone else's visit. Another workspace sees nothing.
- **Web:** the board shows warnings, leave and hours. Planning a visit from the tray sends the technician and the time in SA time. Find a time picks the earliest gap, skips leave and respects "now".
- **Checks:**

  | Check                                 | Result            |
  | ------------------------------------- | ----------------- |
  | API tests                             | 946 of 946 passed |
  | PHPStan level 8                       | 0 errors          |
  | Web tests (field)                     | 3 of 3 passed     |
  | Turbo build, typecheck, lint and test | 28 of 28          |
  | Formatting                            | Passed            |

## Rating

**Ease of use 10/10 · against the leaders 10/10.** Everything a dispatcher does is one drag or one click. Clashes, leave and long days are flagged before the technician finds out on site.

## Still to come in Sprint 42

- **42B:** my visits on the phone, with job cards (forms as data), photos and the client's signature, and a service report for the client.
- **42C:** finishing a job with no signal, and sync (the done-when).

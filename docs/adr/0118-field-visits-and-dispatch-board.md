# ADR-0118: Field visits and the dispatch board

- **Status:** Accepted
- **Date:** 2026-12-25
- **Sprint:** 42A

## Context

Sprint 42's goal is to run teams in the field. Jobs already have an owner, a due date and the calendar's site visits (Sprint 9), and Deliveries (ADR-0071) has a board for drivers' stops. But field service work is a booking with a time, a length, a place and a technician, plus what happened when they got there. One job can need several visits. Leaders (Jobber, ServiceM8) build this around a drag-and-drop schedule.

## Decision

1. **A new optional module, Field service** (`app/Modules/Field`, off by default), with one table, `field_visits`. It has `group_id`, `company_id`, a global scope and row-level security.
   - **The booking:** job, technician, start, length, address, area, contact and notes.
   - **The day:** status (planned, on the way, on site, done, couldn't be done), the time of each step, and the outcome.
2. **Booking.**
   - **Where:** on the job page ("Book a visit") or on the board.
   - **Time and technician:** both optional, so a visit can wait in "Still to plan".
   - **Area:** taken from the address (the part after the last comma, skipping a postcode) unless it is typed in.
   - **Telling the technician:** they are told by push and email when a visit is given to them or moved. Whoever it was taken from is told too.
3. **On the technician's calendar.** Through a new Calendar contract, `VisitTime`, each booked visit becomes a site visit linked to the job on the technician's calendar. It goes to their Outlook or Google calendar when that's connected. Moving the visit moves the entry; taking it away cancels the entry. While Field service is on, the job page shows its Visits card instead of the calendar's "Visits and meetings", so a visit isn't listed twice.
4. **The board** (`/visits`, `GET /field/board`): a row per technician on a 07:00 to 19:00 timeline for one day.
   - **Moving visits:** drag a visit from "Still to plan" or from another row onto a technician at a time, snapped to 15 minutes. Drag a visit's right edge to change its length. Click a visit to change it with the keyboard.
   - **Overlaps:** visits at the same time sit in lanes, so none hides another.
   - **Warnings:** two visits at once, someone on approved leave (through a new Leave contract, `AwayDays`, which tells only "away"), and a day over nine hours.
   - **Missed visits:** planned visits from the last 14 days that nobody started.
   - **Find a time:** for a visit nobody has yet, the earliest free gap between 08:00 and 17:00 that's long enough, among people not on leave, after the current time. On a tie it picks whoever has least booked. One click uses it.
5. **Route order, without maps.** For one technician's planned visits that day:
   - visits in the same area go together, with areas in the order of their first visit;
   - new times run one after another from the first visit, with 30 minutes to reach a new area and 10 within one;
   - visits already started don't move.
     The same rule Deliveries uses (ADR-0071); ordering by driving distance needs a maps connection.
6. **Steps on the day** (`POST /visits/{id}/step`): on the way, arrived, done (with an outcome), or couldn't be done (with a reason).
   - **Order:** steps only go forward, and the same step sent twice changes nothing.
   - **Phone time:** `at` carries the time from the phone, for steps sent later with no signal (42C), within the last 7 days.
   - **The job:** each step adds a line to the job's history. When the last open visit is done, the job moves to its first "done" status. This is a company setting, on by default, and uses a new `Jobs::complete` method.
7. **Permissions:** `field.visit.dispatch` (plan) and `field.visit.work` (your own visits). Staff can see and move on only their own visits.

## Consequences

- **One schedule:** field visits are on the board, on the technician's calendar and on the job, all in step.
- **Not yet:** the phone screens (my visits, job cards with photos and signatures) come in 42B, and full offline in 42C.
- **Maps:** a map view and ordering by driving distance need a maps connection, which can come later under Integrations.

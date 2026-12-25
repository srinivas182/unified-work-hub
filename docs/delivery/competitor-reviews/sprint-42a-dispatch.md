# Competitor review: Sprint 42A, field visits and the dispatch board

Researched on 25 December 2026, from the leaders' own sites and help pages.

## Jobber

- **What they do:**
  - a drag-and-drop schedule with day, week and month views, colour coding and a map alongside;
  - "Find a time" to fit work in;
  - daily route optimisation from the map;
  - crews told of changes on their phones.
- **Their gap:**
  - the map view and routing are only on higher plans (Connect and Unlimited);
  - priced in dollars per user;
  - no South African leave in the picture.

## ServiceM8

- **What they do:**
  - a dispatch board where jobs are dragged onto a staff member and a time slot;
  - drag a booking's edge to change its length;
  - staff are told at once;
  - busy times from external calendars show on the board;
  - "Business Hours" allocations for jobs without a fixed time.
- **Their gap:**
  - allocation windows are an add-on;
  - leave isn't shown as such;
  - nothing warns about two bookings at once or a long day.

## What we built and why

- **The board:** a row per technician, with drag to plan, drag the edge to change the length, and overlaps shown in lanes rather than hidden.
- **Warnings:** two visits at once, someone on leave (from our own Leave module), and a day over nine hours.
- **Find a time:** the earliest free gap, from now, among people not on leave, used in one click.
- **Still to plan:** visits without a time or a technician, plus missed visits from the last two weeks.
- **Route order:** keeps each area together and allows travel time, with no paid plan.
- **Calendars:** every booked visit goes on the technician's calendar and to their Outlook or Google calendar, and they're told when it's given or moved.

## Gaps we closed in this sprint

- **Overlapping visits** were drawn on top of each other in the first preview. They now sit in lanes.
- **Narrow visits** cut off their time. A visit now shows its time, job and area on separate lines, with the details on hover.
- **Listed twice:** a visit would have shown under both "Visits" and the calendar's "Visits and meetings" on the job page. Only the Visits card shows while Field service is on.

## Planned, not a gap of this sprint

- **42B and 42C:** the technician's phone (my visits, job cards, photos and signatures) and full offline.
- **Maps:** a map view and ordering by driving distance, under Integrations with a maps key.

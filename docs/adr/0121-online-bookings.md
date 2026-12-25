# ADR-0121: Online bookings

- **Status:** Accepted
- **Date:** 2026-12-25
- **Sprint:** 43A

## Context

Sprint 43 adds three everyday modules. The first is online bookings: a client picks a service and a time, and gets a confirmation and a reminder. Leaders (Calendly, Fresha) put reminders on paid plans or charge per new client. The data needed to find a good time is already here: people's calendars (with visits and their own Outlook or Google calendar), leave and jobs.

## Decision

1. **A new optional module, Online bookings** (`app/Modules/Bookings`, off by default).
   - **Tables:** `booking_pages` (one per company), `booking_services`, `bookings`, and `bookings_due`, a no-RLS table of ids and times read by the hourly reminder run.
   - **Permissions:** `bookings.booking.view` (see bookings and book clients in) and `bookings.page.manage` (set up the page).
2. **The page and what can be booked.**
   - **The page:** open or closed; opening times per weekday (Monday to Friday 08:00 to 17:00 and Saturday morning by default); hours' notice; how many days ahead; whether clients choose who they see (first names only); whether a cell number is needed; and a line at the top.
   - **Each service:** length, a gap after it, an optional price, at our place or theirs (which asks for an address), and who does it (or anyone who can be given work).
   - **Opening:** the page can't open until something can be booked.
3. **Open times** come from the page's hours, the notice and how far ahead it takes bookings.
   - **Steps:** 15 minutes for services up to half an hour, 30 minutes otherwise.
   - **Free means:** the person has no booking, nothing on their calendar and no approved leave for the length of the service plus its gap.
   - **Contracts used:** `BusyTimes` (Calendar) returns busy intervals without titles. `AwayDays` (Leave) returns who is away.
   - **Who gets it:** the free person with the least booked that day.
4. **Booking** (`POST /book/{company}`, no account).
   - **Taking the time:** done under a per-company advisory lock, so two people can't take the last time. A taken time returns 409 "That time just went", and the page refreshes the times.
   - **The client:** found or added through `ClientDirectory`. A hidden field that only robots fill in is refused, and booking is rate-limited.
   - **What a booking makes:**
     - a job for the client, owned by the staff member;
     - an entry on their calendar (a meeting, or a site visit when we go to them), through `VisitTime`;
     - a push and email to them;
     - an email to the client from the company's own email connection, through `CompanyMail`.
5. **The client's own link** (`/booking/{token}`, a 48-character token stored as a hash): see the booking, add it to their calendar (an .ics file), move it to another open time (its own time counts as free while moving), or cancel it, up to the start time. Staff are told of changes.
6. **Reminders:** an email the day before, sent by the hourly `bookings:remind` run, once. Moving a booking resets its reminder; cancelling removes it. Nobody runs anything by hand.
7. **The team:**
   - **Bookings:** the next two weeks by day, with who's coming, contact details, notes, "Booked online" or "Booked by us", the job, and Cancel (which emails the client).
   - **Book a client:** uses the same open times without the notice period.
   - **The page link:** a banner says whether the page is open and gives the link to copy.

## Consequences

- **Cost:** a company can take bookings the day it switches the module on. Reminders cost nothing, and there are no per-client fees.
- **Not yet:**
  - deposits and no-show fees, which will come through the payment providers on the Integrations page (`PaymentLinks`);
  - WhatsApp reminders, which need an approved message template.

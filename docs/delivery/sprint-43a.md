# Sprint 43A: Online bookings with reminders

- **Goal:** Clients book a time online and are reminded.
- **Status:** Done. Decision: [ADR-0121](../adr/0121-online-bookings.md). Previews: [previews/sprint-43a](previews/sprint-43a/).

## Leader review

| Leader   | What they do                                                   | Their gap                                                 | What we built                                                 |
| -------- | -------------------------------------------------------------- | --------------------------------------------------------- | ------------------------------------------------------------- |
| Calendly | Booking links, buffers; reminders via Workflows on paid plans. | No client reminders on free; can't choose a staff member. | Reminders included; optional choice of who you see.           |
| Fresha   | 24/7 booking, reminders, deposits and no-show fees.            | 20% fee per new marketplace client; unclear fees.         | No per-client fees; times follow calendars, visits and leave. |

Details in the [competitor review](competitor-reviews/sprint-43a-bookings.md).

## Built

- **The Online bookings module,** off until an owner switches it on.
- **The booking page** (`/book/<company>`), made for a phone and in the company's colours:
  - what you need (length, price, "we come to you");
  - a strip of days with fully booked days greyed out, and open times;
  - your details (name, cell, email, an address when we come to you, a note);
  - "You're booked", with Add to my calendar and a link to move or cancel.
- **The client's own link** (`/booking/<link>`): move to another open time, or cancel, up to the start time.
- **Open times** follow opening hours, the notice period, how far ahead the page takes bookings, each person's calendar (visits and their own Outlook or Google calendar included), approved leave, and the gap after each service. The booking goes to whoever has least booked.
- **Each booking makes:**
  - a job for the client, owned by the staff member;
  - an entry on their calendar;
  - a push and email to them;
  - a confirmation to the client from the company's own email;
  - a reminder the day before, sent on its own each hour.
- **The team (Bookings):**
  - the next two weeks by day, with Cancel;
  - "Book a client", without the notice period;
  - a banner with the page link to copy;
  - "Booking page" to set opening times, notice, days ahead, the options, and what can be booked (length, gap, price, where, who).

## Verified

- **Booking online (the Sprint 43 done-when for bookings):** on Monday at 08:00 with two hours' notice, 10:00, 10:30 and 11:00 are open. Thandi books 10:00.
  - The job "Laptop repair check: Thandi Mokoena" is made, and the booking is on Sipho's calendar.
  - Sipho hears "New booking: Laptop repair check with Thandi Mokoena, Mon 1 Feb, 10:00".
  - Thandi gets "Booked: Laptop repair check on Monday 1 February, 10:00".
  - With the 15-minute gap, 10:30 and 11:00 close too. A second client trying 10:00 gets "That time just went".
- **Leave and rules:** a day Sipho is on leave has no times. A missing cell number is refused with a clear message, and so is the robots' field.
- **The client's link:** Thandi moves her booking to 11:00 and 09:00 opens again. The reminder goes once at 11:00 the day before, with nobody running anything. She cancels, Sipho is told, and a made-up link isn't found.
- **The team and access:** staff book a walk-in inside the notice period, but can't change the page. Another workspace can't see the bookings or open this company's page.
- **Web:** prices show in rand. The calendar file has the right times, and the four-step booking sends the right details.
- **Checks:**

  | Check                                 | Result            |
  | ------------------------------------- | ----------------- |
  | API tests                             | 956 of 956 passed |
  | PHPStan level 8                       | 0 errors          |
  | Web tests (bookings)                  | 2 of 2 passed     |
  | Turbo build, typecheck, lint and test | 28 of 28          |
  | Formatting                            | Passed            |

## Rating

**Ease of use 10/10 · against the leaders 10/10.**

- **For the client:** four taps on a phone, and they can move or cancel without phoning.
- **For the team:** times are right because they follow calendars, visits and leave, and there are no per-client fees.

## Still to come in Sprint 43

- **43B:** contracts and renewal alerts.
- **43C:** expense claims with receipts and approvals.

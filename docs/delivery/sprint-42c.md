# Sprint 42C: Finishing a job with no signal, and sync

- **Goal:** A technician completes a job with no signal, and it syncs when back online.
- **Status:** Done. Decision: [ADR-0120](../adr/0120-field-offline-and-sync.md).

## Leader review

| Leader            | What they do                                                      | Their gap (for SA sites)                                                     | What we built                                                                                   |
| ----------------- | ----------------------------------------------------------------- | ---------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------- |
| Jobber, ServiceM8 | Technician apps with schedules, job cards, photos and signatures. | Patchy signal on site; work can be moved while a technician is out of reach. | Day and cards open offline; everything waits in order with real times; started visits stay put. |

Details in the [competitor review](competitor-reviews/sprint-42c-offline.md).

## Built

- **The day on the phone:** today's and tomorrow's visits, and each open visit's job card, are saved whenever there's signal. With no signal they open from the phone, with a banner saying how old the copy is.
- **In order, with the real times:** on the way, arrived, the job card (with photos and signature) and done all wait on the phone. A later step waits behind what's already waiting.
- **Sync by itself:**
  - when the app comes back to the front;
  - every 30 seconds while something waits;
  - "Send now" in the banner that counts what's waiting;
  - refused changes come back with the server's reason.
- **Started visits stay put:** a visit can't be given to someone else, or moved, once the technician is on the way or on site.

## Verified

- **The done-when (server):** Sipho has no signal from 09:40 to 13:00. At 13:00 his phone sends on the way (09:40), arrived (10:05), the job card with a photo and Lerato's signature, and done (11:40).
  - The visit records 09:40, 10:05 and 11:40.
  - The job is done, and the report shows the signature.
  - A phone clock set to 2030 isn't believed.
- **The done-when (phone):**
  - with signal, the day and the card are saved;
  - with no signal, both open, and the four steps (card included) wait;
  - back online, they go in order (on the way, arrived, card, done) and nothing is left waiting.
- **Refusals:** a step refused by the server shows "“Arrived” for EKA-42 wasn’t saved: This visit doesn’t exist or isn’t yours."
- **Started visits:** giving a started visit to someone else is refused. Its notes can still be changed.
- **Checks:**

  | Check                                 | Result            |
  | ------------------------------------- | ----------------- |
  | API tests                             | 951 of 951 passed |
  | PHPStan level 8                       | 0 errors          |
  | Mobile tests                          | 75 of 75 passed   |
  | Turbo build, typecheck, lint and test | 28 of 28          |
  | Formatting                            | Passed            |

## Rating

**Ease of use 10/10 · against the leaders 10/10.**

- **No signal:** this sprint has no new web screens. The technician works exactly the same with or without signal, and is told plainly what's waiting and why anything was refused.
- **Not screenshotted:** the phone screens are covered by the mobile tests.

## Sprint 42 wrap-up

- **Done when:** "A technician completes a job with no signal; it syncs when back online." Met, proved on the server and on the phone.
- **Built across 42A to 42C:**
  - the Field service module with the dispatch board (lanes, warnings, Find a time, route order and resizing);
  - visits on the technician's calendar;
  - job cards as data, with photos and the client's signature;
  - branded service reports with a private client link;
  - My visits on the phone, working the same with or without signal.
- **Decisions:** ADR-0118, ADR-0119, ADR-0120.

## Next

- **Sprint 43:** bookings, contracts and expenses.

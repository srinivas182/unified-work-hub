# Sprint 41B: Vehicles, their papers and the trip logbook

- **Goal:** Vehicles look after their own papers and services, and trips go into a logbook.
- **Status:** Done. Decision: [ADR-0116](../adr/0116-vehicles-papers-and-trip-logbook.md). Previews: [previews/sprint-41b](previews/sprint-41b/).

## Leader review

| Leader   | What they do                                                 | Their gap                              | What we built                                                       |
| -------- | ------------------------------------------------------------ | -------------------------------------- | ------------------------------------------------------------------- |
| Fleetio  | Renewal reminders (registration, insurance), ~3 weeks ahead. | Reminder only, no job; US paper types. | Disc, roadworthy, insurance built in; renewal job a month out.      |
| Cartrack | GPS logbook, business or private, PDF or Excel for SARS.     | Tracker and subscription per vehicle.  | Logbook with no hardware; odometer filled in; trips drive services. |
| MiX      | Service and licence reminders by SMS, email or push.         | Hardware; alerts, not owned work.      | Jobs with an owner, then reminders until the new date is in.        |

Details in the [competitor review](competitor-reviews/sprint-41b-vehicles.md).

## Built

- **Vehicles:**
  - registration (unique, written in capitals), VIN, year, and the licence disc, roadworthy and insurance dates with the insurer;
  - the vehicle form groups these fields together.
- **Papers:**
  - a card per paper on the vehicle page: on track, runs out in so many days, or ran out, with "Add the date" for a missing one;
  - a renewal job 30 days out, then a reminder a week before and on the day;
  - papers sit with maintenance on the overview and in the Maintenance view.
- **The trip logbook:**
  - "Log a trip": work or private, from, to, why (for SARS), and the odometer at the start (filled in) and end, with the kilometres worked out as you type;
  - the last 30 days on the vehicle page, with work and private kilometres and the work share;
  - a trip that passes the service kilometres makes the service job.
- **Delivery's vans:**
  - an Equipment banner, "You have 2 delivery vans in Delivery", with "Bring them over";
  - Delivery's fleet page then points to Equipment.
- **POPIA:** trips are included in "download my data". On erasure, the places on private trips are removed.

## Verified

- **Papers:** a roadworthy 26 days out gets "Renew Roadworthy: Toyota Hilux" for the driver as soon as the vehicle is added. A week before, the driver and the admin hear "Roadworthy runs out in 7 days: Toyota Hilux (HZ 45 KL GP)". The new date puts it back on track. On 1 March the disc's job is made by itself, and a second run makes no more. A duplicate registration is refused.
- **Trips (the Sprint 41 done-when for vehicles):** a Hilux at 84 200 km with its service at 85 000 km logs a 410 km trip, then a private one. The odometer moves to 84 640 km, and inside the 500 km lead the service job is made with nobody running anything. The same trip sent twice is kept once. An end reading below the start is refused. The logbook shows 410 km for work and 30 km private.
- **Delivery's vans:** "ND 123-456, Isuzu NPR 400" comes over with its driver, disc date and a Service plan for 1 March. Delivery's list empties and shows "moved to Equipment". Running the move again moves nothing.
- **Access:** staff log trips but can't change papers or move vans. Other groups get "not found" and see no rows.
- **Checks:**

  | Check                                 | Result            |
  | ------------------------------------- | ----------------- |
  | API tests                             | 935 of 935 passed |
  | PHPStan level 8                       | 0 errors          |
  | Web tests (assets)                    | 4 of 4 passed     |
  | Turbo build, typecheck, lint and test | 28 of 28          |
  | Formatting                            | Passed            |

## Rating

**Ease of use 10/10 · against the leaders 10/10.**

- **Papers:** the renewal is a job with an owner, not just a notice.
- **Trips:** need no hardware; the odometer is filled in and the kilometres worked out.
- **Phone layout:** checked on a phone, trip rows keep the kilometres and the work or private tag on the right.

## Still to come in Sprint 41

- **41C:** the phone (trips offline, readings, faults, scanning asset labels) and the SARS logbook export; then the Sprint 41 wrap-up.

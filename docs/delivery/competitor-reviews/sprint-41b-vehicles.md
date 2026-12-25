# Competitor review: Sprint 41B, vehicles and trips

Researched on 25 December 2026, from the leaders' own help pages and sites.

## Fleetio

- **What they do:** vehicle renewal reminders for registration, insurance, inspection and emission tests, plus custom types. They notify about 3 weeks before a date and again when it is overdue.
- **Their gap:**
  - a reminder is only a notice, with no job and no owner to chase;
  - the defaults are US paperwork, so SA's licence disc and roadworthy have to be added by hand;
  - it is a separate product with its own users.

## Cartrack (SA)

- **What they do:** a SARS-compliant logbook built from the tracker in the vehicle. Drivers mark each trip business or private, and the logbook downloads as PDF or Excel. Admin reminders, such as licence expiry, can go to the driver by email or SMS.
- **Their gap:**
  - every vehicle needs a tracker installed and a subscription;
  - reminders are notices, not work;
  - the logbook isn't connected to the jobs the trips were for.

## MiX by Powerfleet (SA)

- **What they do:** service and licence renewal reminders, with alerts by SMS, email or push.
- **Their gap:**
  - it needs tracker hardware;
  - it alerts rather than making the renewal into work someone owns.

## What we built and why

- **Papers:** licence disc, roadworthy and insurance are built in. A month before each runs out, a renewal job is made for the driver. The driver and the admins hear a week before and on the day. The new date stops the reminders.
- **The trip logbook:**
  - no hardware: the odometer is filled in, the kilometres are worked out, and each trip is marked work or private with a reason;
  - a trip can be linked to the job it was for;
  - when a trip passes the service kilometres, the service job is made by itself.
- **Delivery's vans:** brought over in one click, with the driver, papers and service date.

## Gaps we closed in this sprint

- **Two lists of vehicles:** before, Delivery's vans and Equipment were kept apart. Now there is one place, and Delivery points to it.
- **Papers on the overview:** papers are counted as overdue or coming due on the Equipment overview, so nothing hides.

## Planned, not a gap of this sprint

- **41C, on the phone:** trips saved offline, and the SARS logbook export.
- **GPS trips:** taking trips from a tracker can come later through Integrations. The trip model already holds what a tracker would send.

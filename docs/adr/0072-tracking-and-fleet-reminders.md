# ADR-0072: Tracking links and fleet reminders

- **Status:** Accepted
- **Date:** 2026-12-24
- **Sprint:** 28B-2

## Context

People receiving a delivery want to know when it will arrive. Leaders (Onfleet, Circuit, Spoke) send SMS with a tracking link, and some charge extra for ETAs. Our customers' customers use WhatsApp. South African fleets must keep licence discs, roadworthy certificates, driving licences and PrDPs up to date. Government advice is to renew a driving licence card four weeks before it expires.

## Decision

1. **Tracking link** (`/t/<token>`, no account, token stored hashed). The dispatcher taps "Send tracking on WhatsApp" on a delivery. The message carries the day, the time window, the link and the receiver's one-time code. The page shows:
   - the stops before theirs, and once the run has started, an estimate based on the driver's pace today (30 minutes a stop until there are two finished stops);
   - "at your door" when the driver arrives;
   - the code;
   - after delivery, the time, who signed and the photo;
   - if it failed, the reason.
     It refreshes every minute. We don't share the driver's live location; stops ahead and the estimate are enough and keep the driver's whereabouts private.
2. **Fleet paperwork** in Deliveries:
   - vehicles: registration, description, usual driver, licence disc, next service, roadworthy;
   - drivers: driving licence, licence code, PrDP.
     The Fleet page marks each date as fine, soon, ran out or not added. Reminders go to owners, admins and supervisors, and to the driver for their own papers:
   - driving licence and PrDP: 42, 28 and 7 days ahead, and on the day;
   - licence disc and roadworthy: 30 and 7 days ahead, and on the day;
   - service: 14 days ahead, and on the day.
     A scheduler table (`delivery_fleet_due`, ids and dates only) works like the lease and key-date reminders.

## Consequences

- Receivers get the tracking link and their code on WhatsApp from the dispatcher's phone in one tap. Sending it automatically at dispatch time waits for approved WhatsApp templates (Meta).
- Services are tracked by date. Kilometre-based service reminders need odometer readings, which can come from a telematics connection later.

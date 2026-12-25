# ADR-0120: Finishing a job with no signal, and sync

- **Status:** Accepted
- **Date:** 2026-12-25
- **Sprint:** 42C

## Context

Sprint 42's done-when is that a technician completes a job with no signal and it syncs when back online. ADR-0027 made jobs readable offline, and other modules added outbox items: stop proof, inspections, site logs, parts and trips. In 42B, visit steps and job cards joined the outbox. Two gaps remained:

- with no signal the day itself didn't open, and nor did the job card;
- nothing sent waiting changes unless the person went back to the home screen.

There was also a race: a dispatcher could give a started visit to someone else while the first technician had no signal.

## Decision

1. **The day is kept on the phone.**
   - **With signal:** opening My visits saves today's and tomorrow's visits, plus the job card of each open visit (up to 20), in the phone's storage.
   - **With no signal:** the visits and cards open from that copy, with a banner: "No signal. Showing your visits as of 07:12; everything you do is kept and sent later."
   - **Signing out:** clears them, like the rest of the offline data.
2. **Everything done on site waits in order.** Steps and the job card go into the outbox with the time they happened and the phone's own id. Anything new for a visit waits behind what's already waiting for it, even once there's signal. So the server always sees on the way, arrived, the card, then done.
3. **Sync is automatic.** A hook in the tab layout sends the outbox:
   - when the app comes back to the front;
   - every 30 seconds while something waits;
   - on "Send now" in the banner that says how many changes wait.
     A change the server refuses is dropped and reported with the server's reason, such as "Arrived" for EKA-42 wasn't saved: This visit doesn't exist or isn't yours. One bad change never blocks the rest.
4. **The server keeps the real times.**
   - **Times:** steps use the phone's `at` when it's within the last 7 days and not more than 5 minutes ahead, otherwise the time they arrive.
   - **Repeats:** a step sent twice, or a card with the same id, changes nothing.
   - **The job:** it closes when the last visit is done, whenever that arrives.
5. **No moving a started visit.** Once the technician is on the way or on site, the visit's technician and time can't be changed: "The technician has started this visit. Book another visit instead." Notes can still be changed.

## Consequences

- **The done-when is met:** a technician can open the day, travel, arrive, fill in the card with photos and the client's signature, and finish, all with no signal. When the phone is back online, everything arrives in order with the real times, and the job closes.
- **Storage:** photos stay on the phone until sent. The outbox holds at most what was done since the last signal.

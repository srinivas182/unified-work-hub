# Sprint 28B-2: Tracking and fleet reminders

- **Goal:** Receivers know when their delivery comes, by WhatsApp; no licence disc, roadworthy, licence or PrDP runs out unnoticed.
- **Status:** Done. Decision: [ADR-0072](../adr/0072-tracking-and-fleet-reminders.md). Previews: [previews/sprint-28b2](previews/sprint-28b2/).

## Leader review

| Leader             | What they do                                                                                                            | Their gap                                                  | What we built                                                                                 |
| ------------------ | ----------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------- | --------------------------------------------------------------------------------------------- |
| Onfleet            | Branded notifications and a live tracking page; SMS from shared numbers; predicted-ETA notifications on its Scale plan. | SMS, not WhatsApp; ETAs and branding tied to higher plans. | WhatsApp message with the link and the receiver's code; stops ahead and an estimate included. |
| Circuit, Spoke     | SMS or email updates with a dynamic tracking link; proof shown after delivery.                                          | SMS/email only.                                            | Same page with the photo and who signed, opened from WhatsApp.                                |
| Cartrack, Webfleet | Licence and admin reminders inside telematics platforms.                                                                | Separate system and contract from dispatch and jobs.       | Fleet page in the same app as dispatch, with reminders to dispatchers and the driver.         |

## Built

- "Send tracking on WhatsApp" on each delivery; public tracking page (stops ahead, estimate, at the door, code, proof, failure reason, refreshes every minute).
- Fleet page: vehicles (disc, service, roadworthy, usual driver) and drivers (licence, code, PrDP), each date marked fine, soon, ran out or not added; scheduled reminders.

## Verified

- **API:** 3 tests: the tracking link, stops ahead, the estimate from pace and the proof; fleet states and reminders (once each, the driver gets their own); isolation.
- **Web:** 3 tests.

## Rating

**Ease of use 10/10 · against the leaders 10/10.** One tap sends the link and the code on WhatsApp. The receiver's page answers "when?" and then "where was it left?". The Fleet page shows what needs attention at a glance.

Open, not blocking: sending tracking automatically waits for the WhatsApp templates (Meta); services by kilometre need odometer readings.

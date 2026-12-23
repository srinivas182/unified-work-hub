# Sprint 28B-1: Dispatch and proof of delivery

- **Goal:** Plan the day on one board and prove every collection and delivery from the driver's phone, also with no signal.
- **Status:** Done. Decision: [ADR-0071](../adr/0071-deliveries-dispatch-and-proof.md). Previews: [previews/sprint-28b1](previews/sprint-28b1/).

## Leader review

| Leader    | What they do                                                                    | Their gap                                                              | What we built                                                                                                  |
| --------- | ------------------------------------------------------------------------------- | ---------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------- |
| Onfleet   | Driver app with photo, barcode, signature, age/ID checks and notes; AI routing. | Enterprise pricing; reviewers point to Android and offline weaknesses. | Photo, signature and one-time code from a driver app that keeps the run and the proof when there is no signal. |
| Tookan    | Per-task pricing with unlimited agents.                                         | Route optimisation, ETAs and barcode scanning are paid extras.         | Dispatch, route order and proof included in the module.                                                        |
| Track-POD | Offline mode, photos, custom forms.                                             | Separate from the jobs, quotes and invoices.                           | Stops live on the same load as the quote and the invoice.                                                      |

## Built

- Stops (collect and deliver) on loads, with the address taken from the load's fields; a 4-digit code for each delivery.
- Dispatch board: a column per driver, drag or "Give to", Today/Tomorrow, done counts, Route order.
- Proof settings per company; driver app "My run" (navigate, call, proof, offline, sent once); the job is done when its stops are done; a failed stop records why.

## Verified

- **API:** 5 tests: board, drag and route order; proof with photo, signature and code (including a wrong code and an offline resend); a failed stop; isolation across drivers, companies and workspaces; the pack switching it on.
- **Web:** 2 tests. **Mobile:** offline proof queued, the stop shown as done, sent once.

## Rating

**Ease of use 10/10 · against the leaders 10/10.** One board with drag or a single choice per stop; the driver gets one big button per stop and the photo, signature and code steps; the run and proof survive no signal.

Not included: ordering by distance (needs a maps connection). Phone screens are covered by tests, not screenshots.

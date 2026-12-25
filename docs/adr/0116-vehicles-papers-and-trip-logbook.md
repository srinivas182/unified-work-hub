# ADR-0116: Vehicles, their papers and the trip logbook

- **Status:** Accepted
- **Date:** 2026-12-25
- **Sprint:** 41B

## Context

Sprint 41A added equipment with planned maintenance by date or meter. Vehicles need more than a service plan. A South African vehicle runs on three dated papers: the licence disc, the roadworthy and the insurance. A business also needs a trip logbook, because SARS wants one behind any travel claim. Delivery (Sprint 23) already keeps a short list of vans with disc and service reminders. Two lists of vehicles would drift apart.

Leaders split this up. Fleetio sends a renewal reminder but makes no job. Cartrack and MiX build the logbook from a tracker in the vehicle, which means hardware and a subscription per vehicle.

## Decision

1. **Vehicle fields on `assets`:** registration (unique per company, written in capitals), VIN, year, licence disc, roadworthy and insurance dates, and the insurer. `papers_done` keeps what has already been sent, so nothing goes out twice.
2. **Papers make a job, then remind.**
   - **The job:** 30 days before a paper runs out, a job "Renew Licence disc: Toyota Hilux" is made through Work's `Jobs::createFromSource`. It goes to whoever has the vehicle. Only one job is made per expiry date.
   - **Reminders:** the driver and the company owners and admins hear by email and push a week before and on the day. Putting the new date on the vehicle stops the reminders, and the next round starts from the new date.
   - **No manual runs:** papers share the 06:50 `assets:due` run and the `assets_due` table with maintenance plans.
3. **The trip logbook (`asset_trips`):** date, driver, from, to, work or private, reason, odometer at the start and end, an optional job, and a `client_ref` so a phone that sends the same trip twice still makes one trip.
   - **Start reading:** defaults to the vehicle's odometer.
   - **Checks:** the end reading must be above the start, and a single trip of more than 3 000 km is refused as a likely typing error.
   - **Kilometre plans:** a trip that ends past the odometer saves a reading. Services by kilometre then make their own job, as in ADR-0115.
4. **Delivery's vans move into Equipment once.**
   - **The contract:** Delivery publishes `DeliveryVans` (`toMove`, `moved`). Assets never reads Delivery's tables.
   - **What moves:** each van becomes a vehicle with its driver, disc and roadworthy dates, and a Service plan if it had a service date.
   - **After the move:** Delivery archives the van and stops its reminders, and the fleet page points to Equipment.
   - **Repeats:** running the move again changes nothing.
5. **Permissions:** existing ones only. Logging a trip needs `assets.fault.report`, which staff have. Papers and the move need `assets.asset.manage`.

## Consequences

- **One list of vehicles:** papers, services and trips are kept in one place. The dashboard counts papers as due or overdue like maintenance.
- **No GPS:** trips are typed in, not tracked. The phone in 41C makes this quick: the odometer is filled in and trips are saved offline. Taking trips from a tracker can be added later under Integrations, without changing this model.
- **POPIA:** where someone drove is personal information. It is shown only to people who can see the company's equipment. It is included in "download my data". On erasure, the places on private trips are removed. Business trips are kept for five years for SARS.

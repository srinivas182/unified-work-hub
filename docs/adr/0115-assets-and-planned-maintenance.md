# ADR-0115: Assets and planned maintenance

- **Status:** Accepted
- **Date:** 2026-12-25
- **Sprint:** 41A

## Context

Sprint 41's goal is to look after equipment and vehicles. The Devices module (ADR-0073) is for clients' devices. The Delivery module keeps a light list of delivery vans with paper reminders. Nothing covers the company's own equipment or planned maintenance by usage. Leaders sell this as a separate CMMS, priced per user.

## Decision

1. **An Assets module** (`app/Modules/Assets`) with three tables, each with `group_id`, `company_id`, a global scope and row-level security:
   - `assets`: tag A-0001 and up, name, kind (equipment, vehicle, tool or IT), make, model, serial, where it's kept, who has it, status (in use, in for repair, spare or retired), cost, warranty, and an optional meter in km or hours with its reading;
   - `asset_plans`: maintenance plans;
   - `asset_events`: the history.
2. **Plans are by date, by meter, or both**, whichever comes first.
   - **Next due:** worked out from the last time it was done, or from today and the current reading if it hasn't been done.
   - **Lead time:** a plan comes due inside its lead window, 14 days by default. Meter plans default to about a fifteenth of their interval, so a 15 000 km service is flagged 1 000 km early.
3. **The job makes itself, once per round.**
   - **When:** the plan comes due and nobody has opened a job for this round.
   - **The job:** made through Work's published `Jobs::createFromSource`, with source "assets". The title is "Service: Generator 6.5 kVA"; the description holds the due date or reading, where the asset is kept, and the checklist; the owner is the plan's owner, else whoever has the asset.
   - **Once per round:** `made_for` holds the round, so saving a plan or running the morning check again doesn't make a second job.
4. **Closing the job closes the round.**
   - **Done:** Assets listens for `JobClosed`. A done job records the service at today's date and reading, then works out the next one.
   - **Cancelled:** the plan stays due but isn't remade by itself. "Make the job now" makes one when someone decides to.
   - **Without a job:** "Mark done" records a service with its date, reading and cost.
5. **When plans are checked:**
   - **Date plans:** each morning. The scheduler runs `assets:due` (06:50 SAST), which queues one job per workspace that has something due. Nobody runs it by hand, and the `assets_due` bookkeeping table holds ids and dates only, like `devices_due`.
   - **Meter plans:** the moment a reading is saved. Readings can't go backwards.
6. **Faults and history:**
   - staff report faults, with an optional repair job, and add readings;
   - repairs, inspections and services are recorded with their cost;
   - status and hand-overs are logged automatically.
7. **Permissions:**

   | Permission                  | Allows                                          | Default roles          |
   | --------------------------- | ----------------------------------------------- | ---------------------- |
   | `assets.asset.view`         | See assets                                      | Staff                  |
   | `assets.fault.report`       | Report faults, add readings and (41B) log trips | Staff                  |
   | `assets.asset.manage`       | Add and change assets                           | Admins                 |
   | `assets.maintenance.manage` | Plans, services and repairs                     | Admins and supervisors |

## Consequences

- **Vehicles (41B)** are assets of kind `vehicle`, with licence, roadworthy and insurance dates and a trip logbook that updates the odometer. That makes the meter plans fire with no extra step.
- **Delivery's van list** moves into Assets in 41B. Its driver papers stay in Delivery.
- **Costs:** asset costs (repairs, services) are recorded for history. Posting them to the books stays with supplier invoices, as today.

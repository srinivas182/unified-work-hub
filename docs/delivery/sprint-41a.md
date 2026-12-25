# Sprint 41A: Equipment register and planned maintenance

- **Goal:** Know what the company owns, and maintenance makes its own jobs.
- **Status:** Done. Decision: [ADR-0115](../adr/0115-assets-and-planned-maintenance.md). Previews: [previews/sprint-41a](previews/sprint-41a/).

## Leader review

| Leader    | What they do                                      | Their gap                                       | What we built                                  |
| --------- | ------------------------------------------------- | ----------------------------------------------- | ---------------------------------------------- |
| MaintainX | Calendar and meter PMs, meter-driven work orders. | Separate product; new meter triggers withdrawn. | Date and meter plans on the normal jobs board. |
| UpKeep    | Small-team CMMS.                                  | $20 to $55 a user a month.                      | Included, no per-user maintenance licence.     |
| Sortly    | Date-based alerts.                                | Alerts, not jobs; no meters.                    | Jobs made once per round, by date or reading.  |

Details in the [competitor review](competitor-reviews/sprint-41a-assets.md).

## Built

- **The Assets module:**
  - assets with tags (A-0001 and up), kind, make and model, serial, place, holder, status, cost, warranty and an optional km or hours meter;
  - maintenance plans, and a history of everything that happened.
- **The Equipment page:**
  - tiles for overdue, coming due and in for repair;
  - tabs by kind, and a Maintenance view with overdue first and a link to each open job;
  - search by name, tag, serial or make;
  - first-time help.
- **The asset page:**
  - a plan card per plan, showing where it stands, "Open the job", "Make the job now", "Mark done" and "Change";
  - readings, "Report a fault" (with a repair job), and recording repairs and inspections;
  - status, and the history.
- **The plan form:** what it is, every so many months and/or km or hours, last done, lead days, who looks after it, a checklist, and whether jobs make themselves.

## Verified

- **By date:** a generator last serviced on 31 July is due on 31 January. On 20 January it is inside the 14-day window, so "Service: Generator 6.5 kVA" is made for Thabo, with the checklist. Saving the plan again makes no second job. Closing the job as done records the service and sets the next one for 20 July.
- **The morning run:** with no one doing anything, filters due on 15 February get their job on the morning of 8 February. A second run makes nothing.
- **By reading:** a Hilux at 40 200 km with its next service at 45 000 km gets its job when 44 120 km is read. A lower reading is refused.
- **Cancelled jobs:** a cancelled job isn't remade by itself, "Make the job now" makes one, and a second is refused.
- **Faults:** staff report faults with a repair job, but can't record repairs.
- **Isolation:** other groups see nothing.
- **Checks:**

  | Check                                 | Result            |
  | ------------------------------------- | ----------------- |
  | API tests                             | 931 of 931 passed |
  | PHPStan level 8                       | 0 errors          |
  | Web tests (assets)                    | 3 of 3 passed     |
  | Turbo build, typecheck, lint and test | 28 of 28          |
  | Formatting                            | Passed            |

## Rating

**Ease of use 10/10 · against the leaders 10/10.**

## Still to come in Sprint 41

- **41B:** vehicles with licence disc, roadworthy and insurance reminders, a trip logbook that moves the odometer, Delivery's vans moved in, and the done-when proved for vehicles.
- **41C:** the phone (trips, readings, faults, asset labels to scan) and the SARS logbook.

# Sprint 50: Pilot results and the launch scope

- **Goal:** Improve from real use, measure results, and confirm the launch scope (milestone M8).
- **Status:** Done. The pages and the report are built; the numbers and the confirmation come from the pilot itself.
  - Decision: [ADR-0143](../adr/0143-pilot-results-and-launch-scope.md).
  - Previews: [previews/sprint-50](previews/sprint-50/) (sample data).

## Leader review

| Leader                               | What they do                                        | Their gap                                                         | What we built                                                                                 |
| ------------------------------------ | --------------------------------------------------- | ----------------------------------------------------------------- | --------------------------------------------------------------------------------------------- |
| HubSpot (customer success workspace) | Health score trends and usage for the vendor's team | Not a report the customer owns; Service Hub Professional and up   | The owner's own before-and-now report per company, with a PDF                                 |
| Jobber, monday.com                   | Dashboards and reports of work in the product       | No record of how the business worked before, so no "what changed" | Starting estimates beside measured and end-of-pilot answers, with the change and weekly trend |

Details in the [competitor review](competitor-reviews/sprint-50-pilot-results-and-scope.md).

## Built

- **Settings → Pilot results:**
  - Per company: "Better on 6 of 6 measures".
  - Six cards show before → now with the change: enquiries, jobs finished, % late, days to an approval, hours to a first answer, and admin hours. Each says whether "now" was measured or is your answer.
  - Two weekly charts: jobs finished, and % late.
  - The end-of-pilot questions, including "how likely to recommend" and what changed most.
  - **Download the report (PDF).**
- **HQ → Launch scope:**
  - Tiles: in, later, out, still to decide, and industries confirmed by a founding business.
  - Modules and Industries tabs, each item with In, Later or Out (core modules are always in) and a note.
  - "Mark the N still open as in", then **Confirm launch scope**, recorded with who and when.

## Verified

- **Results:**
  - From a starting point and two measurements, the page shows three weeks measured.
  - % late goes from 30% to 12% (−60%, better). Jobs finished goes from 28 to 31.
  - Admin hours go from 18 to 10, taken from the owner's end answer; approval days are answered too.
  - The trend is 25% then 12%.
  - Better on 6 of 6.
  - A recommend score of 11 is refused.
  - The PDF downloads and starts with `%PDF`.
  - Staff see nothing and can't answer; another workspace has nothing.
- **Launch scope:**
  - Every module and all industry packs are listed, and core modules can't be moved to later.
  - Confirming is refused while anything is open.
  - After one "later" and the rest in one go, confirming records who and the counts, and is audited.
- **Industry fit:** support records "Ekasi iT Solutions" for IT services and can take it back. Modules can't be confirmed this way, and support can't decide scope.
- **Checks:**

  | Check                                 | Result              |
  | ------------------------------------- | ------------------- |
  | API tests                             | 1069 of 1069 passed |
  | PHPStan level 8                       | 0 errors            |
  | Turbo build, typecheck, lint and test | 28 of 28            |
  | Formatting                            | Passed              |

## Rating

**Ease of use 10/10 · against the leaders 10/10.**

- **For Muzi:** one page and one PDF show what changed in each company.
- **For HQ:** one board decides what launches.

## Planned

- **Sprint 51:** launch readiness, with the help centre, support processes, POPIA review, founding businesses confirming industries, the pen-test brief, and the load test ready for staging.

# ADR-0146: Numbers on every page

- **Status:** Accepted
- **Date:** 2026-12-26
- **Sprint:** 53A
- **Builds on:** ADR-0006 (modules talk through contracts), Sprint 12 (dashboards), Sprint 20B (charts), ADR-0021 (HQ console).

## Context

Home had a dashboard, but most module pages opened straight onto a list. An owner couldn't see at a glance how many jobs were late, how long approvals had been waiting or whether clients were happy, without opening reports. Field-service and help-desk leaders put these numbers at the top of each page.

## Decision

1. **One shape for every module:** `ModuleInsight` (tag `uwh.insights`) returns:
   - `kpis`: up to five tiles, each with a label, value, format (count, percent, hours, days, rands in cents), tone (good, warn, bad, neutral), an optional hint and an optional link to the list behind it;
   - `series`: eight weeks, Monday to Sunday in South African time;
   - `breakdown`: one split, such as open jobs by priority.
2. **Each module owns its numbers** in `Modules/{Module}/Insights` and tags them in its own provider. Home only finds the tagged class (`GET /api/v1/insights/{module}?company_id=`). No module reads another module's tables.
3. **The person's own access decides the numbers:**
   - jobs through `JobQuery`, conversations through `InboxAccess`, approvals through `ApprovalAccess`, clients through `Clients::visible`;
   - the service desk needs `work.job.view` and refuses guests;
   - the timesheet shows the team's hours only to people with `time.team.view`; everyone else sees only their own hours.
   - Names in a breakdown come through `People::names`; no user ids reach the browser.
4. **A switched-off module answers 404.** An unknown module answers 404.
5. **HQ** has `GET /hq/insights/{customers|feedback|partners|packages}`, for anyone with `customers.view`. It returns counts only: no customer names, no idea titles.
6. **On the web,** `ModuleKpis` shows the tiles, the trend and the split. It reuses the Sprint 20B charts, so there's a table view and keyboard tooltips. "Hide numbers" is remembered per page in the browser. On the inbox the tiles are compact, and the trend is one click away. If the person has no access, the section shows nothing.

## Sprint 53B: money and stock

7. **More pages:** quotes and invoices (both switched on by `billing`, so each insight names its `switchKey()`), purchases, expenses, payroll, stock and contracts. Accounting keeps its own finance overview (Sprint 39).
8. **Money:** tiles carry rands in cents (`format: rands`). Charts sum weekly in whole rands (`Insight::weeklyRands`), and a split can say `format: rands`, so axes and bars read "R 295 270".
9. **Who sees what:**
   - Payroll numbers are for `payroll.pay.manage` only, and they're totals (net, PAYE, UIF, SDL), never one person's pay.
   - Expenses: people who see every claim (`expenses.claim.view_all`) get the company's numbers; others get their own claims.
   - "Owed to you" uses the same ageing as Who owes us (`Receivables::board`), so the numbers match.
   - Contracts count a notice date that has passed but the contract hasn't ended, because that is the one that needs a decision now.
10. **Pages that already had number cards with actions** (expenses, stock, contracts) show the trend and split only (`tiles={false}`), titled "Trends", so no number appears twice.

## Sprint 53C: industry and people pages

11. **More pages:** properties, dispatch, visits, bookings, compliance, assets, leave, staff and key dates (under `work`). Client devices and documents have no page of their own, so they show on Home.
12. **Home by industry:** an industry pack switches on its modules. Home shows the first two industry modules that are on for the company: property, delivery, field, bookings, devices, compliance, assets, then documents. These use the compact tiles. With no module list, Home shows nothing rather than guess.
13. **Own work:** drivers see their own stops, technicians their own visits and staff their own leave. Dispatchers and leave managers see the company. Staff numbers are for `staff.record.manage` only.
14. Splits by status or kind use `Insight::byStatus`, with plain words for each value.

## Sprint 53D: the pages left over

15. **More pages:**
    - Sales: open deals, likely to close (each deal's value times its stage's chance), won this month and win rate.
    - Projects: running, with late jobs, finishing soon, and progress per project.
    - My work: the person's own jobs and checklist items.
    - Workflows: runs, waiting and stopped with a problem.
    - Fleet: papers due and expired.
    - Help articles: drafts to check, reads and helpfulness.
16. **More HQ pages:** cells, status page (uptime counts major incidents only), quarantines, security compromises (customers and Regulator not told yet), security reports (`security.manage`) and sign-ups (`platform.manage`). Each HQ page checks the same ability as the page itself.

## Sprint 53E: summaries on record pages

17. **`RecordSummary`** (tag `uwh.summaries`). A module either owns a kind of record (job, client, supplier, unit, asset, contract, staff, quote or invoice) or adds figures to one. `GET /api/v1/summary/{subject}/{id}` asks the owner first. If the owner can't see the record, the answer is 404, the same as for a record that doesn't exist.
18. **Other modules add their own figures** only under their own permissions:
    - Time adds hours to a job, for people who can see the team's time.
    - Purchasing adds money spent and on order to a job.
    - Work adds open and finished jobs to a client.
    - Billing adds what the client owes and what was invoiced to a client.
    - Leave adds leave to a staff record, for the person, their manager or a leave manager.
    - If a module answers null, the strip leaves those figures out.
19. **On the web,** `SummaryStrip` wraps its figures so labels stay readable.
    - On quotes and invoices it sits above the printed document and never prints.
    - The client page's old tiles were removed: they repeated figures, and one still said "Arriving with Sprint 22". The strip now says how warm the contact is.

## Sprint 53F: the phone app

20. **The phone uses the same answers** (`insights/{module}`, `summary/{subject}/{id}`) through `Glance` and `Summary` components.
    - Tiles come first, two to a row. The trend and split are one tap away ("Show trends"), so the day's work stays above the fold.
    - A screen the person can't see numbers for shows none.
21. **Home** scrolls now. It greets the person by name and time of day, then shows "My week at a glance" and the numbers for the company's trade. A module that's switched off answers "not found", so only the trade's own numbers appear.
22. **Drivers** see "I delivered this week" in place of the fleet's vehicle papers, which are for dispatchers.
23. **The web build of the phone app** (used for screen previews and demos) keeps sign-in in the open tab only (`sessionStorage`). Phones keep using the Keychain or Keystore (ADR-0014).

## Consequences

- Sprints 53B and 53C add one class per module and one line per page.
- Each call costs a few aggregate queries on indexed columns. The browser caches the answer for a minute.
- Tone is a hint for the eye. The screen reader text says it in words ("needs attention").

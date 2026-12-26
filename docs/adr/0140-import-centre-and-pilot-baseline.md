# ADR-0140: Import centre and the pilot's starting point

- **Status:** Accepted
- **Date:** 2026-12-26
- **Sprint:** 48B
- **Builds on:** ADR-0139 (workspace stage and hosting safeguards); ADR-0033 (client import, Sprint 18); ADR-0016 (invitations).

## Context

Sprint 48's done-when is "all three companies set up in production, data imported, staff invited, baseline recorded". Clients could already be imported from CSV. Staff were invited one by one, or by pasting up to 100 addresses that all got the same company and role. Open jobs couldn't be imported at all. Nothing recorded how the companies worked before the pilot, so Sprint 50 would have had nothing to compare against.

## Decision

1. **Settings → Bring your data in**, one page with three steps: staff, clients and open jobs.
   - Each step takes a CSV (from Excel or Google Sheets) and offers a template.
   - The first pass checks every row and says, in plain words, what each row will do or what to fix. The second pass adds only the good rows, each on its own.
   - Headings are matched by name, with common alternatives such as "cell", "mobile" or "technician". Headings that aren't used are listed, so a column is never dropped silently.
   - **Staff** (`POST /invitations/import`): one invitation per row. The company and role come from the row or from defaults. Only company-level roles can be given this way, and the inviter must be allowed to invite to that company. The role check is the same as for single invitations.
   - **Open jobs** (`POST /jobs/import`):
     - Each row brings its title, details, client, person, status, priority, due date, job type and old reference.
     - A client with an email or cell is matched, or added. Without one, the client's name goes in the details.
     - The person is matched by full name or first name among those who can be given jobs. Finished or cancelled rows stay behind.
     - Importing needs the right to create jobs and to give jobs to people.
   - **Clients:** the existing import, now behind the same gate.
2. **Real lists wait for the safeguards.** All three imports answer 409 `real-data-not-yet` while the workspace's stage is `setup`. The page says why and what to do meanwhile. `/me` now carries the workspace's stage.
3. **Settings → Starting point** (`setup_baselines`, company-scoped with row-level security).
   - **Before:** the owner's own estimates per company:
     - enquiries a week, jobs finished a week, % late, hours to a first answer, days to an approval, admin hours a week;
     - where work is tracked today, and what gets in the way most.
   - **Measured:** "Measure now" stores counts from published contracts:
     - jobs open, overdue, new and finished this week (Work);
     - % late against time targets (Targets);
     - messages waiting over a day (Inbox);
     - approvals waiting, and the oldest wait (Approvals).
   - The page shows the latest measurement as tiles, and the estimate beside the measurement for the questions the app can measure.
   - Counts and estimates only: no names or messages. Each save is audited.

## Consequences

- Go-live day is three uploads and a check, not retyping.
- Sprint 50 compares the owner's starting estimates with the weekly measurements, and asks the admin-hours question again at the end.
- Measurements follow the measuring person's visibility (owners see their whole company). They are taken on request, not on a timer, because the counts depend on who is looking.

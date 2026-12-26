# Sprint 48B: Bring your data in, staff invites and the starting point

- **Goal:** Real data imported, staff invited and a baseline recorded, so Sprint 48's done-when can be met on go-live day.
- **Status:** Done. **Sprint 48's build work is complete**; what's left is running it with real files once the safeguards are confirmed.
  - Decision: [ADR-0140](../adr/0140-import-centre-and-pilot-baseline.md).
  - Previews: [previews/sprint-48b](previews/sprint-48b/) (sample data).

## Leader review

| Leader     | What they do                                                                             | Their gap                                                                                   | What we built                                                                                               |
| ---------- | ---------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------- |
| Jobber     | CSV imports of clients, jobs, quotes and invoices, with sample files and heading mapping | Each import is on its own page; quote imports only create new quotes, without custom fields | One go-live page for staff, clients and open jobs; every row checked in plain words; unused headings listed |
| monday.com | Excel or CSV into a board, with suggested column types and duplicate skipping            | Boards, not staff and invitations; up to 50 columns                                         | Staff come in as invitations with company and role, and jobs keep their client, person and due date         |
| Both       | —                                                                                        | Nothing records how the business worked before                                              | Starting point: the owner's estimates beside what the app measures                                          |

Details in the [competitor review](competitor-reviews/sprint-48b-import-and-baseline.md).

## Built

- **Settings → Bring your data in** has three steps: Staff, Clients and Open jobs.
  - Each step has a template. Check the file to see every row as ready (green) or what to fix (red), with a bar showing how many are ready. Then "Import N rows, skip the rest".
  - **Staff:** email or cell, company and role per row, or defaults for everyone. WhatsApp invitations for cell numbers. Only company-level roles.
  - **Open jobs:** title, details, client and contact, person, status, priority, due date, type and old reference.
    - A known client is matched and a new one is added.
    - The person is matched by name.
    - Finished jobs stay behind, and the old reference is kept in the details.
  - Headings that weren't used are listed, so a column is never dropped silently.
  - While the workspace is still at set-up, the page explains why real lists wait for the hosting safeguards, and all three imports refuse.
- **Settings → Starting point:**
  - **Per company, the owner's estimates:** enquiries, jobs finished, % late, hours to a first answer, days to an approval, admin hours, the tools used today, and what gets in the way most.
  - **"Measure now"** records open, overdue, new and finished jobs, % late, messages waiting over a day, and approvals waiting.
  - **Estimate beside measurement:** tiles plus "your estimate before" next to "measured now" for each question the app can measure.

## Verified

- **The gate:** at set-up, staff, client and job imports are refused and nothing is stored.
- **Staff:**
  - Six rows checked: two ready, plus no contact, a duplicate, an unknown company and an unknown role (the message lists the real roles).
  - Saving invites the two (email and WhatsApp) and is audited.
  - A company owner can't invite to another company.
- **Jobs:**
  - Seven rows: two ready, plus a finished job, no title, an unknown person, a bad date and a bad priority. An extra "Site manager" column is reported as unused.
  - Saving adds the two with the right person, status, priority, due date (17:00 South African time), client and old reference.
  - A client without contact details goes in the details.
  - Staff can't import, and another workspace's company is refused.
- **Starting point:**
  - Values out of range are refused, and tools outside the list are dropped.
  - "Measure now" counts the job just made.
  - Staff see and record nothing; another workspace sees none of it.
- **Checks:**

  | Check                                 | Result              |
  | ------------------------------------- | ------------------- |
  | API tests                             | 1059 of 1059 passed |
  | PHPStan level 8                       | 0 errors            |
  | Turbo build, typecheck, lint and test | 28 of 28            |
  | Formatting                            | Passed              |

## Rating

**Ease of use 10/10 · against the leaders 10/10.**

- **For owners:** go-live day is three files and a check, with plain words for every problem row.
- **For the pilot:** a starting point people can see and compare later.

## Planned

- **Run the imports with your three companies' files** once HQ confirms the safeguards (Sprint 49 go-live).
- **Each owner enters their starting point** and measures on go-live day, then weekly.

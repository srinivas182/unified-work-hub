# Sprint 53A: Numbers on every page (part 1)

- **Goal:** The main pages open with the numbers that matter and a chart, starting with daily work and HQ.
- **Status:** Done. 53B (money and stock) and 53C (industry pages and Home) are next.
  - Decision: [ADR-0146](../adr/0146-numbers-on-every-page.md).
  - Previews: [previews/sprint-53a](previews/sprint-53a/) (sample data).

## Leader review

| Leader    | What they do                                                               | Their gap                                                      | What we built                                                      |
| --------- | -------------------------------------------------------------------------- | -------------------------------------------------------------- | ------------------------------------------------------------------ |
| Jobber    | Insights dashboard (leads, revenue, jobs), key numbers on the jobs list    | Numbers on a separate tab; no inbox, approvals or time numbers | Numbers at the top of seven pages, each tile linking to its list   |
| Zoho Desk | Overview dashboard: ticket stats, traffic, happiness; HQ view for managers | Dashboards live in Analytics, away from the tickets; desk only | The desk's happiness, tickets and channels on the desk page itself |

Details in the [competitor review](competitor-reviews/sprint-53a-numbers-on-every-page.md).

## Built

- **At a glance,** at the top of:
  - **Jobs:** open, overdue, due today, nobody on it, finished this week; jobs finished each week; open jobs by priority.
  - **Inbox:** open, nobody on it, waiting over a day, new this week; by channel. Compact, with "Show trends".
  - **Approvals:** waiting for you, waiting in all, longest wait, approved this month; decisions each week; waiting by kind.
  - **Clients:** clients, new this month, in touch lately, quiet for three months; clients by company.
  - **Service desk:** new tickets, clients happy over 30 days, help articles; how tickets came in.
  - **Timesheet:** hours this week and month, billable share, clocks running; hours by person for managers.
- **HQ:** customers (with trials ending and paused), ideas and issues, packages (monthly revenue), partners (referral to paying).
- Tiles link to the list behind them. Colour is backed by words for screen readers. "Hide numbers" is remembered.

## Verified

- **Numbers:** open, overdue and unassigned jobs and the priority split are right, for all companies and for one.
- **Every module answers** with tiles and eight weeks.
- **Access:**
  - Staff see only their own hours; the owner sees the team's, with names, never ids.
  - Another workspace's jobs never count, even when its company id is passed.
  - A guest can't see desk or time numbers, and gets zero jobs.
  - Unknown and switched-off modules answer "not found".
- **HQ:** counts match; no idea titles, customer or business names in the answer; a sign-in is needed.
- **Web:** tiles, tone in words, trend and split; one company is passed through; hiding is remembered; no access shows nothing; money from cents.
- **Checks:**

  | Check                                 | Result              |
  | ------------------------------------- | ------------------- |
  | API tests                             | 1090 of 1090 passed |
  | PHPStan level 8                       | 0 errors            |
  | Turbo build, typecheck, lint and test | 28 of 28            |
  | Formatting                            | Passed              |

## Rating

**Ease of use 10/10 · against the leaders 10/10.**

- **For an owner or manager:** the page answers "what needs me?" before they scroll.
- **For staff:** their own hours and their own approvals, nothing that isn't theirs.

## Planned

- **53B:** quotes, invoices, purchases, expenses, accounting, payroll, stock, contracts.
- **53C:** property, delivery, field visits, bookings, assets, devices, compliance, documents, leave, staff, key dates; Home tiles per industry.

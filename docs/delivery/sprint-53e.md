# Sprint 53E: Summaries on record pages

- **Goal:** Every main record (job, client, quote, invoice, property unit, staff record, supplier, asset, contract) opens with its key figures.
- **Status:** Done. Next: 53F, the phone app.
  - Decision: [ADR-0146](../adr/0146-numbers-on-every-page.md), section "Sprint 53E".
  - Previews: [previews/sprint-53e](previews/sprint-53e/) (sample data).

## Leader review

| Leader                     | What they do                                                         | Their gap                                         | What we built                                                                       |
| -------------------------- | -------------------------------------------------------------------- | ------------------------------------------------- | ----------------------------------------------------------------------------------- |
| Jobber, Xero and Zoho Desk | Key numbers on dashboards and lists (reviewed in Sprints 53A to 53C) | A single record opens on details, not its figures | A summary strip on nine kinds of record, built from every module the person may see |

Details in the [competitor review](competitor-reviews/sprint-53e-record-summaries.md).

## Built

- **Job:**
  - Checklist done, late by or due in, and how long it's been open.
  - Jobs inside done.
  - Hours logged and billable share (Time).
  - Bought for the job and still on order (Purchasing).
- **Client:**
  - Last in touch, with how warm the contact is, and the companies serving them.
  - Open jobs and jobs finished (Work).
  - What they owe, what's late, invoiced this year and quotes with them (Billing).
- **Quote:** total, how long it's still valid, and how long it's been with the client.
- **Invoice:** total, still owed and paid so far, due in or late by.
- **Property unit:** rent, lease ends in, repairs open, repairs approved this year.
- **Staff record:**
  - Time with the company, or starts in, and leaves in.
  - Leave taken, leave waiting for approval, next leave (Leave).
- **Supplier:** ordered this year, orders waiting for goods, still to arrive, their invoices to check.
- **Asset:** age, cost, faults in 12 months, warranty left.
- **Contract:** decide within (or notice date passed), ends in, value per year.

## Verified

- **Job:** checklist progress, late by and time open.
- **Client:** open jobs from Work, plus money figures from Billing.
- **Every kind of record** answers with its figures, for example a contract's value per year and decide-within days, and a staff member's years of service.
- **Not found** for:
  - a guest who can't see the job;
  - an unknown kind of record;
  - another workspace.
- **Web:** money is shown from cents, the tone is also given in words, and nothing shows when the record can't be seen.
- **Checks:**

  | Check                                 | Result              |
  | ------------------------------------- | ------------------- |
  | API tests                             | 1126 of 1126 passed |
  | PHPStan level 8                       | 0 errors            |
  | Turbo build, typecheck, lint and test | 28 of 28            |
  | Formatting                            | Passed              |

## Rating

**Ease of use 10/10 · against the leaders 10/10.**

## Planned

- **53F:** the phone app, every screen and role.
- **53G:** role-by-role walkthrough.

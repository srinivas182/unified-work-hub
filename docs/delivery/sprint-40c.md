# Sprint 40C: Parts on jobs, from the phone

- **Goal:** Using parts on a job takes them off the van, costs the job and triggers the reorder.
- **Status:** Done. Decision: [ADR-0114](../adr/0114-parts-on-jobs.md). Previews: [previews/sprint-40c](previews/sprint-40c/).

## Leader review

| Leader       | What they do                                            | Their gap                                | What we built                                                |
| ------------ | ------------------------------------------------------- | ---------------------------------------- | ------------------------------------------------------------ |
| ServiceM8    | Stock levels from the accounting package.               | Stock only moves when the invoice syncs. | Parts come off the van the moment they're used, offline too. |
| Fieldmotion  | Parts off van stock to job cost; email alerts.          | Alerts only.                             | Van top-up and a one-tap purchase request.                   |
| ServiceTitan | Materials in the field app; consumption; truck top-ups. | Heavy.                                   | Scan or type, a stepper, done.                               |

Details in the [competitor review](competitor-reviews/sprint-40c-parts-on-jobs.md).

## Built

- **Using parts:**
  - **On the web:** "Parts used" on the job page shows what was used, its cost and a give-back button. "Use parts" opens a form with your van chosen, scan or type to add, a stepper, and a warning before you use more than is recorded.
  - **On the phone:** "Parts used" on the job screen, and "Use parts" with camera barcode scanning or typing. With no signal the parts are saved and sent later, once.
- **Behind it:**
  - parts come off the chosen place at average cost and are linked to the job;
  - the reorder checks run straight away;
  - parts can be given back, never more than the job used.
- **The job's Cost card** shows "Parts from stock" beside labour, purchases and on order, and counts it against the budget.

## Verified

- **Done when** (using parts on a job reduces stock and triggers a reorder at the right level):
  - Sipho uses 2 boxes from Van 1 (3 → 1);
  - the van, at its float of 1 with a fill level of 3, opens "take 2" and tells Sipho;
  - the company, at 4 against a level of 4 and order up to 10, opens "buy 6" and tells the admins;
  - the job cost shows R3 600 of parts.
- **Sending twice:** the same parts sent twice with the phone's reference come off once.
- **Giving back:** give-back is limited to what the job used.
- **Permissions and isolation:** finance staff can't use parts, and another group gets "not found".
- **Phone:** with no signal the parts are queued, then sent with the phone's reference; a refusal shows the server's reason.
- **Checks:**

  | Check                                 | Result            |
  | ------------------------------------- | ----------------- |
  | API tests                             | 923 of 923 passed |
  | PHPStan level 8                       | 0 errors          |
  | Web tests (stock, time, jobs)         | 26 of 26 passed   |
  | Mobile tests (stock, offline)         | 11 of 11 passed   |
  | Turbo build, typecheck, lint and test | 28 of 28          |
  | Formatting                            | Passed            |

## Rating

**Ease of use 10/10 · against the leaders 10/10.**

## Sprint 40 wrap-up

| Sub-sprint | What it delivered                                                                        | Decision |
| ---------- | ---------------------------------------------------------------------------------------- | -------- |
| 40A        | Items, places (stores, vans, sites), movements at average cost, receive, move and count  | ADR-0112 |
| 40B        | Reorders (buy, or fill a van), one-tap purchase requests, deliveries into stock          | ADR-0113 |
| 40C        | Parts on jobs from the web and phone, offline-safe, job cost, reorder at the right level | ADR-0114 |

**Done when** (using parts on a job reduces stock and triggers a reorder at the right level): **met**, proved by `JobPartsTest`.

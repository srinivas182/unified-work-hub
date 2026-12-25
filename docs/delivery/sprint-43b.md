# Sprint 43B: Contracts and renewal alerts

- **Goal:** Every contract in one place, and a renewal alert that fires on its own.
- **Status:** Done. Decision: [ADR-0122](../adr/0122-contracts-and-renewal-alerts.md). Previews: [previews/sprint-43b](previews/sprint-43b/).

## Leader review

| Leader        | What they do                                             | Their gap                                                   | What we built                                                                 |
| ------------- | -------------------------------------------------------- | ----------------------------------------------------------- | ----------------------------------------------------------------------------- |
| ContractWorks | Repository, search, e-signature, milestone email alerts. | Stand-alone, from $425 a month; an alert is only an email.  | The alert is a job for the owner, in rand, inside the tools the team uses.    |
| Juro          | A contract owner and reminders at 90 and 60 days.        | For legal teams, sold by demo; reminders aren't work items. | Owner plus a job, with reminders a week before and on the day.                |
| PandaDoc      | Renewal notifications, renewals panel, AI-read dates.    | A paid add-on on Business; no auto-renewal.                 | Included. Auto-renewals move on by themselves; Renew or Won't renew in a tap. |

Details in the [competitor review](competitor-reviews/sprint-43b-contracts.md).

## Built

- **The Contracts module,** off until an owner switches it on.
- **The register (Contracts):**
  - tiles: running, to decide in 90 days, notice date passed, and the value a year;
  - filters: all, needs a decision, clients, suppliers, other, ended;
  - one line per contract that says what needs doing ("Decide by 1 Apr 2027 (in 7 days)", "Renews 31 Jul 2027 · notice by 1 Jul 2027");
  - quick starts for an office lease, a software subscription, a client retainer and insurance.
- **Adding a contract:**
  - the notice date is worked out as you type;
  - the owner chooses to hear 2 weeks, a month, 2 months or 3 months before;
  - value per month, year or once, and who looks after it.
- **One contract:**
  - the decision at the top, with Renew (another term or a new end date) and We won't renew;
  - a link to the renewal job;
  - the details, the signed copy (add or replace) and what happened.
- **On its own, every morning at 06:40:**
  - at the lead time, a job "Decide on renewal: …" for the owner, and a push and email to them and the company owners;
  - reminders a week before and on the notice date;
  - auto-renewals move on at the end date, and contracts that won't renew close;
  - the open job is closed when the decision is made.
- **Client IT:** its support-contract update moved to `support-contracts/{id}` so `/contracts` belongs to the register (ADR-0122).

## Verified

- **The renewal alert fires (the Sprint 43 done-when for contracts):** the office lease ends 31 May 2027 with 60 days' notice, so it must be decided by 1 April.
  - On 2 March at 06:40 the morning run makes one job, "Decide on renewal: Office lease, Braamfontein". Running it again makes no second job.
  - The owner hears "Up for renewal on 31 May 2027: Office lease, Braamfontein (Growthpoint), decide by Thu 1 Apr 2027".
  - A reminder goes on 25 March. Renew moves it to 31 May 2028 and closes the job.
- **Earlier alerts:** with 3 months chosen, fleet insurance (notice date 1 July) alerts on 2 April. A lead time that isn't offered is refused.
- **End dates:** Microsoft 365 renews on its own to 31 January 2028, and the owner is told. The support contract marked "won't renew" ends.
- **Signed copy and access:**
  - the signed copy opens through its signed link, a changed link is refused, and adding it is in the audit log;
  - finance can look but not change;
  - another workspace can't see the contract, even with Contracts switched on.
- **Web:** the plain-language status lines are right. Adding a lease works out 1 April and sends the chosen lead time. A contract up for renewal shows its job, and Renew updates it.
- **Checks:**

  | Check                                 | Result            |
  | ------------------------------------- | ----------------- |
  | API tests                             | 961 of 961 passed |
  | PHPStan level 8                       | 0 errors          |
  | Web tests (contracts)                 | 3 of 3 passed     |
  | Turbo build, typecheck, lint and test | 28 of 28          |
  | Formatting                            | Passed            |

## Rating

**Ease of use 10/10 · against the leaders 10/10.**

- **For the owner:** one line per contract says what to do. The decision is a job with Renew or Won't renew one tap away.
- **Against the leaders:** included rather than an add-on, alerts become work with an owner, auto-renewals are handled, and it's in rand.

## Still to come in Sprint 43

- **43C:** expense claims with receipts and approvals.

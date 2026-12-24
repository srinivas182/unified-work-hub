# Sprint 29B: Self sign-up and free trial

- **Goal:** A new group signs up, sets up and does real work in under 15 minutes, without help.
- **Status:** Done, behind HQ's Sign-ups switch (opens at launch). Decision: [ADR-0075](../adr/0075-self-sign-up-and-free-trial.md). Previews: [previews/sprint-29b](previews/sprint-29b/).

## Leader review

| Leader     | What they do                                                                                 | Their gap                                                                             | What we built                                                                                                        |
| ---------- | -------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------- |
| monday.com | 14-day Pro trial with no card; the account deactivates if not upgraded.                      | An empty board to fill; invited people find the account inactive when the trial ends. | The hub is built from the owner's own words; when the trial ends they keep everything on the after-trial package.    |
| Zoho One   | 30 days free with no card; sign-up asks name, company, phone, email; verified by email code. | A suite of 40+ apps to find your way through; onboarding is training, not your setup. | One hub, set up from a description, with tips that follow what you haven't done.                                     |
| Odoo       | 15-day trial; choose the first app; the database is ready in about 30 seconds.               | You choose apps yourself; no "describe your business".                                | "Describe your business" picks the pack, words, job forms and workflows; Google sign-up makes the workspace at once. |

Sources: monday.com support ("All about the monday.com free trial"), zoho.com/one, Packt "Learn Odoo" (Odoo SaaS trial).

## Built

- **HQ Sign-ups page:** switch, trial package, after-trial package; sent to every cell at once.
- **Automatic trial** for every new workspace (no card), and an automatic move to the after-trial package when it ends; data kept.
- **Two-step sign-up:** the business and a few sentences (with five starters), then Google or Microsoft, or email with an optional cell number.
- **Google sign-up** makes the workspace at once and connects the account; Microsoft and unverified addresses confirm by email first; existing addresses get the same answer.
- **Home:** "Your hub is ready to check" with their words; Setup fills them in and suggests at once.
- **Trial bar** for owners: days left, no card needed, choose a package; amber in the last three days.
- **Getting-started tips:** at most one a day, about the next thing not done; the trial's last days; a last note when it ends; a stop link in every email.

## Verified

- **API:** 11 new tests, full suite passing:
  - HQ switch needs both packages and reaches every cell; support staff can't change it.
  - The trial starts once for a new workspace, lasts the package's days, and moves to the after-trial package the day after it ends, locking modules outside it.
  - The directory tells HQ once about a new workspace.
  - Sign-up options follow the switch.
  - The description and cell number are kept; the hub card goes once setup is applied.
  - A bad cell number is refused, and an existing address gets the same answer.
  - Each workspace's sign-up details are isolated (cross-tenant).
  - Google sign-up makes the workspace and keeps Google sign-in open; its link works once.
  - Microsoft and existing addresses get "check your email".
  - Tips: nothing on day 0, at most one per day, the next step, days left, the ended note; the cell number is cleared after.
  - Only owners can stop tips.
- **Web:** two-step sign-up with starters and field errors; social messages; the trial bar for owners only; the hub card and stopping tips from the email link; Setup prefilled from sign-up; HQ Sign-ups.

## The 15-minute test

Not yet timed with a real business. The path is short: two sign-up screens, one check-and-apply screen, then invites and a first job, which already exist. Our estimate is under 10 minutes. The real timed run is part of the founding-business trials (27C trial kit). Its result will be recorded here.

## Rating

**Ease of use 10/10 · against the leaders 10/10.** Two short screens and no card. With Google, the hub exists as soon as they come back, already set up from their own words, and nothing changes until they say yes. The trial and its end are plain, and their work is never lost. Tips cover only what they haven't done, and stopping them takes one tap. The time to first real work is still to be confirmed with founding businesses.

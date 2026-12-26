# ADR-0145: Public launch

- **Status:** Accepted
- **Date:** 2026-12-26
- **Sprint:** 52
- **Builds on:** ADR-0144 (launch readiness), ADR-0139 (safeguards), Sprint 29B (self sign-up) and 29C (subscriptions), ADR-0043 (platform keys reach every cell).

## Context

Sprint 52 opens the doors: self sign-up, trials and billing switched on, the website and WhatsApp sales channel public, and a launch support rota with close monitoring (milestone M9). Self sign-up already worked, but always open, with no brake. Trials were a separate HQ setting. Placement could only be told to use safeguarded cells by the server file. Nobody could see on one screen who was on duty, or the numbers to watch.

## Decision

1. **HQ → Launch** is one page.
   - **Pre-flight:**
     - all launch checks passed (ADR-0144);
     - packages on sale;
     - the free trial set up;
     - Paystack on live keys (`sk_live_`);
     - a WhatsApp sales number;
     - 14 days of support rota.
   - **Open the doors** (`POST /hq/launch/open`, `platform.manage`):
     - switches on trials using the chosen packages;
     - opens sign-ups (`launch.signups = open`, which reaches every cell as `uwh.sign_up.mode`);
     - sends new sign-ups only to cells with every safeguard confirmed (`cp_settings.require_safeguards`, read by placement, which refreshes at once);
     - records who and when.
   - Without every pre-flight check, only an **owner** can open, and only with a reason of 20 characters or more. The reason is audited.
2. **The sign-up brake:** "Pause sign-ups (waitlist)" and "Open sign-ups" (`PUT /hq/launch/sign-ups`). On the waitlist, every sign-up gets the same 409 `sign-ups-waitlist` answer whether or not the email is known (no enumeration), and is asked to WhatsApp us.
3. **Watch closely,** refreshed every minute:
   - sign-ups today and in the last 7 days (`Customers::newSince`);
   - free trials running;
   - payments failing;
   - open incidents;
   - feedback waiting over a day;
   - workspaces not reporting.

   Anything that should be zero turns red.

4. **Support rota** (`hq_rota`): the next 14 days, each with an on-duty person and a backup from HQ staff, set by support, admins and owners. "On duty today" sits at the top of the page.

## Consequences

- Launch day is one decision with the facts in view, and it can be paused in one click.
- The safeguards rule moves from a server file to HQ, so nobody edits a server to launch.
- The website's WhatsApp sales button and bot were already public from Sprint 30. The sales number is a pre-flight check, so they can't launch without it.

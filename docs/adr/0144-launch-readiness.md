# ADR-0144: Launch readiness

- **Status:** Accepted
- **Date:** 2026-12-26
- **Sprint:** 51
- **Builds on:** ADR-0082 (security guards in CI), ADR-0083 (recovery drill), ADR-0139 (safeguards), ADR-0143 (launch scope).

## Context

Sprint 51's done-when is "all launch checks passed". Some checks are facts the platform knows: safeguards on every cell, a confirmed scope, industries confirmed by founding businesses, a support line. Others are evidence from outside: an independent pen test, a load test on staging, a recovery drill, a lawyer's POPIA review. The load test needed someone to run a command to make the synthetic workspace. Users had no help centre for Unified Work Hub itself.

## Decision

1. **HQ → Launch readiness** lists ten checks:
   - **Built in:** the internal pen test, and the help centre.
   - **Worked out by the platform:**
     - every active cell's safeguards;
     - the launch scope confirmed;
     - every industry in the launch confirmed by a founding business;
     - the WhatsApp support number set.
   - **Confirmed with evidence** (`hq_launch_checks`): the outside pen test, the load test, the recovery drill and the lawyer's review. Each needs a note, and takes a link to the evidence. Admins and owners (`platform.manage`) confirm them.
2. **The load test starts from HQ** ("Run on staging") through GitHub Actions (`load-test.yml`), with the repository and token from Platform keys.
   - The workflow makes the synthetic workspace inside the staging cell (`uwh:load-test-workspace --json`) and masks its password.
   - It runs k6 to the launch targets (p95 under 500 ms and p99 under 1.5 s for reads, under 1% errors), and writes p95, p99 and errors to the run's summary.
   - Nobody runs a command by hand. The command refuses to run on production.
3. **Help centre** at `/help-centre`, public and linked from the guide:
   - 18 short task-first articles in seven categories, each saying where in the app to go;
   - search, steps and tips, and related articles.
   - The content ships with the code and is tested, including the "never SLA" rule.
4. **Documents:**
   - the brief for the outside pen test (`docs/security/pen-test-brief.md`);
   - the POPIA launch self-review (`docs/security/popia-launch-review.md`);
   - the support processes (`docs/operations/support.md`).

## Consequences

- HQ can see at any time how far the launch is, and why.
- The four evidence checks depend on people outside the build team. The page makes that visible rather than ticking it off.

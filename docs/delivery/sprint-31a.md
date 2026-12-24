# Sprint 31A: Penetration test (internal) and fixes

- **Goal:** Prove, half-way through the build, that no customer or company can see another's work, and fix what the test finds while it's cheap.
- **Status:** Done. Report: [security/pen-test-2026-12.md](../security/pen-test-2026-12.md). Decision: [ADR-0082](../adr/0082-security-guards-in-ci.md). Previews: [previews/sprint-31a](previews/sprint-31a/).

## Leader review

| Leader     | What they do                                                                                                         | Their gap                                                                                  | What we built                                                                                                                   |
| ---------- | -------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------- |
| monday.com | Yearly third-party pen tests of the application and infrastructure; a private bug bounty; reports in a trust centre. | Between yearly tests, a new feature can leak until the next test or a researcher finds it. | A sweep calls every signed-in endpoint with another customer's real ids on every pull request, and with another company's.      |
| HubSpot    | Yearly third-party pen tests of the web app and corporate network; a bug bounty; a trust centre.                     | Isolation is shown in reports, not proven by the system itself.                            | The database is checked table by table: row-level security forced everywhere, with each exception listed in code with a reason. |

Sources: monday.com trust centre and data-security page; HubSpot trust centre and published security terms.

## Built

- **Sweep between customers:** B's owner calls every signed-in endpoint, with every method, using A's real ids. No answer contains A's ids, and none of A's rows change. A control run as A's owner proves the check catches them.
- **Sweep between companies:** someone only in Julocode calls every GET endpoint with Ekasi's ids. Nothing comes back.
- **Database catalogue:** 141 tables with row-level security, every one forced apart from 3 listed. The 32 tables with a group but no row-level security are listed with reasons. SECURITY DEFINER functions have a fixed search path.
- **Routes:** 110 public routes, each on a reviewed list. Every public route that takes input is rate-limited. Every HQ action checks the role.
- **Fixed:**
  1. The session cookie is now Secure in production (medium).
  2. The website bot redacts every turn it sends to the AI (low).
  3. Public uploads check the file type at the request too (low).

## Verified

- All four guard tests pass, with positive controls. The full suite and PHPStan pass.

## Rating

**Ease of use 10/10 (nothing changes for users; they're simply safe) · against the leaders 10/10.** Leaders test once a year; we prove isolation on every change.

## Still to come

- **The independent penetration test by an outside firm, before launch.** The internal report is its brief. This is the plan's deliverable, and it isn't done until an outside firm has tested.

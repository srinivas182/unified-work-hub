# Brief for the independent penetration test

Sprint 51 (ADR-0144), brought up to date in Sprint 54D (ADR-0154). For the outside firm booked before the public launch. It starts from our [internal test](pen-test-2026-12.md), the [security review](security-review-2026-12.md) and its fixes (Sprints 54A to 54D), and the [threat model](threat-model.md).

## What we want to know

1. **Can one customer see or change another customer's information?** This is the one that matters most.
2. Can someone get into a workspace without being invited, or keep access after being removed?
3. Can an outsider reach HQ, the control plane or another cell's internal API?
4. Can the public pages be used to reach personal information, or to send spam or messages in a customer's name?
5. **Can our own protections be got round?** These are new since the internal test (Sprint 54), so please try them hard:
   - **The front door:** the signed visitor address from the edge (`X-UWH-Client`), reaching a cell without going through Cloudflare, per-account sign-in limits, the human check.
   - **"Confirm it's you"** before risky actions: replaying a confirmation in another session or on a phone token, racing it, or doing a risky action with a developer key.
   - **HQ:** passkeys (phishing them from a lookalike origin), the 30-minute idle sign-out.
   - **Phishing and abuse:** names that imitate banks, throwaway emails, the daily email cap, forging the "Report it" link, the inbox's phishing warnings.
   - **Files:** getting a malicious file past the malware scanner (archives, polyglots, very large files), or opening an email attachment that was removed or is still being checked.
   - **Payroll:** changing where someone is paid without a second person.
   - **Keys:** reading one workspace's encrypted secrets from another, or with the app key alone.
   - **Outgoing calls:** making our servers call a private address (webhooks, single sign-on discovery and token addresses), including by DNS rebinding.

## Scope

| In scope                                                                                  | Address on staging                             |
| ----------------------------------------------------------------------------------------- | ---------------------------------------------- |
| Two test workspaces (A and B), each with three companies, on the same cell                | `https://<a>.staging…`, `https://<b>.staging…` |
| The workspace API (`/api/v1`), web app and phone app (Android build)                      | Same hosts                                     |
| Public pages: website, sign-up, find a workspace, status, security report, client portals | `https://app.staging…`                         |
| HQ (with a support-role account and an admin account, both with two-step sign-in)         | `https://hq.staging…`                          |
| The edge (Cloudflare Worker) routing and headers                                          | All hosts                                      |

**Out of scope:**

- Production, and any real customer data.
- Denial of service and volumetric tests (we run the [load test](../../infra/load/README.md) separately).
- Social engineering of staff.
- Physical access.
- Third-party services themselves (Meta, Paystack, Google, Microsoft), though how we call them is in scope.

## Accounts we give you

- Workspace A: a group owner, a company admin, a staff member and a client guest. Workspace B: a group owner and a staff member.
- HQ: one support account and one admin account (the admin with a passkey as well as an authenticator code).
- A payroll person in Workspace A, so the second-person rule for bank changes can be tested.
- Developer keys for Workspace A, with and without write rights.
- They are made for the test and deleted afterwards. Two-step sign-in is on where the product requires it.

## Rules of engagement

- **Testing window:** weekdays 08:00 to 18:00 SAST, unless agreed otherwise.
- **Stop and call us** (WhatsApp support line, then the security contact in `security.txt`) if you:
  - reach another customer's data;
  - find a way into HQ or the control plane;
  - find anything that touches production.
- Don't change other people's passwords, send WhatsApp or email to real numbers or addresses, or start payments.
- Our bug bounty (`/security`) stays open in parallel. Findings from this test are paid under the contract, not the bounty.

## What we've already tested and how

See the internal report.

- **Cross-customer:** over 300 calls with another workspace's ids.
- **Cross-company:** within a group.
- **Database:** row-level security on every tenant table, forced.
- **Public routes:** every one rate-limited.
- **HQ:** every action role-checked.
- **Code review:** no raw SQL from input, and no raw HTML in the web app.
- **Security review (December 2026)** and its fixes, each with automated tests: see the review's sprint plan and the Sprint 54A to 54D reports in `docs/delivery`.
- **Supply chain:** actions pinned to commits, Dependabot, a parts list (SBOM) and a vulnerability scan of every image, signed release images.

Please go deeper than this, not over the same ground.

## What we'd like back

- Each finding with:
  - severity (CVSS 3.1);
  - steps to reproduce;
  - what an attacker gains;
  - a suggested fix.
- A short summary for the owner in plain words.
- A retest of the fixes for every high and critical finding, before launch.

## After the test

- Fixes go through the normal pull-request checks, plus a regression test for each finding.
- HQ → Launch readiness → "Independent penetration test" is confirmed with a link to the report, once the highs and criticals are retested.

# Sprint 54D: Supply chain, security alerts and pinned outgoing calls

- **Goal:** close findings 13, 14 and 15 of the [security review](../security/security-review-2026-12.md), and get ready for the outside penetration test.
- **Status:** Done. The outside test is next, booked by Muzi.
- **Decision:** [ADR-0154](../adr/0154-supply-chain-alerts-and-outgoing-calls.md). Policy: [disclosure policy](../security/disclosure-policy.md). Brief: [penetration-test brief](../security/pen-test-brief.md).

## Leader review

| Leader                           | What they do                                                                                                             | Their gap                                                         | What we built                                                                                                                                                                |
| -------------------------------- | ------------------------------------------------------------------------------------------------------------------------ | ----------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| GitHub hardening guide / OpenSSF | Pin every action to a full commit SHA, the only immutable reference; tools such as pinact and Dependabot keep pins fresh | Advice, not done for you; most repos still use tags               | Every action pinned with its version noted, container tools by version, weekly Dependabot pull requests through the full checks                                              |
| Docker / Sigstore (cosign)       | Build with an SBOM, gate on fixable vulnerabilities, sign keyless with the CI's OIDC identity, attach a signed SBOM      | Needs wiring per project; Docker Scout's policies are a paid plan | SBOM and a critical-vulnerability gate on every pull request; signed images and SBOM attestations on every release, no key to store                                          |
| Datadog Cloud SIEM               | Detection rules over logs raise security signals; notification rules send them to people                                 | A big monthly cost, and events leave South Africa                 | Alerts raised at the source for 15 kinds of attack or failure, kept in HQ, emailed for high and critical, once an hour per workspace; plain JSON lines a SIEM can read later |
| OWASP SSRF guidance              | Resolve once, check every address, connect only to the checked address, refuse redirects                                 | Most apps check the name and then look it up again                | Webhooks and single sign-on connect to the exact address checked; redirects refused on the token call                                                                        |

## Built

- **Build steps:** every GitHub Action pinned to a commit; Dependabot for actions, npm, Composer and Docker; an SBOM and a critical-vulnerability scan of the image in CI; a release workflow that pushes, scans, signs and attests.
- **Security alerts:** one call raises an alert; it is logged as JSON, sent to the control plane by a signed, retried call, and limited to once an hour per kind and workspace. HQ stores them, emails owners and admins for high and critical, and has a **Security alerts** page with what to do and "I've looked at this".
- **Where alerts come from:** account under attack, "Confirm it's you" locked, HQ sign-in locked, edge bypass, malware in an upload or email, scanner down, email and AI limits, a secret that won't unlock, repeated abuse reports; and, as medium, new developer keys, new owners or admins, bulk exports and bulk deletions.
- **Outgoing calls pinned** to the checked public address (webhooks, single sign-on discovery and token exchange).
- **Disclosure policy:** reply in 3 working days, fix critical and high in 30 days, publish after 90 days by agreement; on the bug bounty page, in `security.txt` (`Policy`) and as an internal handling page.
- **Penetration-test brief** updated with every Sprint 54 protection to attack, and the accounts to do it with.

## Verified

- **Alerts:** a signed alert from a cell is stored once, even when retried; a wrong signature is refused; high alerts email owners but not support staff; medium alerts are listed, not emailed; the list is for security people only; "looked at" records who.
- **Once an hour:** the same kind for the same workspace is sent once; another workspace's is sent; an hour later it's sent again.
- **Hooks:** "Confirm it's you" locking and an infected upload raise their alerts; risky actions raise alerts, everyday changes don't.
- **Pinning:** a public address is pinned (IPv6 in brackets); a private address, a wrong port and a `file:` address are refused.
- **Edge:** `security.txt` points its `Policy` at the rules. **Web:** the HQ page and the promises on the bug bounty page, tested.

| Check                                 | Result              |
| ------------------------------------- | ------------------- |
| API tests                             | 1217 of 1217 passed |
| PHPStan level 8                       | 0 errors            |
| Turbo build, typecheck, lint and test | 28 of 28            |
| Formatting                            | Passed              |

## Not yet measured

The release workflow's first signed image and the year of log retention come with the staging cell. CI runs the SBOM and vulnerability scan on every pull request.

## Previews

![HQ security alerts](previews/sprint-54d/sprint-54d-1-hq-security-alerts.png)
![What we promise researchers](previews/sprint-54d/sprint-54d-2-disclosure-promises.png)

## Rating

**Ease of use 10/10 · against the leaders 10/10.** HQ sees what's happening, and what to do about it, on one page and in their email. Customers notice nothing. Every alert says what to do in plain words.

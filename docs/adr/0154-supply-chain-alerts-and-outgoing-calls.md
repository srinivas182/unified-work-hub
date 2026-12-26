# ADR-0154: Supply chain, security alerts and pinned outgoing calls

- **Status:** Accepted
- **Date:** 2026-12-27
- **Sprint:** 54D
- **Source:** findings 13, 14 and 15 of the [security review](../security/security-review-2026-12.md).

## Context

Three gaps from the review:

- **The build trusted outside code loosely.** GitHub Actions were pinned by tag. A tag can be moved, which is how the tj-actions/changed-files compromise (CVE-2025-30066) reached thousands of workflows. Images had no parts list (SBOM), no vulnerability gate and no signature.
- **Nobody at HQ heard about attacks.** Locked accounts, malware, a scanner that stopped, a cell reached without going through Cloudflare, or a key that wouldn't unlock were logged, but only a customer's own audit log showed them.
- **Outgoing calls checked the address but didn't pin it.** Webhooks and single sign-on discovery checked that a host resolved to a public address, then let the HTTP client look it up again. A DNS rebinding attacker can answer the second lookup with a private address.

## Decision

1. **Build steps are pinned and watched.**
   - Every `uses:` in `.github/workflows` names a full commit SHA, with the version in a comment. Container tools run from versioned images.
   - Dependabot opens weekly pull requests for actions, npm, Composer and Docker. They go through the same checks as any change.
   - CI makes an SBOM (Syft) of the image and fails on any critical vulnerability that has a fix (Trivy).
   - A release workflow (manual or a `v*` tag) pushes the image, scans it again, signs it keyless with cosign (GitHub's OIDC identity, no key to store) and attaches the SBOM as a signed attestation.
2. **Security alerts reach HQ.**
   - `SecurityAlerts::raise(kind, severity, summary, context)` writes one JSON line to the `security` log (ids and counts only, never personal details) and sends the alert to the control plane with a signed call (`RequestSignature`), queued and retried.
   - The same kind for the same workspace goes at most once an hour.
   - HQ keeps every alert. High and critical alerts are emailed to HQ owners and admins straight away. HQ → Security alerts lists them with what to do, and records who looked.
   - Raised for: many wrong passwords on one account, "Confirm it's you" locked, HQ sign-in locked, a call that bypassed the edge, malware in an upload or email, the scanner down, the email and AI limits, a secret that won't unlock, repeated abuse reports, and (as medium) new developer keys, new owners and admins, bulk exports and bulk deletions.
   - `UWH_SECURITY_ALERTS=local` delivers in the same process. Use it only where the HQ module runs too (one-box development and tests).
3. **Outgoing calls connect to the address that was checked.** `PublicHost::pinned()` resolves once, refuses any private, reserved or unresolvable answer and any port not allowed, and gives the HTTP client `CURLOPT_RESOLVE` for that exact address. The host name still goes in the `Host` header and TLS checks, so certificates keep working. Webhooks (ports 443 and 8443), single sign-on discovery and the token exchange use it, and the token exchange no longer follows redirects.
4. **The disclosure policy is published.** The bug bounty page's rules now include our reply, fix and publish times, and `security.txt` points its `Policy` at them. The internal handling is in [disclosure-policy.md](../security/disclosure-policy.md). The [penetration-test brief](../security/pen-test-brief.md) asks the outside firm to try every protection added in Sprint 54.

## Alternatives considered

- **Datadog Cloud SIEM or a similar service for alerts.** Strong rules and dashboards, but customer-shaped events would leave South Africa, and it is a large monthly cost before launch. The `security` log is plain JSON, so a SIEM can read it later without code changes.
- **GitHub's own artifact attestations** instead of cosign. Equally good for the SBOM; cosign also signs the image in our DigitalOcean registry, which Kubernetes can verify before running it.
- **An outgoing proxy (such as Smokescreen) for all calls.** The most complete fix and still worth adding when cells grow. Pinning closes the rebinding gap now with no new service, and the cluster's network policy already blocks private ranges.

## Consequences

- A critical vulnerability with a fix in the base image stops the build until the image is updated. That is intended.
- Action updates arrive as Dependabot pull requests and need a review each week.
- HQ owners and admins get email for high and critical alerts. If that becomes noisy, tune the rules, not the email.
- Central log retention of a year is set up with the log store when staging is built (see production.md).

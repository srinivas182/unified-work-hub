# Threat model

> Status: **Proposed** (Sprint 1). Reviewed at every phase gate and whenever a change touches authentication, authorisation, tenancy, payments, files or integrations.

Method: STRIDE per component, ranked by likelihood × impact. Owners: CTO/architect and DevOps, with every developer responsible for the controls in their code.

## Assets

| Asset                                                                                             | Why it matters                                                  |
| ------------------------------------------------------------------------------------------------- | --------------------------------------------------------------- |
| Customer business data (jobs, messages, documents)                                                | Confidentiality across groups and companies is the core promise |
| Personal information (staff, clients, suppliers)                                                  | POPIA obligations                                               |
| Financial data (ledger, payroll, bank details)                                                    | Fraud risk; regulatory obligations                              |
| Credentials and tokens (user sessions, OAuth tokens for M365/Google, WhatsApp, payment providers) | Account takeover; access to customers' mailboxes                |
| Workflow and approval rules                                                                       | Tampering could redirect approvals or payments                  |
| Platform infrastructure and release pipeline                                                      | Compromise affects every tenant                                 |

## Trust boundaries

```mermaid
flowchart LR
    I[Internet: users, guests, webhooks] -->|TLS, WAF| E[Edge]
    E -->|signed tenant context| A[Cell API]
    A --> D[(PostgreSQL with RLS)]
    A --> S[(Object storage)]
    A --> Q[Queues and workers]
    Q --> X[External providers:<br/>WhatsApp, M365, Google,<br/>payments, accounting, AI]
    CP[Control plane] -->|admin API, mTLS| A
    HQ[HQ staff] -->|SSO + MFA| CP
```

## Top threats and controls

| #   | Threat (STRIDE)                             | Example                                              | Controls                                                                                                                                      |
| --- | ------------------------------------------- | ---------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------- |
| T1  | **Information disclosure** across tenants   | Missing scope returns another group's jobs           | App scoping + PostgreSQL RLS (`FORCE`, no bypass role); cross-tenant tests on every model; search filter enforced centrally; signed file URLs |
| T2  | **Spoofing**: account takeover              | Password reuse, phishing                             | MFA (TOTP, passkeys), breached-password check, rate limiting, device/session management, alerts on new sign-in                                |
| T3  | **Elevation of privilege** inside a tenant  | Staff edits a workflow or approves above their limit | Permission checks in policies; approvals verified server-side against current rules; group rules locked; audit log                            |
| T4  | **Tampering** with approvals or payments    | Changing bank details then approving a payment       | Bank-detail changes require approval and notify finance; segregation of duties; immutable ledger entries                                      |
| T5  | **Spoofing** inbound webhooks               | Fake WhatsApp or payment callbacks                   | Signature verification (Meta, payment providers); replay protection; idempotency keys                                                         |
| T6  | **Information disclosure** via integrations | Leaked OAuth refresh tokens for customer mailboxes   | Tokens encrypted with per-group keys in KMS; least-privilege scopes; rotation; revoke on disconnect                                           |
| T7  | **Denial of service**                       | Traffic floods; one tenant exhausting a cell         | Edge DDoS protection; per-group rate limits and quotas; queue isolation; autoscaling                                                          |
| T8  | **Tampering** with the supply chain         | Malicious dependency, compromised CI                 | Lockfiles, dependency and container scanning, signed builds, protected branches, required reviews, least-privilege CI credentials             |
| T9  | **Repudiation**                             | "I never approved that"                              | Append-only audit log with actor, time, IP and device; approval records immutable                                                             |
| T10 | **Information disclosure** by HQ support    | Support staff browsing customer data                 | Just-in-time access granted by the customer, time-boxed, fully logged and visible to the customer                                             |
| T11 | Malicious uploads                           | Malware in attachments                               | Malware scanning, content-type validation, size limits, no inline execution, downloads via signed URLs                                        |
| T12 | AI prompt injection                         | A message instructs the AI to change routing         | AI output is a draft only (ADR-0011); tools exposed to AI are permission-checked; untrusted content clearly separated in prompts              |
| T13 | Ransomware / data loss                      | Encrypted or deleted databases                       | Point-in-time recovery; immutable, cross-region backups; restore drills each phase                                                            |

## Secure development practices

- OWASP ASVS Level 2 as the baseline; Level 3 for authentication, payments and payroll.
- Validation on every input (form requests); output encoding by default; parameterised queries only.
- CSRF protection for cookie-based SPA sessions; strict CORS; security headers (CSP, HSTS).
- Secrets in a vault/KMS, never in code or `.env` files committed to git.
- SAST, dependency scanning and secret scanning on every pull request; DAST against staging.
- Annual independent penetration test; bug bounty from Sprint 46; ISO 27001 readiness review in Sprint 47.

## Incident response (summary)

1. Detect (alerts, reports) → 2. Triage severity → 3. Contain (quarantine group, revoke tokens, roll back) → 4. Eradicate and recover → 5. Notify affected customers and, where required, the Information Regulator under POPIA section 22 → 6. Post-incident review within 5 working days.

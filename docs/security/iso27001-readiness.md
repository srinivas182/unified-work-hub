# ISO/IEC 27001:2022 readiness review

- **Date:** 26 December 2026 (Sprint 47A-3).
- **What this is:** our own review of how ready Gatsheni Holdings' Unified Work Hub is to be certified, theme by theme, with the evidence we would show an auditor and the gaps to close. **It is not an audit or a certificate.** Certification needs an accredited certification body (Stage 1 document review, then Stage 2).
- **Scope we propose:** the Unified Work Hub platform (control plane, cells, edge, HQ console, web and mobile apps), the team that builds and runs it, and the providers it depends on (DigitalOcean, Cloudflare, GitHub, email and payment providers).

## The standard in brief

ISO/IEC 27001:2022 sets requirements for an information security management system (ISMS) in clauses 4 to 10. Annex A lists 93 controls in four themes: organisational (37), people (8), physical (14) and technological (34). Each control goes in a Statement of Applicability, applied or excluded with a reason. Certificates against the 2013 edition had to move to 2022 by 31 October 2025, so we go straight to 2022.

## Summary

| Area                          | Readiness        | In short                                                                                                           |
| ----------------------------- | ---------------- | ------------------------------------------------------------------------------------------------------------------ |
| Technological controls (A.8)  | Strong           | Built into the product and checked in CI; most evidence already exists.                                            |
| Organisational controls (A.5) | Partly           | Incident, breach, supplier and privacy processes exist for the product; company-wide policies are not written yet. |
| People controls (A.6)         | Not yet          | Screening, terms, awareness training and leaving procedures need writing and records.                              |
| Physical controls (A.7)       | Mostly inherited | Hosting is DigitalOcean and Cloudflare: we rely on their certificates; our own offices and devices need a policy.  |
| ISMS clauses 4–10             | Not yet          | Scope, risk assessment, Statement of Applicability, objectives, internal audit and management review to do.        |

## Technological controls (A.8): strong

| Topic                             | Evidence we have                                                                                                                                       |
| --------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Access control and authentication | Roles and permission engine (ADR-0020), two-step sign-in, passkeys (ADR-0039), company single sign-on (ADR-0129), HQ staff with TOTP and roles.        |
| Isolation between customers       | Row-level security forced on every tenant table with a CI catalogue check (ADR-0004); cross-tenant tests for every tenant model; cells (ADR-0002).     |
| Logging and monitoring            | Append-only audit log per workspace, HQ audit log, finance audit trail (ADR-0110); uptime checks and alerts (production guide).                        |
| Secure development                | CI on every pull request: tests, PHPStan level 8, linting, CodeQL, secret scanning, dependency audit; ADRs for every decision; definition of done.     |
| Security testing                  | Internal penetration test (December 2026) with sweeps kept in CI; public bug bounty and `security.txt` (ADR-0132).                                     |
| Backups and recovery              | Backups in another region, restore of one group, recovery drill (ADR-0083, backups and disaster recovery guides).                                      |
| Cryptography and secrets          | TLS everywhere; secrets encrypted at rest; signed internal calls (`RequestSignature`, `EdgeTenantHeader`); platform keys never shown again (ADR-0043). |
| Configuration and change          | Infrastructure as code (Terraform, Kubernetes), backward-compatible migrations, feature flags, zero-downtime releases (ADR-0012).                      |
| Capacity                          | Cell capacity, sign-up placement and the 100,000-workspace scale test (ADR-0135).                                                                      |
| Data deletion and masking         | Retention settings, POPIA records and self-service rights (ADR-0085, ADR-0125); moving and clearing workspaces (ADR-0134).                             |

**Gaps:** an independent penetration test (booked before launch); central log retention and review records; a written vulnerability management procedure with fix times by severity (the bounty page has the severities); endpoint protection on staff laptops.

## Organisational controls (A.5): partly

- **Have:** security compromise process with Information Regulator steps (ADR-0085, security compromise guide); workspace quarantine (ADR-0084); POPIA record of processing; threat model; supplier list in the POPIA docs; bug bounty intake and triage; asset inventory for the platform in code.
- **To write:** the information security policy and topic policies (access, acceptable use, supplier security, classification, cloud services), roles and responsibilities, segregation of duties for production access, a supplier risk review with each provider's certificates on file, threat intelligence sources, legal and contractual requirements register, and a business continuity plan beyond the recovery drill.

## People controls (A.6): not yet

To do: background checks proportionate to role, security terms in employment and contractor agreements, a confidentiality agreement template, yearly awareness training with records, a disciplinary process reference, steps for people leaving (access removed the same day, devices returned), remote working rules, and the "report a weakness" route for staff (the bounty form works for outsiders).

## Physical controls (A.7): mostly inherited

Our servers run at DigitalOcean and our edge at Cloudflare, so most physical controls are theirs. To do: keep their current certificates and reports on file, review them yearly, and write rules for our own offices and laptops (clear desk and screen, device encryption, secure disposal).

## ISMS clauses 4–10: not yet

1. Context and scope (clause 4): agree the scope above and the interested parties (customers, the Information Regulator, staff, partners).
2. Leadership (clause 5): the owner signs the information security policy and names an ISMS lead.
3. Planning (clause 6): a risk assessment method and register, the risk treatment plan, the Statement of Applicability for all 93 controls, and measurable objectives.
4. Support (clause 7): competence records, awareness, document control.
5. Operation (clause 8): run the risk treatment plan; record changes.
6. Performance evaluation (clause 9): metrics, an internal audit, and a management review.
7. Improvement (clause 10): nonconformity and corrective action log.

## Suggested path to certification

| Step | What                                                                                    | Who                 |
| ---- | --------------------------------------------------------------------------------------- | ------------------- |
| 1    | Write the policy set, risk register and Statement of Applicability                      | ISMS lead and owner |
| 2    | Close the people and organisational gaps; book the independent penetration test         | Team                |
| 3    | Run the ISMS for about three months to build records; internal audit; management review | ISMS lead           |
| 4    | Stage 1 and Stage 2 audits with an accredited certification body                        | Certification body  |

Nothing in this review changes the product. The product-side evidence is in place; the work left is mostly company process and records.

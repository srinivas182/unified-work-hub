# Sprint 1: Discovery and architecture

- **Weeks:** 1–2
- **Goal:** Agree what we build and how.
- **Status:** Architecture approved 2026-12-21. Workshops with the pilot companies deferred: to be run with Muzi before the pilot.

## Deliverables

| Deliverable                                                          | Status                                        | Where                                                                            |
| -------------------------------------------------------------------- | --------------------------------------------- | -------------------------------------------------------------------------------- |
| Workshops with Gatsheni, Ekasi and Julocode to map today's workflows | **To do** — guide ready                       | [workshop-guide.md](workshop-guide.md)                                           |
| Baseline of how each company works today                             | **To do** — template ready                    | [baseline-template.md](baseline-template.md)                                     |
| Domain model                                                         | Drafted                                       | [domain-model.md](../architecture/domain-model.md)                               |
| Architecture decisions (cells, tenancy, stack, cloud)                | Drafted — 12 ADRs, cloud provider open        | [adr/](../adr/README.md)                                                         |
| Security design, threat model, POPIA requirements                    | Drafted                                       | [threat-model.md](../security/threat-model.md), [popia.md](../security/popia.md) |
| UX principles and first prototype of key screens                     | Principles drafted; preview screens available | [principles.md](../ux/principles.md), [previews](../assets/previews/)            |

## Done when

Architecture walkthrough and clickable prototype approved by Muzi.

## Decisions (2026-12-21)

1. ADRs 0002, 0003, 0004, 0008 and 0012 **accepted**.
2. Cloud provider: **DigitalOcean for now** (ADR-0010, interim); final choice once the platform is built.
3. Workshops and baseline: **deferred**, to be run with Muzi before the acceptance reviews (Sprint 18); the live pilot follows Sprint 47.
4. One team or two: open.

## Competitor review (Sprint 1)

Recorded with the [competitor review template](competitor-review-template.md) once the team has run it. Focus this sprint: onboarding and first-day setup in Zoho One, Odoo, monday.com and Bitrix24.

## Risks noted

- Workshops depend on availability of pilot staff; schedule in week 1.
- WhatsApp Business Platform approval can take time; start the application in Sprint 1.

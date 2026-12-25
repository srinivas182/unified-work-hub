# ADR-0127: Starter templates batch 2

- **Status:** Accepted
- **Date:** 2026-12-25
- **Sprint:** 45A

## Context

Sprint 45's done-when starts with "all 15 industries available". After 44C there were eleven industry packs (plus a general start). The plan names five more: wholesale, security, facilities, agriculture and solar.

## Decision

1. **Five more built-in packs, as data** (ADR-0008, ADR-0126):
   - **wholesale:** stock, purchasing, deliveries, compliance; checks: warehouse safety, forklift, fire, first aid;
   - **security:** field visits, compliance; checks: guard patrol, first aid, fire; first steps include PSIRA registrations;
   - **facilities:** field visits, equipment, contracts, compliance; checks: cleaning round, chemical store, fire, first aid;
   - **agriculture:** stock, equipment, compliance; checks: chemical and pesticide store, forklift, first aid, fire;
   - **solar:** field visits, stock, equipment, compliance; checks: working at heights and electrical before each install, first aid, fire; first steps include a wireman's licence or PV GreenCard.
2. **Five more ready-made checks in the Compliance library:** guard patrol (PSIRA code), cleaning round, chemical and pesticide store (Hazardous Chemical Agents Regulations), working at heights and electrical (Construction Regulations, SANS 10142) and warehouse safety.
3. **Two more certificate kinds:** PSIRA registration, and electrician's licence or PV GreenCard.
4. **Each pack has its own wording preset:** order, incident, work order, task / buyer, install.

## Consequences

- **Sixteen industries plus a general start can set up from a description,** with South African compliance from day one.
- **HQ's template studio** (ADR-0032) can publish more without a release.

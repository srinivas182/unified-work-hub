# ADR-0126: Starter templates batch 1

- **Status:** Accepted
- **Date:** 2026-12-25
- **Sprint:** 44C

## Context

Sprint 44's done-when is "five new industries can set up from templates". The built-in packs (ADR-0032) covered IT services, software, legal, construction, property, logistics and a general start. Retail, hospitality, healthcare practices, education and manufacturing were missing. Those industries need compliance most, and Sprint 44A gave Compliance a library of ready-made checks.

## Decision

1. **Five new built-in packs, as data** in `config/uwh.industry_packs` (ADR-0008):
   - `retail` (shops);
   - `hospitality` (restaurants, catering, guest houses);
   - `healthcare` (practices);
   - `education` (schools, ECD centres, training);
   - `manufacturing` (factories and workshops).
2. **What each pack has:** describing words, a wording preset (task / guest / patient / parent / work order), two job types with fields, starter workflows, its modules, what it doesn't do, first steps, suggested roles and routing words.
3. **Packs gain `checks`:** up to 12 keys from the Compliance library.
   - **PackShape** checks the shape, and a test checks every key exists.
   - **SetupApplier** adds them through a new Compliance contract, `ComplianceStarters::addStarters`, once the pack has switched Compliance on. Checks the company already has are skipped, so applying twice makes no copies.
   - **SetupAdvisor** names them in the plan via `starterNames`, so the owner sees them before anything happens.
   - **Module boundaries hold:** Setup never touches Compliance's tables (tests/Arch).
4. **A fix:** a pack's "not included" list (an array in every pack) is now shown in the plan. Before, only a string was read, so it never appeared.
5. **POPIA for sensitive industries:**
   - Healthcare's and education's first steps include recording how patients' health information and learners' information are kept.
   - The POPIA register flags health and children's information as special.

## Consequences

- A restaurant, shop, practice, school or factory describes itself and starts with the right words, forms, modules and checks, all changeable afterwards.
- Five more templates come in Sprint 45.

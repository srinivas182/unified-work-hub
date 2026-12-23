# Sprint 26C: Module framework finalised

- **Goal:** Freeze how modules declare themselves, and let owners see and choose what their company uses.
- **Status:** Done.
- **Done when:** A sample module installs, appears in Settings → Modules with its permissions and settings, and switches off cleanly; an owner understands what switching a module on means in one read.

Decision: [ADR-0065](../adr/0065-module-manifest-v1-and-company-modules.md). Format: [module manifest v1](../architecture/module-manifest.md). Review: [competitor review](competitor-reviews/sprint-26c-module-framework.md). Previews: [previews/sprint-26c](previews/sprint-26c/).

## Leader review (summary)

| Leaders do                                                                                    | Their gap                                                                                         | We built                                                                                                                                  |
| --------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------- |
| Shopify declared access; WordPress open hooks; Odoo per-database apps; Zoho One per-org apps. | Owners can't see what a module keeps; switching off deletes data (Odoo); settings differ per app. | Plain summary, what it keeps (personal marked) and can do; switch per company with data kept; needs handled; one generated settings form. |

## Verified

- **API:** registry tests (v1 fields, settings types and defaults, dependencies, cycles, every installed module in plain words); 5 feature tests (Settings → Modules in plain words; switching off blocks the API in one company only and keeps data, with dependencies; generated settings checked and followed by Leave; a sample module installs with no change to others; isolation). Full suite 611 passed; PHPStan level 8 clean.
- **Web:** menu hiding and the Modules page (explain, switch on with what it needs, generated settings, confirm before off). **Mobile:** the More menu hides modules switched off everywhere. 54 mobile tests pass.

## Rating

**10 / 10** on ease of use and against the leaders for this scope. Third-party modules come through the public API and webhooks in Sprint 45.

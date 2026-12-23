# ADR-0065: Module manifest v1 and switching modules per company

- **Status:** Accepted
- **Date:** 2026-12-23
- **Sprint:** 26C

## Context

Modules have declared themselves in `module.json` since ADR-0003, and the file has grown (permissions with labels, role defaults, audit events, actions, deployment roles). Before industry packs (Sprint 27) and packages (Sprint 29) build on it, the format needs freezing, and owners need to see and choose what their company uses. Leaders: Shopify extends through declared extension points and shows merchants what an app can access before install; WordPress hooks are flexible but plugins can touch anything and faults are hard to trace; Odoo installs apps per database, and uninstalling one deletes its data and the apps that depend on it. Gaps: owners can't see what a module keeps or can do, switching something off is destructive or all-or-nothing, and each module builds its own settings screen.

## Decision

1. **Manifest v1 is frozen** (`"manifest": 1`; any other version is refused). New required fields: `summary` (one sentence for owners, 160 characters at most), `icon`, `stores` (what it keeps, each marked personal or not, for POPIA). New optional fields: `depends_on`, `uses` (what it reads from other modules, in plain words) and `settings`. Every permission must have a plain label. The format is documented in [architecture/module-manifest.md](../architecture/module-manifest.md).
2. **Checked at boot:** dependencies must be installed, a core module can't depend on an optional one, and there are no cycles.
3. **Core or optional:** core modules are always on. Optional modules (Leave, Staff, Service desk, Quotes and invoices, Documents, Purchasing, Sales, Time) are on until an owner switches them off for a company (`organisation_company_modules`, company-scoped with RLS). Switching off hides the module (menus on web and phone, through `modules_off` on `/me`) and blocks its API for that company (`EnsureModuleOn`, added to every route of an optional module after the route's own middleware). **No data is deleted**; switching back on restores everything. Switching off is refused while a module that needs it is on; switching on also switches on what it needs, and says so.
4. **Settings forms are generated** from `settings` (boolean, number, text, choice; defaults; limits; help). Values are checked against the field and stored per company; modules read them through `App\Support\Modules\ModuleSwitches`. Leave is the first user ("who sees who's away").
5. **Settings → Modules** shows each module: summary, on/off, what it needs, what it keeps (personal marked), what it looks at, and who can do what. Changes need `organisation.company.manage` and are audited.
6. First-party modules only in v1; third parties come later through the public API and webhooks (Sprint 45). A new module installs by adding its folder; a test proves a sample module appears, saves settings and switches off with no change to others. `tests/Arch` keeps module boundaries.

## Consequences

- Industry packs and packages can turn modules on per company with the same switch.
- Listeners in optional modules check `ModuleSwitches::isOn` before acting (Leave's WhatsApp reply does).
- Routes without a company are blocked only when the module is off in every company the person can see; screens hide the module everywhere it's off.

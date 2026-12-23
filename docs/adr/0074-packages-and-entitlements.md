# ADR-0074: Packages and entitlements

- **Status:** Accepted
- **Date:** 2026-12-24
- **Sprint:** 29A

## Context

HQ already had packages with modules and features (Sprint 6), and Sprint 26C made modules switchable per company. Packages did not yet decide what a workspace could use, and they had no limits. Upgrades had no place to happen, and nothing stopped a screen from erroring when its module was off.

## Decision

1. **Packages in HQ** gain limits (most companies, most people, with guests free) and the number of days a customer may try a module from a bigger package (14 by default; 0 for none). Published versions still never change.
2. **HQ pushes the package to the cell** whenever a subscription changes. This is a signed call (`PUT /internal/v1/groups/{group}/entitlements`) carrying the modules, limits, status and the packages on sale. It applies at once, with no deploy. The cell keeps it in `organisation_entitlements` (group-scoped RLS). A workspace with no package (own hosting, early customers) may use everything.
3. **One check** (`Organisation\Contracts\Entitlements`):
   - A module outside the package is **locked**: `ModuleSwitches::isOn` says no whatever the switch says, so the menu, `EnsureModuleOn` and `/me` all agree.
   - **Its data is kept**, so downgrading never deletes anything.
   - `/me` lists locked modules with the package that has them.
   - Limits are checked when a company is added or a person invited; pending invitations count.
4. **Upgrade prompts at the point of need:**
   - Settings → Modules shows "In Growth · Try free for 14 days". Trying switches the module on for that company until the trial ends. Each module can be tried once.
   - A page whose module is off or locked shows a plain explanation and the next step, instead of an error.

## Consequences

- Moving to a bigger package is a change in HQ for now; self-service upgrades and payments arrive with 29B and 29C.
- Trials are kept in the cell and recorded in the audit log; HQ sees them through usage reports.

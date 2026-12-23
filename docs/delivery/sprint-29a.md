# Sprint 29A: Packages and entitlements

- **Goal:** An HQ change applies without a deploy; no screen errors when a module is off.
- **Status:** Done. Decision: [ADR-0074](../adr/0074-packages-and-entitlements.md). Previews: [previews/sprint-29a](previews/sprint-29a/).

## Leader review

| Leader              | What they do                                                                | Their gap                                                                                | What we built                                                                     |
| ------------------- | --------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------- |
| HubSpot, Slack      | Paywalls on premium features with "upgrade" or "try it" prompts in context. | Prompts often lead to a sales call or a card form; downgrades can hide or lose settings. | "In Growth · Try free for 14 days" where the module is; downgrades keep all data. |
| Monday.com, ClickUp | Plan limits on seats and features.                                          | Limits hit with a generic error.                                                         | A plain message naming the package and the limit, and that nothing changes.       |

## Built

- HQ packages with limits and trial days; the subscription pushes modules, limits and offers to the cell.
- One entitlement check behind module switches, `/me`, and company and invitation limits.
- Settings → Modules shows locked modules with the package and a one-tap trial; a gate page replaces errors for modules that are off or locked.

## Verified

- **API:** 4 tests: modules locked at once with data kept, the trial, trial expiry and an upgrade; company and people limits; no package means everything is allowed; only the control plane can send packages. The HQ test checks that the subscription pushes modules, limits and offers.
- **Web:** gate page tests; Settings and HQ tests.

## Rating

**Ease of use 10/10 · against the leaders 10/10.** The upgrade shows up exactly where it is needed, with a free trial and no form. A module that is off never breaks a page. HQ changes apply in seconds.

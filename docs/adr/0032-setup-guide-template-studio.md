# ADR-0032: Setup from a description, the built-in guide, template studio v1 and personal preferences

- **Status:** Accepted
- **Accepted:** 2026-12-22 by product owner (standing approval for Sprints 11–20)
- **Date:** 2026-12-22
- **Deciders:** Product owner, CTO/architect

## Context

Sprint 17: a company sets itself up from a few sentences. Done when: a new company goes from description to working in under a day, without help (milestone M3). Leaders build from a prompt: monday magic, Zoho's Zia App Builder, and Bitrix24's CoPilot setting up pipelines and fields. Odoo offers industry packages, but they need Enterprise, and some also need Studio. Common gaps: generated set-ups apply at once with little review, the industry data is not something a business can read, and the in-app help explains but doesn't act ([competitor review](../delivery/competitor-reviews/sprint-17-setup-guide.md)).

## Decision

- **Industry packs are data (ADR-0008)** in one shape, `App\Support\Packs\PackShape`, shared by the cells and HQ. A pack holds:
  - words that point to the industry, and company wording;
  - job types with fields, with an optional "Quoted" status set;
  - starter workflows, suggested roles, a dashboard, and routing words.
  - Built-in packs (in `uwh.industry_packs`): IT support and networks, apps and software, legal and professional services, construction, property management, transport and logistics, and general.
- **Setup module (cell):**
  - `POST setup/suggest` takes the owner's description. With AI switched on, Claude picks the pack and adds up to four fields and eight routing words, all validated. Without AI, the pack whose words appear most is chosen. The owner can pick another pack.
  - `POST setup/apply` applies only the parts the owner kept. Each part goes through the module that owns it, with the owner's own permissions (`CompanyWording`, `Jobs::defineJobType`, `WorkflowStarters`, `RoutingDrafts`). A part they may not change is reported as "not done", not forced.
  - Workflows are created as drafts (off) and only once per company.
  - Routing words become a rule that stays off, `proposed_by` the owner. Group owners and admins are told and approve it (`routing/rules/{id}/approve`).
  - Permission `setup.company.run`: company owners and admins, group admins.
- **AI drafts, humans approve (ADR-0011).** Nothing from the suggestion changes anything until the owner presses "Set it up", and nothing it creates runs until people switch it on.
- **The built-in guide (web):** help for the page you're on, searchable, limited to what you may do.
  - **Explain** says what a thing is and how to use it.
  - **Show me** points at the element on screen (`data-guide` targets).
  - **Take me there** opens the right page.
  - **Do it for me** says exactly what will happen and acts through the API only after "Yes, do it", for example a practice job or the "Urgent jobs" starter as a draft.
- **Guided tours per role** (owner, lead, staff) step through the menu. A tour is offered once to someone new; finishing or skipping it is saved in the person's preferences.
- **Template studio v1 (HQ):**
  - Industry-pack templates get a `content` field. HQ staff edit them by starting from a built-in pack, setting words, wording, dashboard and routing words, picking starter workflows, and editing job types as JSON with a live preview.
  - HQ saves a draft or publishes. Content is checked with `PackShape`. A change to a published pack makes a new version.
  - Cells read published packs from the control plane (`GET /internal/v1/templates/industry-packs`, signed) through `PackCatalogue`. The result is cached for 10 minutes and falls back to the built-in packs. A pack a cell can't use (for example an unknown starter) is skipped.
- **Per-company icons:**
  - The browser tab icon, phone home-screen app (web manifest) and bar colour follow the active company.
  - The icon is the company's logo, or a generated letter icon on its colour (`workspace/icon.svg`, `workspace/manifest.webmanifest`, public like logos per ADR-0018).
- **Personal preferences:**
  - Light, dark or the device's setting, a language, and tours done, stored in `home_preferences` (own-only RLS).
  - Dark colours come from `darkTheme` in the design tokens. Company brand colours stay.
  - Only en-ZA screens exist today. More languages are added per country.

## POPIA

The description the owner types is about their own business and goes to the AI provider only when AI is switched on (ADR-0030 terms: no training). No client data is sent. Preferences are personal settings visible only to the person.

## Consequences

- A new company gets words, forms, starters and invitations to send in minutes. It is working (jobs with its own details, a starter tested and switched on) the same day.
- HQ can improve packs without a release, and every cell gets the new version.
- Some screens still use fixed light colours in dark mode (badges, highlights). They will be moved to tokens as screens are touched.
- Mobile gets the guide, tours and dark mode in a later sprint (carried forward).

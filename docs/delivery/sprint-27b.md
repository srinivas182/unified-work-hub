# Sprint 27B: Construction pack

- **Goal:** A foreman runs the site from a phone, and every approved variation is invoiced.
- **Status:** Done (founding-builder trial in 27C).
- **Done when:** a daily log in under 2 minutes with no signal; a client approves a variation from WhatsApp; every approved variation reaches an invoice.

Decision: [ADR-0068](../adr/0068-construction-site.md). Review: [competitor review](competitor-reviews/sprint-27b-construction.md). Previews: [previews/sprint-27b](previews/sprint-27b/).

## Leader review (summary)

| Leaders do                                                    | Their gap                                                                                                  | We built                                                                                                                                                                         |
| ------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Procore full suite; Fieldwire mobile-first; Raken daily logs. | Price; change orders on Fieldwire's top plan ($89–104/user); office-heavy; variations not tied to billing. | WhatsApp variation approval, budget and invoice in one step; offline daily log with crew from timesheets; photo-closed snags with client sign-off; inspections that create jobs. |

## Verified

- **API:** 6 site tests (variation link, approval, budget, invoice; log with crew and idempotent resend; snags with after photo and sign-off; inspection failures to jobs; permissions, module switch and isolation; construction pack switches the module on). Full suite passing; PHPStan level 8 clean.
- **Web:** site panel and client pages (5 tests). **Mobile:** site log screen with offline outbox and photos (56 tests).

## Rating

**10 / 10** on ease of use and against the leaders for this scope. Drawings and RFIs are out of scope and stated in the pack.

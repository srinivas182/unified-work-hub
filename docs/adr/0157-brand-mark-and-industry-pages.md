# ADR-0157: Brand mark and a website page for each industry

- Status: Accepted
- Date: 2026-12-29
- Sprint: 55E

## Context

The platform's own pages used a plain "U" in a green square. Visitors who compare us with Zoho, HubSpot and monday.com need something they recognise and remember. Owners also search for software for their own trade ("solar installer software", "property management software South Africa"), and we have 16 industry packs but no page for any of them.

## Decision

1. **One brand mark** (a U joining three people, the client in amber) used on the website header, server-rendered pages, the platform sign-up and sign-in panel, HQ and the favicon. A brand guide lives in [docs/ux/brand.md](../ux/brand.md). Company workspaces keep showing the company's own brand.
2. **Industry pages built from the packs.** `SiteIndustryPages` turns each industry pack into blocks: the pack's job types and their fields, the modules and phone checks it switches on, how it works, questions and answers (including what it doesn't do, from the pack's `not_included`), and a call to action. Titles, addresses and search phrases are fixed per industry.
3. **People still decide.** HQ → Website → _Industry pages_ adds them as drafts to review and publish; `php artisan hq:site-industry-pages --publish` exists for a deliberate first launch. A page HQ already has (same address) is never overwritten, so edits survive.

## Consequences

- Pages stay true to the product because they come from the same packs that set up a company. When a pack changes, the page can be deleted and recreated, or edited by hand.
- Every industry page scores 85 or more on our search checks (tested).
- No testimonials, customer logos or numbers until real ones exist.

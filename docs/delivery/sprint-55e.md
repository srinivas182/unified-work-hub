# Sprint 55E: Brand identity and a page for each industry

- **Goal:** a mark and brand people remember, used everywhere that is ours, and a search-ready page for each of the 16 industries.
- **Status:** Done.
- **Decision:** [ADR-0157](../adr/0157-brand-mark-and-industry-pages.md). Brand guide: [docs/ux/brand.md](../ux/brand.md).

## Leader review

| Leader     | What they do                                                                                                | Their gap                                                                                      | What we built                                                                                                                       |
| ---------- | ----------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------- |
| Zoho One   | "Operating system for business", 45+ apps, 30 days free with no card; customer stories filtered by industry | Industry is a filter on case studies, not a page that shows what you get set up for your trade | A page per industry built from the pack that sets the company up: its job types and fields, checks, modules, and what it doesn't do |
| HubSpot    | Strong, consistent brand (sprocket, orange) across site, app and share images                               | Generic for SMEs outside the US; no South African trades                                       | One mark across website, sign-up, HQ and share images; South African wording, rand, SARS, BCEA                                      |
| monday.com | Bright, playful brand and template pages per use case                                                       | Templates are boards to fill in, not a set-up that already knows the trade                     | "See your hub in a minute": the industry page leads straight to a hub set up for that trade                                         |

## Built

- **Brand mark:** a U joining three people (your team, your companies, and the client in amber). `BrandMark` in the web app, `SiteRenderer::MARK` on server-rendered pages; on the website header, platform sign-up and sign-in panel, HQ sign-in and side menu, phone HQ bar, and the favicon. Company workspaces keep the company's own brand.
- **Brand guide:** name, tagline (_Every request. Every company. One hub._), mark rules, colours, type and voice.
- **16 industry pages** from the packs: IT support, software teams, attorneys and accountants, construction, property, logistics, retail, hospitality, healthcare, schools and ECD, manufacturing, wholesale, security, facilities and cleaning, farming, solar and electrical. Each with a hero, why it matters, job types with their fields, modules included, phone checks, how it works, questions and answers (including what it doesn't do), and a call to action.
- **HQ → Website → Industry pages** adds them as drafts to review and publish; `php artisan hq:site-industry-pages --publish` for a deliberate launch. Pages HQ already has are left alone.

## Verified

- All 16 pages pass the block checks and score 85 or more on the search checks; titles 30 to 60 characters.
- Only site people can add them; a second run adds nothing and keeps edits; the command publishes and the page is served with structured data and the mark.
- The mark has no scripts; the website, sign-up and HQ show it; company sign-in pages still show the company.
- Web: the industry button adds drafts and says how many.

## Ratings

| Measure                        | Before | After |
| ------------------------------ | ------ | ----- |
| Brand recall against leaders   | 4/10   | 8/10  |
| Industry pages against leaders | 0/10   | 8/10  |

To reach 9 and above: real customer stories per industry once the pilot gives them (with permission), and photos of South African teams we have the rights to.

## Previews

- [Website header](previews/sprint-55e/sprint-55e-1-website-header.png)
- [Sign-up with the mark](previews/sprint-55e/sprint-55e-2-sign-up-brand.png)
- [Solar and electrical installers page](previews/sprint-55e/sprint-55e-3-industry-page.png)
- [HQ with the mark and the industry pages button](previews/sprint-55e/sprint-55e-4-hq-brand-and-industry-button.png)

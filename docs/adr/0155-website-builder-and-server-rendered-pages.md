# ADR-0155: Website builder in HQ, with server-rendered pages for search and answer engines

- **Status:** Accepted
- **Date:** 2026-12-29
- **Sprint:** 55C

## Context

The website must be visible in South African search within one or two quarters, and HQ must add pages and posts without developers. The web app is a single-page app: Google can run its scripts, but many crawlers and most AI answer engines (ChatGPT, Claude, Perplexity) read only the HTML they receive. Pages that need JavaScript to show their words are close to invisible to them.

## Decision

1. **Pages are data built from blocks** (hero, text in Markdown, feature cards, numbered steps, big numbers, questions and answers, call to action), stored in `hq_site_pages` on the control plane, like workflows and industry packs (ADR-0008). `SiteBlocks` checks every block, whoever wrote it: known types only, length limits, tags stripped, links relative or https only.
2. **The control plane renders complete HTML** (`SiteRenderer`) at `/solutions/{slug}`, `/blog` and `/blog/{slug}` on the shared address. The edge (and the single-server router) send those paths, `/sitemap.xml`, `/robots.txt` and `/llms.txt` there. Each page has:
   - its own title, description, canonical address, Open Graph and Twitter tags;
   - JSON-LD: Organization, BreadcrumbList, WebPage or BlogPosting, and FAQPage from its questions;
   - all words in the HTML, no script needed, with an inline stylesheet and a strict content security policy.
     Markdown is rendered with raw HTML stripped and unsafe links removed.
3. **Answer engines are welcome.** `robots.txt` allows everyone, AI crawlers named; `llms.txt` lists the published pages in plain words. Workspaces stay private: their `robots.txt` disallows everything and their pages carry `X-Robots-Tag: noindex`.
4. **HQ → Website** (ability `site.manage`, owners and admins): list with review, draft and published counts and a search score per page; an editor with the blocks, colours per block, and a live preview that is the exact HTML visitors get; plain checks for search and AI answer readiness (title and description length, readable address, one main heading, length, questions and answers, a call to action, the main search phrase in title and opening).
5. **Nothing is public until a person publishes it**, including AI drafts (55D, ADR-0011). Every create, change, publish, unpublish and rejection is in the HQ audit log.

## Alternatives considered

- **Pre-rendering the single-page app for bots** (dynamic rendering): two versions of every page, and Google describes it as a workaround. Rejected.
- **A separate CMS (WordPress, Webflow):** a second system to secure, host and keep in step, outside POPIA hosting. Rejected.
- **Server-side rendering of the whole React app:** a large change to the app for marketing pages only. Can come later for the home page.

## Consequences

- The home page stays in the web app, with its FAQ structured data (55A). Builder pages and the blog are fully server-rendered.
- `SecurityHeaders` now keeps a policy a response sets itself, so the website pages can allow their inline styles.

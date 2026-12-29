# Sprint 55C: Website builder in HQ, found by search and AI answers

- **Goal:** HQ adds pages and blog posts without developers, and every page is ready for Google and for AI assistants.
- **Status:** Done.
- **Decision:** [ADR-0155](../adr/0155-website-builder-and-server-rendered-pages.md).

## Leader review

| Leader                      | What they do                                       | Their gap                                                                     | What we built                                                                                         |
| --------------------------- | -------------------------------------------------- | ----------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------- |
| Webflow / WordPress + Yoast | Visual pages, SEO fields and a traffic-light score | A second system to host, secure and keep in step; plugins for structured data | Built into HQ: blocks, colours, live preview, plain checks, structured data and sitemap automatically |
| HubSpot CMS                 | Pages and blog with SEO recommendations            | Paid add-on; recommendations aimed at Google only                             | Checks for AI answers too (questions and answers, clear headings), `llms.txt`, AI crawlers welcome    |
| Zoho Sites                  | Simple builder in the Zoho suite                   | Generic templates; pages rendered with scripts                                | Server-rendered HTML that every crawler reads, in our brand, with calls to action in every block      |

## Built

- **Blocks:** hero, text (Markdown), feature cards, numbered steps, big numbers, questions and answers, call to action; five colours.
- **HQ → Website:** counts and an average search score; tabs for waiting, drafts and published; an editor with a live preview that is exactly what visitors and search engines get; search and AI-answer checks with hints; publish, unpublish and "Don't use" for AI drafts.
- **Public pages** at `/solutions/{slug}`, `/blog`, `/blog/{slug}`: full HTML, titles, descriptions, canonical, share tags and image, JSON-LD (Organization, BreadcrumbList, WebPage or BlogPosting, FAQPage), strict content security policy.
- **`/sitemap.xml`, `/robots.txt` (AI crawlers welcome), `/llms.txt`**; workspaces disallowed and `noindex`.
- **Brand basics:** favicon, app icon and a share image for every page.
- Routing in the edge and the single-server router; the router also now blocks `/internal/` on every address.

## Verified

- Building, previewing and publishing; support staff kept out; unpublished pages answer 404; published pages carry the headings, structured data, canonical and `index`; Markdown can't inject scripts or `javascript:` links.
- Blocks that don't fit and unsafe links are refused; tags are stripped from titles.
- The search checks score a page plainly.
- Sitemap, robots, `llms.txt` and the blog list only published pages.
- Edge: website paths go to the control plane; workspaces are kept out of search. Router config validated with Caddy and tested with stand-in servers.
- Web: the website list and approving an AI draft.

## Rating

**Ease of use 9/10 · against the leaders 9/10.**

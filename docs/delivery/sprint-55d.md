# Sprint 55D: AI content engine for South African searches

- **Goal:** two pages and two blog posts drafted every morning about what South African owners search for, each built from colourful blocks with a call to action, and approved in HQ before going live.
- **Status:** Done.
- **Decision:** [ADR-0156](../adr/0156-ai-content-engine.md).

## Leader review

| Leader                                               | What they do                                                                                        | Their gap                                                                       | What we built                                                                                                      |
| ---------------------------------------------------- | --------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------ |
| HubSpot Breeze content agent and blog research agent | Topic ideas, SEO blog drafts, scheduling in Breeze Studio; advanced features in premium Content Hub | Paid premium tier; generic voice; no idea what our product can truthfully claim | Built in, grounded in a fixed list of what the product does, South African voice and examples, no invented numbers |
| Jasper, Surfer and similar AI writers                | Long-form drafts scored against keywords                                                            | Separate tools; copy and paste into the site; volume-first                      | Drafts land in our own editor as blocks with the search score, preview and approve in one place                    |
| Auto-publishing AI sites                             | Hundreds of pages a day                                                                             | Google's scaled-content-abuse policy targets many low-value pages, AI or human  | Capped per day, nothing goes live without a person, rejected-draft notes steer the next drafts                     |

## Built

- **`hq:draft-site-content`**, every day at 05:30 South African time on one server: drafts up to the day's numbers (default 2 pages and 2 blog posts), never twice in a day, and emails the reviewers.
- **Topic queue** seeded with 16 South African topics (WhatsApp chaos, VAT201, BCEA leave, job cards, late payments, several companies, load-shedding, POPIA, approvals, payroll, and six landing pages); the AI suggests more when fewer than six are waiting.
- **The writer** keeps to the product facts, writes plain South African English for owners, helps the reader first, and never invents statistics, customers, quotes, prices or legal advice. Drafts are block JSON (hero, text, cards, steps, questions and answers, call to action) in one of five colours.
- **Safety:** drafts go through the same block checks as people's pages; unsafe button links become `/sign-up`; an unreadable answer is dropped and the topic stays queued; notes from "Don't use" are passed to the next drafts.
- **Off until launch:** the morning run starts switched off (decided 29 December 2026); “Draft now” still works for testing.
- **HQ → Website → Content engine:** on/off switch, pages and posts a day, guidance for the writer, the topic queue (add, remove, "suggested" marks), and "Draft a blog post now" / "Draft a page now" that open the new draft in the editor.

## Verified

- Settings and topics only for people with `site.manage`; numbers over 10 refused; tags stripped from guidance.
- A draft is saved as an AI draft waiting for review, links cleaned, and stays off the public site until approved.
- The morning run makes four drafts, nothing more on a second run, one email, and nothing when switched off or without an AI key.
- A bad answer is kept out with the topic still queued; rejected notes reach the next prompt.
- Web: the panel shows the plan, opens the queue and switches off.

## Privacy

The writer gets the topic, HQ's guidance, the product facts and recent titles only. No customer or personal data.

## Ratings

| Measure                               | Before | After |
| ------------------------------------- | ------ | ----- |
| Ease of use (HQ)                      | n/a    | 9/10  |
| Against leaders (HubSpot, AI writers) | n/a    | 8/10  |

The gap to a 10: search results data (which pages people actually find) needs Google Search Console, which can be connected once the site is live.

## For Muzi

- Add the AI key under HQ → Platform keys → AI, then open Website → Content engine.
- Plan about 20 minutes each morning to check the four drafts: fix any fact, add one real example, then approve. Search engines reward pages that help people, so checked pages beat volume.
- Visibility from new pages usually builds over months, not days; we have not measured any ranking yet.

## Previews

- [Content engine in HQ](previews/sprint-55d/sprint-55d-1-content-engine.png)
- [A blog post as the engine drafts it, desktop](previews/sprint-55d/sprint-55d-2-ai-blog-draft.png) and [phone](previews/sprint-55d/sprint-55d-3-ai-blog-phone.png). This example was written by hand in the engine's block format to show the design; it is not output from a live AI call.

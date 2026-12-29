# ADR-0156: AI content engine with people approving every page

- Status: Accepted
- Date: 2026-12-29
- Sprint: 55D

## Context

Unified Work Hub is new in the South African market. To be found by owners searching on Google and asking AI assistants, the public site needs many useful pages about the problems they search for: WhatsApp chaos, VAT201, BCEA leave, job cards, late payments, load-shedding. The owner asked for two pages and two blog posts every day.

Google's spam policies treat "scaled content abuse" (many pages made mainly to rank, with little value, whether by people or AI) as spam, and its guidance on AI content says what matters is that content is helpful and made for people. ADR-0011 already says AI output never takes effect without a person.

## Decision

1. **A daily control-plane command** `hq:draft-site-content` runs at 05:30 South African time (`onOneServer`, `withoutOverlapping`). It drafts today's pages and blog posts up to the numbers set in HQ (default 2 and 2, at most 10 each). Running twice in a day makes nothing more.
2. **Drafts only.** Every AI draft is saved with `source = ai` and `status = review`. Nothing the engine writes is published until a person with `site.manage` chooses _Approve and publish_ in the editor (ADR-0155). People who review get one email each morning.
3. **A topic queue** (`hq_site_topics`), seeded with 16 South African topics. HQ adds and removes topics; when fewer than six are waiting, the AI suggests more, marked "suggested".
4. **Grounded writing.** The writer's instructions hold a fixed list of what the product really does and forbid invented statistics, customers, quotes, testimonials, awards, prices or legal advice. It must help the reader first and keep tax and labour points general.
5. **Same checks as people.** Drafts go through `SiteBlocks::normalise` (field limits, Markdown without raw HTML) and the search checks. Unsafe button links are replaced with `/sign-up`; an unreadable answer is discarded and the topic stays queued.
6. **Learning from "Don't use".** Notes from rejected drafts are passed to the next drafts as things to avoid.
7. **Off until launch.** The engine starts switched off; HQ tests it with “Draft now” and switches the morning run on at go-live.
8. **Settings live in platform settings** (`site.engine.*`): on/off, numbers a day, and free-text guidance. The AI key is HQ's own (Platform keys → AI).

## Privacy (POPIA)

The writer receives only the topic, HQ's guidance, the product facts and recent page titles. No customer or personal data is sent.

## Consequences

- Volume is capped by people's review time, on purpose: quality over quantity protects the domain's standing.
- If no one reviews, drafts pile up but nothing goes live. The HQ Website page shows how many are waiting.
- Visuals come from the block design (tones, cards, steps, questions), not generated images, so there are no image rights or misleading pictures to worry about.

## Alternatives considered

- **Auto-publish AI pages:** rejected; against ADR-0011 and risky under Google's scaled-content policy.
- **Fewer, longer human-only pages:** still possible at any time; the engine only adds drafts.

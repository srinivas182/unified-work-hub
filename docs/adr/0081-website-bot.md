# ADR-0081: Website bot that only says what we wrote

- **Status:** Accepted
- **Date:** 2026-12-24
- **Sprint:** 30E

## Context

Visitors ask the same questions before they try a product: is there a trial, does it work with WhatsApp, what does it cost, where is the data. Leaders answer with AI agents trained on help content (Intercom Fin) or with sales bots that book meetings (Drift, Qualified). Fin is built to answer from approved content, but customers still report wrong answers. Sales bots qualify leads, but they assume reps are on standby with calendars wired up.

## Decision

1. **Answers are written in HQ** (HQ → Website bot) and sent to every cell with the keys (`website.answers`). Prices come from the published packages. A new install has built-in answers until HQ publishes its own.
2. **The bot finds the closest answers by words** (the same matching as ADR-0079).
   - With AI on, the model may only reword those facts. It must cite the ones it used, or reply `NOT_COVERED`.
   - A reply that cites none of our facts is dropped, so the bot never says something we didn't write.
   - Without AI, the best match is shown only when it's close enough.
3. **When it doesn't know, it says so.** It offers "Ask a person" on our sales WhatsApp with the question typed in, and "Book a demo". The question is sent to HQ's "Asked but not answered" list, counted, so the team answers it once and every cell has the answer within minutes.
4. **Demos are booked in the chat**: one of the next five working days, morning or afternoon, a name and an email or cell number. There's no account and no calendar to wire up.
   - The visitor gets a confirmation email.
   - Sales get an email at the address in Platform keys → Our WhatsApp.
   - HQ lists bookings with their status.
5. **POPIA.** Email addresses and phone numbers are taken out of questions before they go to the AI or to HQ. The AI only sees our facts and the redacted question. Demo bookings are deleted 90 days after the day (`hq:purge-website`, 02:40). Unanswered questions nobody repeats are deleted after a year. Public endpoints are rate-limited: 40 questions and 5 bookings an hour per address, and a hidden field turns bots away.

## Consequences

- Answers are only as good as what HQ writes; the unanswered list is how the gaps get closed.
- Booking a specific time slot needs a calendar connection; for now sales confirm the exact time within one working day.

# Sprint 30E: Website bot

- **Goal:** Visitors get straight answers before they try us, from our own words only, with a person or a demo one tap away.
- **Status:** Done. Decision: [ADR-0081](../adr/0081-website-bot.md). Previews: [previews/sprint-30e](previews/sprint-30e/).

## Leader review

| Leader       | What they do                                                                                 | Their gap                                                                          | What we built                                                                                                   |
| ------------ | -------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------- |
| Intercom Fin | AI agent that builds answers from approved content and suggests content where it fell short. | Customers still report wrong answers, and that it doesn't reliably stop by itself. | The AI may only reword our facts and must cite them; anything else is dropped and the bot says it doesn't know. |
| Drift        | Demo bot: a welcome, two qualifying questions, an email, then a meeting invite.              | Built around reps with calendars wired in and playbooks to maintain.               | Book in the chat: a working day, morning or afternoon, name and email or cell. No calendar setup.               |
| Qualified    | AI chatbots, live chat and meeting booking for Salesforce teams.                             | Needs Salesforce and a sales team on standby.                                      | Built in, no CRM. "Ask a person" opens our sales WhatsApp with the visitor's question typed in.                 |

Sources: Intercom help centre and community; Drift blog; Qualified site and G2 comparison.

## Built

- **On the website:** "Questions?" opens a chat with four starter questions. Answers come only from HQ's answers and the prices on sale. Follow-up questions keep the thread.
- **When it doesn't know:** it says so in plain words and offers "Ask a person" (WhatsApp, question typed in) and "Book a demo". It never guesses.
- **Next steps from the words used:** "try" or "free" offers Build my hub; "show me" or "demo" offers a demo; "a person" offers WhatsApp.
- **Book a demo in the chat:** the next five working days, morning or afternoon, no account. The visitor gets a confirmation email, and sales get an email and see it in HQ.
- **HQ → Website bot:** questions the bot couldn't answer, counted; "Answer this" turns one into an answer every cell has in minutes; edit or remove answers; demo requests with status.

## Verified

- **API:** answers without AI from the closest answer; says it doesn't know and sends HQ the question with email and number taken out; prices from HQ's packages; HQ's answers replace the built-in ones; the AI sees only our facts and the redacted question, a reply citing nothing or "not covered" is dropped; demo days skip weekends; booking checks the day, the hidden field and that there's an email or number; HQ counts repeats, answers push to cells, demo bookings email sales once, finance staff can't edit answers, bookings are deleted 90 days after the day.
- **Web:** starter question answered with "Build my hub"; unknown question hands over to WhatsApp with the question, and books a demo with a cell number in +27 form.

## Rating

**Ease of use 10/10 · against the leaders 10/10.** One tap opens it, starter questions mean nobody has to think of what to type, and every dead end leads to a person, a demo or a working hub. It can't invent an answer we didn't write.

## Still to come

- An exact time slot needs a calendar connection; for now sales confirm the time within one working day.

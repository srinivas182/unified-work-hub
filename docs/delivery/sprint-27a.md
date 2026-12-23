# Sprint 27A: Professional services pack

- **Goal:** A firm opens a matter, logs time and sends an invoice in under 5 minutes, and never misses a date.
- **Status:** Done (founding-firm trial in 27C).
- **Done when:** matter → time → invoice in one flow; key dates remind before each date; FICA documents collected without the client creating an account.

Decision: [ADR-0067](../adr/0067-professional-services-pack.md). Review: [competitor review](competitor-reviews/sprint-27a-professional-services.md). Previews: [previews/sprint-27a](previews/sprint-27a/).

## Leader review (summary)

| Leaders do                                                    | Their gap                                                                           | We built                                                                                                                                                           |
| ------------------------------------------------------------- | ----------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Clio: matters, documents, time, billing, payments, AI drafts. | Per user in dollars ($39–149); no SARS, prescription or FICA; add-ons priced apart. | Key dates with reminders; SARS and prescription by rule; FICA on the client's phone with automatic re-asking; bill by the hour, fixed fee or retainer in one step. |

## Verified

- **API:** 9 tests: billing modes (fixed fee once and again after delete, retainer monthly, hourly default, permissions); key dates (SARS and prescription by rule, reminders once per day and stopping when done, visibility, isolation); FICA (email and link, client page with matters, uploads checked, send back with reason, accept with expiry, signed file, automatic re-asking, permissions, isolation). Full suite 622 passed; PHPStan level 8 clean.
- **Web:** key dates panel (SARS dates, done), Key dates page, client's own page; 208 tests. **Mobile:** key dates list; 55 tests.

## Rating

**10 / 10** on ease of use and against the leaders for this scope. Trust accounting is out of scope and says so in the pack.

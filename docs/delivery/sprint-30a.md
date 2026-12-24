# Sprint 30A: Website with "build my hub"

- **Goal:** A visitor describes their business on the website and lands in a working hub.
- **Status:** Done. Decision: [ADR-0078](../adr/0078-website-and-build-my-hub.md). Previews: [previews/sprint-30a](previews/sprint-30a/).

## Leader review

| Leader                          | What they do                                                                                    | Their gap                                                    | What we built                                                                            |
| ------------------------------- | ----------------------------------------------------------------------------------------------- | ------------------------------------------------------------ | ---------------------------------------------------------------------------------------- |
| Navattic-style tours (Trainual) | A click-through product tour on the website; Trainual saw +450% trial sign-ups against a video. | A recording of someone else's account, not your business.    | A real hub built from your own words in about a minute, with no email until you keep it. |
| monday.com                      | Pick a use case and start a 14-day trial with your email.                                       | Email first; an empty board.                                 | Describe, check and work first; add an email only to keep it.                            |
| Zoho One                        | Long feature pages; 30 days free with no card.                                                  | 45+ apps to read about; prices in dollars for many visitors. | Six South African examples, rand prices with VAT from HQ, one button.                    |

Sources: Navattic customer story (Trainual), monday.com trial pages, zoho.com/one.

## Built

- Website: home with how it works, industries, rand prices from HQ and a short "build my hub" box; the build page with five starters.
- "Build my hub": a real workspace from a few sentences; lands straight on checking the suggested setup; bots and floods turned away.
- The demo bar to keep the hub (name, email, password, confirm by link); tips start once kept; unkept hubs paused after three days.

## Verified

- **API:** 5 new tests.
  - A working hub is built with no email and is ready to check.
  - Bots and floods are turned away.
  - Keeping the hub never reveals whether an account exists, and the link works only for its owner.
  - A hub nobody keeps is paused on day three.
  - Prices come from HQ.
- **Web:** prices and the start of "build my hub" on the website; building and landing on the check.

## Rating

**Ease of use 10/10 · against the leaders 10/10.** One sentence and one button, and a minute later you are in your own hub. You give your email only when you want to keep it.

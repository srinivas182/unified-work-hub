# Sprint 30B: Our own WhatsApp sales and support

- **Goal:** Anyone can reach us on WhatsApp from the website or the app, and we answer from our own inbox and service desk.
- **Status:** Done. Runbook: [operations/our-whatsapp-sales-and-support.md](../operations/our-whatsapp-sales-and-support.md). Previews: [previews/sprint-30b](previews/sprint-30b/).

## Leader review

| Leader                       | What they do                                                                             | Their gap                                                                 | What we built                                                                                  |
| ---------------------------- | ---------------------------------------------------------------------------------------- | ------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------- |
| GetButton-style chat buttons | One website button to WhatsApp and other messaging channels, managed from one dashboard. | The chat ends up on someone's phone: no shared inbox, tickets or targets. | The button opens our number, answered from our own shared inbox with tickets and time targets. |
| Wazap-style link rotation    | One WhatsApp link that rotates new clicks round the team's own numbers.                  | Conversations stay on individual phones; nobody sees the whole picture.   | One number, one shared inbox; in-app help says which workspace it is, so we never ask.         |

Sources: Capterra South Africa (GetButton, Wazap).

## Built

- HQ → Platform keys → Our WhatsApp: sales number, support number, hours; sent to every cell.
- Website: "WhatsApp us" in the menu and a floating button; questions before sign-up go to sales, or to support when there's no sales number.
- In the app: a "Help on WhatsApp" link that opens our support number with the workspace name and address typed in, showing our hours.
- Runbook for answering from our own inbox and service desk.

## Verified

- **API:** numbers shown only when set and valid; support stands in for sales; `/me` gives the support number; HQ checks the format and sends both to every cell.
- **Web:** the website's WhatsApp link with its first line typed in.

## Rating

**Ease of use 10/10 · against the leaders 10/10.** One tap from anywhere opens a chat, already saying who you are. We answer from the same inbox and service desk we sell, so every rough edge gets felt and fixed.

## Still to come

- Getting-started tips on WhatsApp (29B) go out from our number once Meta approves the template.
- Sign-up by cell number with a code waits for Meta's authentication template.

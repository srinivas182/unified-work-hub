# Sprint 21D: Inbox to lead, and follow-ups on WhatsApp

- **Goal:** No enquiry gets lost: a message becomes a lead in one tap, and nobody forgets to follow up.
- **Status:** Done.
- **Done when:** An email or WhatsApp becomes a deal with its client in one tap after checking the suggestion, and the owner is reminded on WhatsApp with buttons.

Competitor review: [sprint-21d](competitor-reviews/sprint-21d-inbox-to-lead.md). Previews: [previews/sprint-21d](previews/sprint-21d/). Builds on [ADR-0044](../adr/0044-client-page-and-timeline.md) and [ADR-0045](../adr/0045-sales-board-and-module-actions.md); AI drafts, humans approve ([ADR-0011](../adr/README.md)).

## Leader review (summary)

| Leaders do                                                                                                                                             | Their gap                                                                                           | We built                                                                                                                               |
| ------------------------------------------------------------------------------------------------------------------------------------------------------ | --------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------- |
| HubSpot: inbox logging rules and WhatsApp (both in beta), AI suggested updates. Zoho and Pipedrive: leads from forms and email, WhatsApp as an add-on. | Retyping messages into deals, WhatsApp bolted on, reminders that don't reach people where they are. | "Make a lead" with an AI suggestion you check, a client found by email or number, and WhatsApp reminders with Done / Tomorrow buttons. |

## Delivered

- **API:**
  - a Leads contract in Sales (`draft`, which never saves, and `create`);
  - inbox lead draft and create endpoints, with the conversation remembering its deal;
  - WhatsApp follow-ups with buttons (template `uwh_sales_follow_up`, set in the config file);
  - presses checked against the owner's verified number;
  - "Remind me tomorrow" holds until then;
  - inbox actions published for My Buddy.
- **Web:** a "Make a lead" button on conversations, with a form showing the suggestion, an "On the sales board" chip once added, and deals on the client's page.

## Verified

- **API:** 466 tests, including:
  - the suggestion without AI (subject, sender, "R38 000");
  - the AI suggestion never saving;
  - one tap adding the deal and the client, found by email next time;
  - no second lead from the same message;
  - only deal managers adding leads;
  - WhatsApp reminders with buttons, another number refused, and "tomorrow" holding.
- **Web:** checking and changing the suggestion before adding it.

## Rating (ease of use / against the leaders)

**9 / 9.**

- **Why:** one tap from message to deal, with the AI's suggestion shown and checked, and reminders on WhatsApp, which the leaders are only now getting in beta.
- **Not 10:** web forms and the website bot (Sprint 30) will feed leads too, and the WhatsApp template has to be approved once in Meta for each group.

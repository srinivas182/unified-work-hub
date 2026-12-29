# Sprint 56A: HQ menu in groups and one Integrations page

- **Goal:** HQ that is easy to find your way around, and every outside service connected by following steps on one page, with a test for each.
- **Status:** Done.
- **Decision:** [ADR-0158](../adr/0158-email-sending-set-in-hq.md).

## Leader review

| Leader                    | What they do                           | What we built                                                                                         |
| ------------------------- | -------------------------------------- | ----------------------------------------------------------------------------------------------------- |
| Zoho One admin panel      | Settings grouped by area with a search | HQ menu in seven groups that fold away, remembered per person                                         |
| HubSpot connected apps    | A card per app with connect status     | A card per service with Connected, Needs attention or Not set up, and the last test's message         |
| Shopify payments settings | Step-by-step provider set-up           | Numbered steps to get each key, a link to the right provider page, checks on what you paste, and Test |

## Built

- **Menu groups:** Customers, Sales and growth, Launch, Product, Platform, Security, Me. Each heading folds away and the menu stays in place while the page scrolls. People only see what their role allows.
- **Integrations** (was Platform keys), in sections: AI and voice, Payments, WhatsApp email and notifications, Sign-in with Microsoft and Google, Bot protection, Your business details, Platform. Counts at the top; each card shows its status and opens to the steps, the keys and Test.
- **Email sending** is set in HQ: SMTP server, port, login, key and send-from. Test sends a real email to you and explains any failure in plain words. The control plane and every cell use it straight away.
- **Last test kept:** a card stays "Needs attention" until a later test passes.
- Rewards and Cell building can now be saved from the page (they couldn't before), and user-facing text says Integrations instead of Platform keys.

## Verified

- Email: wrong server or address refused; saved keys reach the cells and the control plane; Test sends to the signed-in person; the card turns Connected.
- Categories and status come back for every card; only HQ admins can see or change them.
- Web: the sections, status and last test show; a menu group folds away; a card opens to its steps.

## Ratings

| Measure                           | Before | After |
| --------------------------------- | ------ | ----- |
| Finding a page in HQ              | 5/10   | 9/10  |
| Connecting a service without help | 6/10   | 9/10  |

## Previews

- [Integrations](previews/sprint-56a/sprint-56a-1-integrations.png)
- [Steps on a card](previews/sprint-56a/sprint-56a-2-email-setup.png)
- [Menu in groups](previews/sprint-56a/sprint-56a-3-menu.png)

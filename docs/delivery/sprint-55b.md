# Sprint 55B: Account pages that feel like the product

- **Goal:** sign-in, sign-up, forgot password, invitations and HQ sign-in in the same modern style as the website.
- **Status:** Done.

## Leader review

| Leader         | What they do                                                              | Their gap                                                    | What we built                                                                                                               |
| -------------- | ------------------------------------------------------------------------- | ------------------------------------------------------------ | --------------------------------------------------------------------------------------------------------------------------- |
| Zoho / HubSpot | Split sign-in: form on one side, a product or campaign panel on the other | The panel is often an advert, even on a customer's own login | A panel that says what's waiting for you; on a company's own address it wears the company's colours and never advertises us |
| Slack / Notion | Large, calm fields; sign in with Google or Microsoft first                | Little reassurance about safety                              | Trust line on every page: two-step sign-in, hosted in South Africa, POPIA                                                   |

## Built

- **Account pages** (sign-in, enter your code, sign-up, confirm, find your workspace, forgot and choose a password, invitations and invite links): the form on the left, and on wide screens a panel on the right for each step: what's waiting today, how sign-up works and its promises, or that a reset is safe.
- **Company addresses** show the company's colour and name in the panel, with no Unified Work Hub marketing.
- **HQ sign-in and set-up** in the same layout, with how HQ stays safe: two-step or passkey, 30-minute sign-out, audit log, no access to customer records.
- Roomier fields, clear focus rings and a bolder main button on every account page.

## Verified

Auth and HQ tests pass; typecheck, lint and build pass. Previews in [previews/sprint-55b](previews/sprint-55b/).

## Rating

**Ease of use 9/10 · against the leaders 9/10.**

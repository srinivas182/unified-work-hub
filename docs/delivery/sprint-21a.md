# Sprint 21A: The Integrations hub

- **Goal:** Every connection (email, WhatsApp, calendars, payments, sending email) lives on one Integrations page, set up in the app with no commands or server files.
- **Status:** Done.
- **Done when:**
  - An owner connects a payment gateway, an email account and a way of sending email by pasting keys that are tested first.
  - HQ sets platform keys in the console.

Decisions: [ADR-0043](../adr/0043-integrations-hub-and-platform-keys.md). Competitor review: [sprint-21a](competitor-reviews/sprint-21a-integrations.md). Previews: [previews/sprint-21a](previews/sprint-21a/).

## Leader review (summary)

| Leaders do                                                                                                                                                                                                     | Their gap                                                                                                        | We built                                                                                                                                              |
| -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------- |
| Zoho Books: Settings → Integrations → Online Payments; mostly international gateways, SA ones as extensions. Xero: Stripe built in, PayFast and Yoco from the app store. Odoo: mail servers in developer mode. | Local options are add-ons, email set-up is technical, nobody advises which to pick, and keys are saved untested. | One page of cards, three steps, a real test before saving, presets for mail servers, a tip on which payment options to pair, and platform keys in HQ. |

## Sub-sprints

| #     | Subject            | Delivered                                                                                                                                                                                                                                                                             |
| ----- | ------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 21A.1 | Catalogue and keys | Integrations module. Paystack, Payfast, Ozow, Yoco, Peach, SMTP (presets: website host, Amazon SES, Brevo, Resend, Gmail), Postmark and Mailgun. Each is tested against its real API. Keys are encrypted and never shown again. A connection can be for the group or for one company. |
| 21A.2 | Email options      | Any email account (IMAP) in the inbox, with replies through its own SMTP server. One way of sending email per company. "Send me a test email".                                                                                                                                        |
| 21A.3 | Platform keys      | HQ "Platform keys" page for Microsoft, Google, Meta, AI, voice to text and Expo, with steps, redirect addresses to copy and a test. Keys are pushed to every cell and fetched every ten minutes, with no restarts.                                                                    |
| 21A.4 | The page           | Settings → Integrations: a strip of what's connected, a search box (press "/"), kind chips, cards with a state in words, and a side drawer with the steps, fields, test and remove.                                                                                                   |

## Verified

- **API:** 447 tests, including:
  - provider checks (Paystack, Payfast signature, Ozow, Yoco, Peach, Postmark, SMTP);
  - nothing saved on a failed test;
  - secrets never returned or stored in plain text;
  - a company's own connection winning over the group's;
  - permissions (finance can look, staff can't);
  - isolation between companies and workspaces;
  - private hosts refused;
  - IMAP first sync of the latest 20 emails, new mail once, replies by SMTP, and asking again for the password;
  - HQ keys saved, pushed and fetched;
  - cells applying keys without a restart.
- **Web:** 102 tests: states in words, search, connecting in three steps, mail server presets.
- **Checks:** PHPStan level 8 clean, Pint, 28/28 Turbo tasks, format check.

## Rating (ease of use / against the leaders)

**9 / 9.**

- **Why:** an owner can connect payments and email with no help, and South African gateways are built in where leaders bolt them on.
- **Not 10:** the South African gateways have no one-click "Connect" (they use keys). Payment links arrive in 22D.

# ADR-0043: One Integrations page, keys tested before they are saved, and platform keys set in HQ

- **Status:** Accepted
- **Date:** 2026-12-22
- **Sprint:** 21A

## Context

Owners have to connect email, WhatsApp, calendars, payment gateways and a way of sending email. Before this sprint:

- Mailboxes and WhatsApp were set up on the inbox settings page.
- Calendars were set up on the calendar settings page.
- Payments and sending email could not be set up at all.
- Platform keys (Microsoft and Google apps, Meta, AI, transcription, Expo) lived in server files, so changing one needed a person with server access.

The leaders show what goes wrong:

- Zoho Books supports mostly international gateways, and South African ones come as marketplace extensions.
- Odoo puts mail servers behind developer mode.
- Xero adds PayFast and Yoco through its app store.

The product owner asked that every integration sit under **Integrations**, with no manual commands.

## Decision

1. **New `Integrations` module (cell role).** It owns a catalogue grouped as:
   - receive email
   - send email
   - WhatsApp
   - get paid online
   - calendars
   - accounting (shown as "coming" until Sprint 36 and Sprint 38).
2. **Connections made with keys** (`integration_connections`):
   - **Providers:** Paystack, Payfast, Ozow, Yoco, Peach Payments, your own SMTP server, Postmark and Mailgun.
   - **Scope:** one connection per provider for a company, or for the whole group. A company's own connection wins.
   - **Storage:** keys are encrypted at rest and never returned. Only non-secret settings (merchant ID, server, from address) are shown again.
   - **Isolation:** row-level security, plus company-scoped permissions `integrations.connection.view` and `integrations.connection.manage`.
3. **Test before save.** Each provider checks the keys against its real API before anything is stored, so nothing half-works:

   | Provider | Check                      |
   | -------- | -------------------------- |
   | Paystack | `GET /balance`             |
   | Payfast  | signed `GET /ping`         |
   | Ozow     | `GET /GetBanks`            |
   | Yoco     | `GET /api/webhooks`        |
   | Peach    | OAuth token                |
   | Postmark | `GET /server`              |
   | Mailgun  | `GET /v3/domains/{domain}` |
   | SMTP     | sign-in and sign-out       |

   A later failed test keeps the keys and marks the connection "needs attention".

4. **One way of sending email per company.** Connecting a new one replaces the old one. The `CompanyMail` contract gives other modules the right mailer (quotes and invoices in Sprint 22). "Send me a test email" proves it works.
5. **Any email account (IMAP).** It is a new mailbox kind in the inbox:
   - Before saving, it signs in to IMAP and SMTP.
   - The first sync brings only the latest 20 emails, then each new one once (cursor `uidvalidity:uid`).
   - Replies go out through the account's own SMTP server.
6. **Mailboxes, WhatsApp and calendars stay in their modules.** They report to the page through the `IntegrationSource` contract, registered with a container tag.
7. **Hosts typed by customers are checked** (`PublicHost`): they must resolve to public addresses only, on the service's real ports. This stops the forms being used to reach our private network.
8. **Platform keys in the HQ console:**
   - Keys are stored encrypted in `hq_platform_settings` (control plane).
   - Saving pushes them to every cell (`Cells::putToAll`, signed). Cells also fetch them every ten minutes (`integrations:platform-keys`, scheduled).
   - Each cell keeps them encrypted in its cache and lays them over config on every request and before every queued job (`PlatformConfig`), so no restarts are needed.
   - The server file stays as the fallback.
   - Secrets are never returned. HQ sees "set here", "from the server file" or "not set", plus the redirect addresses to register.
   - A new HQ ability, `platform.manage`, is held by owners and admins.

## Consequences

- An owner connects payments and email without help, and HQ sets platform keys without server access.
- Payfast signs with MD5 by protocol, so the security architecture test names that one class as an exception.
- Payment links, webhooks and "pay" buttons use these connections in Sprint 22D. Supplier connections reuse the page in Sprint 24D.
- Sending through a connected Microsoft 365 or Google mailbox (instead of SMTP) is planned for Sprint 22, when quotes are sent.

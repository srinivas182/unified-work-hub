# ADR-0158: Email sending set in HQ

- Status: Accepted
- Date: 2026-12-29
- Sprint: 56A

## Context

Email (invites, password resets, approvals by email, invoices, reminders, HQ emails) was configured only in the server files (`MAIL_*` in `cell.env` and `cp.env`). On the test server every email went to Mailpit, so testers never received invites. Changing it meant editing files on the server and restarting, which the owner shouldn't have to do.

## Decision

1. **An "Email sending" card on HQ → Integrations** with SMTP server, port, login, password or SMTP key, and send-from address and name. Steps explain where to get them (Brevo, Zoho Mail, Microsoft 365, Google Workspace) and the SPF, DKIM and DMARC records to add in Cloudflare.
2. **Applied like the other platform keys (ADR-0043):** saved in HQ, pushed to every cell, kept encrypted in each cell's cache and laid over config on every request and job. When a server and password are set, `mail.default` becomes `smtp` (with TLS from the start on port 465). The control plane applies the same keys itself, because it sends HQ, sign-up and partner emails too.
3. **Test sends a real email** to the HQ person pressing it and explains failures in plain words (login refused, server not reachable, sender refused).
4. **Every card keeps its last test result,** so HQ shows "Needs attention" until a later test passes. The menu groups pages by job, and Platform keys is now Integrations.

## Consequences

- No server file edits for email; the server file still works as a fallback when HQ has nothing set.
- The SMTP password is encrypted at rest like other secrets and never shown again.

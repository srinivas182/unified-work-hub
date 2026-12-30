# ADR-0161: Brevo's API as the default way to send email

- Status: Accepted
- Date: 2026-12-30
- Sprint: 56E

## Context

Email sending is set in HQ → Integrations (ADR-0158), so far only as SMTP details. The owner wants Brevo as the default. The test and production servers run on DigitalOcean, which blocks outgoing SMTP ports (25, 465 and 587) on new servers until support lifts the block. Brevo's HTTPS API isn't affected, and it reports problems such as a bad key or an unverified sender clearly.

While testing this we also found that the control plane couldn't send any real email. The daily sending-limit listener (ADR-0152) needs a `SendingTrust`, which only the Organisation module binds, and that module runs on cells only. Tests didn't catch it because they fake email.

## Decision

1. **A Brevo API key field comes first on the Email sending card.** With a key, `mail.default` becomes `brevo` (Symfony's official `symfony/brevo-mailer`, API transport) on the control plane and on every cell. The SMTP fields stay for other providers and are used only when there's no Brevo key.
2. **The key is checked for shape** (`xkeysib-…`), so the SMTP key, which looks different, isn't pasted by mistake. **Test** sends a real email through the API and explains failures in plain words: key refused, sender not verified, server's address blocked by Brevo's authorised IPs, Brevo not reachable.
3. **The card counts as set up** only when it has a way to send: the Brevo key, or an SMTP server with its password, plus the send-from address.
4. **A default `SendingTrust`** (`NewWorkspaceSendingTrust`, the new-workspace daily limit) is bound wherever the Organisation module doesn't bind its package-aware one, so HQ, sign-up and partner emails send.
5. The HTTP client the transport uses is bound in the container (`uwh.mail.http`), so tests run the real transport against a fake Brevo.

## Consequences

- Email works on DigitalOcean without asking support to open SMTP ports.
- Muzi pastes one API key and the send-from address, adds the sending domain's SPF and DKIM records in Cloudflare, and presses Test.
- Companies' own sending addresses (Settings → Integrations → Your mail server) are unchanged; this decision covers the platform's own email.

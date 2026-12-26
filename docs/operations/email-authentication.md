# Email authentication: SPF, DKIM and DMARC

Sprint 54B ([ADR-0152](../adr/0152-phishing-and-abuse.md)). Who does this: whoever runs DNS for the platform domain, with a second person checking. It takes about 30 minutes, then a week or two of watching reports before the final step.

Why: these three records tell other mail servers which servers may send email for our domain. Without them, anyone can send email that says it's from `@<platform domain>`, and our real email lands in spam.

## Before you start

- **The platform domain** (in these examples `unifiedworkhub.app`).
- **The email provider** we send through. When it's chosen, it gives:
  - the line to add to SPF (for example `include:<provider spf host>`);
  - two or three DKIM records, usually `CNAME`s named like `<selector>._domainkey`.
- **A mailbox for DMARC reports**, for example `dmarc@unifiedworkhub.app`. A free DMARC report service can read these for you.

Send from a **sub-domain** (for example `mail.unifiedworkhub.app`) so that the main domain's reputation is kept apart. `MAIL_FROM_ADDRESS` uses it.

## 1. SPF: which servers may send

One `TXT` record on the sending domain. Only one SPF record per name is allowed.

| Name   | Type | Value                                                  |
| ------ | ---- | ------------------------------------------------------ |
| `mail` | TXT  | `v=spf1 include:<provider spf host> -all`              |
| `@`    | TXT  | `v=spf1 -all` (the main domain sends nothing directly) |

`-all` means "reject anything else". Keep the record under 10 DNS lookups.

## 2. DKIM: a signature on every email

Add the records the provider gives, exactly as given (usually `CNAME`s). The provider then signs each email with a key only it holds, and receivers check the signature against these records. Turn on **key rotation** in the provider if it offers it.

## 3. DMARC: what receivers do when checks fail

A `TXT` record named `_dmarc`. Go in three steps, a week or two apart, reading the reports each time:

| Step | Value                                                                                   | What it does                        |
| ---- | --------------------------------------------------------------------------------------- | ----------------------------------- |
| 1    | `v=DMARC1; p=none; rua=mailto:dmarc@unifiedworkhub.app; fo=1; adkim=s; aspf=s`          | Watch only: reports, no blocking    |
| 2    | `v=DMARC1; p=quarantine; pct=100; rua=mailto:dmarc@unifiedworkhub.app; adkim=s; aspf=s` | Failing email goes to spam          |
| 3    | `v=DMARC1; p=reject; rua=mailto:dmarc@unifiedworkhub.app; adkim=s; aspf=s`              | Failing email is refused (the goal) |

Move to the next step only when the reports show nothing legitimate failing.

## 4. Also worth adding

- **MTA-STS and TLS reports** (`_mta-sts` TXT, `_smtp._tls` TXT, and a policy file at `https://mta-sts.<domain>/.well-known/mta-sts.txt`): email to us travels encrypted.
- **BIMI** (our logo next to our email in some mail apps): needs DMARC at `p=quarantine` or `p=reject` first.
- **Domains we own but don't send from**: `v=spf1 -all` and `v=DMARC1; p=reject;` so nobody can send in their name either.

## 5. Check it

- `dig +short TXT mail.unifiedworkhub.app`, `dig +short TXT _dmarc.unifiedworkhub.app`.
- Send a test email from staging to a Gmail address, open **Show original**: SPF, DKIM and DMARC should each say **PASS**.

## Incoming email: the warnings in the inbox

Mail to forwarding addresses arrives through Cloudflare Email Routing. Cloudflare already refuses email that passes neither SPF nor DKIM, and honours the sender's DMARC policy; it records its checks in an `ARC-Authentication-Results` header. The inbox reads the top authentication header (added by the server that received it for us; lower ones could be forged) and warns when a check failed, for senders whose policy lets failing email through, alongside lookalike senders, a different reply-to address and disguised links. Mailboxes connected through Microsoft 365 or Google carry those providers' own `Authentication-Results`.

## Customers' own domains

A company that sends from its own domain (Integrations → Company email) sets SPF, DKIM and DMARC with its own email provider. Point them to their provider's guide; the same three steps apply.

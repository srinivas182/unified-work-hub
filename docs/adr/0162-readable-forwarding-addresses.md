# ADR-0162: Readable forwarding addresses, one per company automatically

- Status: accepted (owner's decision, 31 December 2026)
- Supersedes the address format in ADR-0023 for new addresses; old addresses keep working.

## Context

Forwarding addresses looked like `gatsheni-holdings.2w5txghvbwn4@in.unifiedworkhub.co.za`: safe from guessing, but hard to read, say on the phone or trust. Companies got no address until someone added one.

## Decision

- Addresses are readable: `{workspace or company web address}@in.<domain>`, then `…-2`, `…-3`, or `…-{word}` (for example `ekasi-it-solutions-support@`).
- Every new workspace and company gets one straight away (`GroupCreated`, new `CompanyCreated` event → Inbox's `ForwardingAddresses` contract). `uwh:inbox:readable-addresses` gives existing ones theirs; safe to run again.
- The cell finds the mailbox by the whole local part (`inbox_routes` key `addr:{local}`). The edge finds the cell by trying the local part, then shorter `-` prefixes, against the web-address routes.
- An older token address keeps delivering to its mailbox; the readable one becomes the address shown.
- People can start a new email from the Inbox (`POST /inbox/conversations`), sent like a reply: the platform sender with the company's name, Reply-To the company's address (Brevo once its key is set).

## Consequences

- Readable addresses can be guessed, so they will attract some spam. Mitigations already in place: phishing and spoofing warnings on every email (Sprint 54B), the safety check before links, and owners can pause or remove an address. Spam filtering at Cloudflare stays on.
- The email worker must be redeployed (Server job → email-worker) so it accepts the new shape.

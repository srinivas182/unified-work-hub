# ADR-0164: Spam protection for readable inbox addresses

- Status: accepted (owner's request, 31 December 2026)
- Extends ADR-0162 (readable addresses) and ADR-0152 (phishing warnings).

## Context

Readable forwarding addresses (gatsheni-holdings@in.…) can be guessed, so they will get spam. Phishing warnings already show what looks wrong, and an address can be paused or removed. The owner asked for more protection.

## Decision

Four protections, all on our side before an email is stored (`SpamGuard`):

1. **Possible spam.** Email that fails the sender checks (DMARC fail, or SPF fail without a DKIM pass) starts a conversation with status `spam`. It is kept, but left out of Open, Waiting, Done and Everything; no alerts, notifications or automations run for it. "Not spam" brings it back; anyone who can reply can also move a conversation to Possible spam. A reply in a spam thread stays there.
2. **Block sender.** From a Possible spam conversation, block the address or everyone at its domain (never a big public service such as gmail.com). The block covers the inbox the email came to (one company's, or the group's). Blocked email is accepted with 202 and dropped, so spammers learn nothing from a bounce. Inbox settings lists blocks with how many emails each stopped, and Unblock.
3. **A limit per sender.** For our own forwarding addresses only, one sender's emails to one address in an hour: past 20 they go to Possible spam; past 60 they aren't kept. Connected mailboxes are left out because their first sync can bring many emails from one sender at once.
4. **A hard-to-guess address.** Inbox settings → "Make it hard to guess" gives a mailbox `{base}-{six random letters and numbers}@in.…` and stops the old addresses at once (the owner updates their forwarding). "Easy-to-read address" goes back.

Email from the company's own domains is never treated as spam. Blocking, unblocking, marking spam or not spam and changing an address are audited.

## Consequences

- Spam stays visible to people who look (Possible spam filter), so nothing real is lost silently, apart from blocked senders and floods past 60 an hour.
- Possible spam nobody brings back is deleted after 30 days (`uwh.inbox.spam_keep_days`, daily `inbox:clean-spam`, Sprint 57H), with its emails and files. Conversations turned into a job or a lead are kept. The banner on a spam conversation says when it goes.

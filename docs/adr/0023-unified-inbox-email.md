# ADR-0023: Unified inbox (email)

- **Status:** Accepted
- **Accepted:** 2026-12-22 by product owner (standing approval for Sprints 5–10)
- **Date:** 2026-12-22
- **Deciders:** Product owner, CTO/architect

## Context

Sprint 8 brings customer email into one shared inbox per company, and one for the whole group. People must be able to turn an email into a job in one step and reply from the hub. Small South African businesses use Microsoft 365, Google Workspace, and hosting-company mailboxes such as Afrihost, Axxess and cPanel hosts. Many have no IT person.

The competitor review ([sprint-08-inbox](../delivery/competitor-reviews/sprint-08-inbox.md)) found:

- **Odoo:** email aliases create records, but self-hosted installs need their own mail servers;
- **Bitrix24:** connects personal mailboxes, which sync only while someone is logged in, and keeps copies for a period that depends on the plan;
- **monday.com:** email to item needs a marketplace app;
- **Freshdesk and Zoho Desk:** sell "collision detection" as a headline feature.

## Decision

**Inbox module** (`app/Modules/Inbox`, cell role). Tables are prefixed `inbox_`. All tenant tables are company-scoped with group-wide rows: `company_id` null is the group's inbox.

### Mailboxes

Two ways in, both feeding the same pipeline:

1. **Forwarding address.** Format: `{workspace slug}.{12-character token}@in.{platform domain}`.
   - **Delivery path:** Cloudflare Email Routing → the edge worker (`apps/edge/src/email.ts`) → the cell, as a signed internal request (`POST /internal/v1/inbox/inbound`, key id `edge`, raw MIME body).
   - **Routing:** the slug finds the cell through the existing route table; the token finds the mailbox through `inbox_routes`.
   - **Refusals:** unknown or paused addresses are rejected, so the sender gets a bounce. If a cell is down, the worker throws and the sending server retries.
   - **Edge key scope:** the edge key may call only routes that opt in with `->defaults('edge', true)`. `VerifyInternalRequest` enforces this, so the edge can never reach control-plane routes.
2. **Connected mailbox:** Microsoft 365 (Graph, delegated `Mail.Read` and `Mail.Send`) or Google (Gmail API, `gmail.readonly` and `gmail.send`). OAuth uses the authorisation-code flow:
   - **One registered redirect** per provider, on the shared app host (`/api/v1/inbox/oauth/relay`).
   - **State** is `{slug}~{token}`. The relay only bounces the browser to `https://{slug}.{platform domain}/api/v1/inbox/oauth/callback`.
   - **The workspace's checks:** the token was issued by this workspace to this signed-in person less than 15 minutes ago, and is used only once. This protects against login confusion and replay.
   - **Token storage:** tokens are encrypted on the mailbox (`encrypted:array`) and are never returned by the API.
   - **Refresh failures:** when a provider refuses our refresh token, the mailbox is marked "needs reconnecting" and shown to admins.
   - **Sync:** `inbox:sync` runs every 2 minutes. It queues `SyncMailbox` for each connected mailbox, unique per mailbox, saving the cursor after each page. Microsoft uses the inbox delta query; Google uses history since the last sync.
   - **Initial import:** the first sync brings in the last 3 days.

**Raw MIME everywhere.** Every message is fetched as raw MIME (Graph `$value`, Gmail `format=raw`) and read by one parser (`zbateson/mail-mime-parser`). Threading, cleaning and attachments therefore behave the same for every provider.

### Conversations

- **Threading:** In-Reply-To and References are matched against messages in the same mailbox, then the provider's thread id (Graph `conversationId`, Gmail `threadId`). Otherwise the email starts a new conversation. The same Message-ID is stored once.
- **Status:** `open`, `waiting`, `closed`. A reply from the customer reopens the conversation; automatic replies don't.
- **Assignment:**
  - anyone who can reply can take an unassigned email;
  - giving or moving an email needs `inbox.conversation.assign`;
  - the person given an email is told, and so is the owner when the customer writes again.
- **Cleaning:** HTML is cleaned before storage (Symfony HtmlSanitizer). Scripts, styles, forms, frames, event handlers and **all images** are removed: remote images track opens and leak IP addresses. Links get `noopener noreferrer nofollow`. The web app shows the result in a sandboxed iframe with a `default-src 'none'` policy. The phone shows plain text only.
- **Attachments:** stored privately and opened through 5-minute signed links (object storage URLs on s3), always as downloads.

### Email to job (linked both ways)

- **Work's published contract:** Work publishes `Contracts\Jobs`: `createFromSource`, `find` and `note`.
- **Creating the job:** the Inbox creates the job with the normal permission checks, storing `source_module = inbox`, the conversation id and the subject on `work_jobs`, and keeps `job_id` and `job_company_id` on the conversation. An email in the group inbox can become a job in any company the person can create jobs in.
- **Later emails:** each later email dispatches `EmailReceived`. Work listens and adds an internal line to the job's history. No email content travels in the event.

### Replies

- **Saved first:** a reply is saved at once and sent by `SendReply`, which retries and is marked failed after the last try.
- **Threading headers:** Message-ID, In-Reply-To and References are always ours.
- **Connected mailbox:** the reply is sent as MIME through the provider (Gmail into the same `threadId`), from the real address.
- **Forwarding address:** the reply is sent from the platform's sender with the company's name, and Reply-To set to the company's own address (or the forwarding address). The customer's answer comes back to the same conversation.
- **Collision check:** the reply carries the newest message id the person saw. If anything newer exists, the API answers 409 `new-message`, and the person can read it and send anyway.

### Branded emails (carried from Sprint 4)

- **`MailBrand`:** a value object with name, logo URL and colour, captured when a notification is created. Queued jobs have no tenant context, and capturing early means another workspace's branding can't leak in.
- **`BrandsMail` trait:** adds the brand to the published mail layout (`resources/views/vendor/mail`, `vendor/notifications`).
- **Where the brand comes from:** `Organisations::mailBrand(companyId)` returns a company's own look. For the group, it uses the group's name with the founding company's logo and colour.
- **Exceptions:** sign-up and "find my workspace" emails keep the platform look.

### Joining (carried from Sprint 5)

- **Approver notices:** when someone uses an invite link, the people who can approve them in that company get `JoinRequestWaiting` (25 at most).
- **Auto-approve:** invite links limited to a domain can be set to auto-approve.
  - The person confirms their address through `ConfirmEmailToJoin`. The token is single-use, valid for 48 hours and stored only as a hash in `join_confirmations`.
  - Someone with an already-confirmed address in that domain gets in at once.
  - If the link is turned off before confirmation, an admin decides.
- **Public domains:** auto-approve is refused for public email domains (`uwh.identity.public_email_domains`, including South African ISPs).

## Consequences

- **Setup still needed:** a Microsoft app registration and a Google OAuth client (environment secrets), plus Cloudflare Email Routing for `in.{domain}`. Google's restricted Gmail scopes need verification before general availability (and a security assessment if we keep restricted scopes).
- **Polling first:** polling every 2 minutes is simple and reliable. Push (Graph subscriptions, Gmail Pub/Sub) arrives with live updates in Sprint 9, reusing `inbox_routes` for webhook routing.
- **Not yet supported:**
  - Microsoft shared mailboxes (`Mail.Read.Shared`);
  - IMAP/SMTP for hosting-company mailboxes (forwarding covers them today);
  - attachments on replies, signatures and canned replies (Sprint 9 and the Sprint 15 AI drafts).
- **Personal data:** email content is personal information processed on the customer's behalf (POPIA operator). It is stored in the group's cell and never sent to AI providers for training; retention follows "messages and jobs".

## Alternatives considered

- **IMAP sync for everyone:** works with any provider but needs passwords or app passwords, polling connections per mailbox, and fragile folder handling. Forwarding plus OAuth covers more customers with fewer secrets.
- **A third-party inbound parser (Postmark, Mailgun):** another sub-processor receiving all customer email. Cloudflare already handles our traffic.
- **Store provider HTML as is and sanitise on display:** every client (web, phone, exports) would need to get it right. Cleaning once on the way in is safer.

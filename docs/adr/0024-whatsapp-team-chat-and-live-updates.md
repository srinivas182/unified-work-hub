# ADR-0024: WhatsApp, team chat, live updates and push

- **Status:** Accepted
- **Accepted:** 2026-12-22 by product owner (standing approval for Sprints 5–10)
- **Date:** 2026-12-22
- **Deciders:** Product owner, CTO/architect

## Context

Sprint 9 brings WhatsApp and chat into the work. Done when: a client's WhatsApp becomes a job, the team discusses it on the job, and the client gets a reply.

In South Africa WhatsApp is the main way customers reach small businesses. The competitor review ([sprint-09-whatsapp-chat](../delivery/competitor-reviews/sprint-09-whatsapp-chat.md)) found:

- **Bitrix24:** WhatsApp goes through third parties (Twilio, Edna, marketplace apps), each number needs its own "Open Channel", and templates live in the provider's portal;
- **Zoho and Odoo:** similar, with paid connectors;
- **The 24-hour trap:** many tools let agents type after the 24-hour customer service window; Meta answers OK and never delivers.
- **Chat:** chat tools rarely enforce privacy below the application.

## Decision

### WhatsApp in the Inbox module

- **One Meta app, official Cloud API, no middleman.**
  - **Mailbox:** each WhatsApp number is an Inbox mailbox of kind `whatsapp`, belonging to a company or the group. Its `external_id` is the phone number id, `account_id` the WhatsApp Business Account id, and `credentials` hold a system-user token (encrypted).
  - **Connecting:** for now an admin pastes the three values. Embedded Signup replaces this once Meta approves us as a Tech Provider.
- **Webhooks go to the workspace's own address.** On connect we call `POST /{waba}/subscribed_apps` with `override_callback_uri = https://{workspace}/api/v1/whatsapp/webhook`. The normal edge → cell routing applies; no shared routing table or KV is needed.
  - **Verification:** each POST must carry `X-Hub-Signature-256` (HMAC-SHA256 of the raw body with our app secret), checked with `hash_equals`. The GET check answers only with our verify token.
- **Conversations:**
  - one per customer per number (`thread_key` = the customer's WhatsApp id), reopened when they write;
  - each inbound message sets `window_closes_at` to 24 hours ahead;
  - messages are deduplicated by `wamid`;
  - media (images, documents, voice notes) are downloaded by a queued job from Meta's media host only, and stored privately;
  - delivery ticks (sent → delivered → read, or failed) never go backwards.
- **Replies:**
  - free text only while the window is open; otherwise the API answers 409 `window-closed`;
  - approved templates (fetched from Meta, cached 10 minutes) can be sent any time, with their `{{n}}` values;
  - the collision check, assignment and "Make a job" work as for email (ADR-0023);
  - `EmailReceived` is renamed `MessageReceived`, with a `channel` field.
- **Job updates:** a WhatsApp mailbox can name a template ({{1}} = job number, {{2}} = status) and when to send it (`done` or `every` step). Inbox listens to Work's `JobStatusChanged` and sends it for jobs that came from a WhatsApp conversation. A failed send never blocks the job change.

### Team chat (Chat module)

- **Chats:** direct chats (one per pair, `direct_key`) and group chats, up to 250 members, across the group's companies.
- **Who:** only paid members can chat; guests talk on shared jobs. The new `People::colleagues` and `isColleague` provide the check.
- **Privacy in the database:**
  - `chat_rooms.member_ids uuid[]` carries the members;
  - a restrictive policy shows a room only if `app.user_id = ANY(member_ids)`;
  - messages are visible only if their room is;
  - read markers (`chat_reads`) are visible only to their owner.
  - Because members are stored on the room, the policies never refer back to their own table.
- **Leaving a chat:** this removes you from `member_ids`, which the policy would refuse. `chat_leave()` is a SECURITY DEFINER function, with `chat_rooms` set to NO FORCE for the owner. It removes only the caller, only in the caller's workspace, and deletes an empty chat.
- **Messages:** mentions as for job comments; 15-minute edits; muting (mentions still notify).
- **"Chat on the job":** this remains the job's comment thread (Sprint 7), now live.

### Live updates (Laravel Reverb)

- **Where it runs:** Reverb (Pusher protocol) runs per cell (`uwh-reverb` Deployment, scaled through Valkey). Clients connect to `wss://{workspace}/app/{key}`: the edge routes `/app/*` to the cell, and Caddy in the web pod proxies it to Reverb. Nothing extra is exposed.
- **Channel signing:** `POST /api/v1/broadcasting/auth` (session, tenant and member checks) signs channels using rules in each module's `routes/channels.php`:
  - `user.{id}`: the person only;
  - `inbox.{company|group}`: inbox view permission;
  - `job.{id}`: can see the job;
  - `presence-conversation.{id}`: can see the conversation; used for typing whispers ("Thandi is replying"), which are never stored.
- **Payloads are ids only.** Screens reload through the API, so every permission check still applies.
- **Broadcasting:** events are queued after commit. Screens keep a slow polling fallback.
- **Config:** `GET /api/v1/realtime` tells the web app whether live updates are on.

### Push notifications

- **Tokens:** Identity stores Expo push tokens per person (`push_tokens`) and registers a `push` notification channel.
- **Contract:** notifications implement `Identity\Contracts\PushMessage` and add `push` to `via()`.
- **Delivery:** through Expo's push service. Tokens Expo reports as `DeviceNotRegistered` are removed.
- **What sends push:** jobs given to you, mentions, conversations given to you, customer replies and chat messages. Chat uses push only, never email.
- **Lock screens:** the text never includes customer names, subjects or message content.

### Inline jobs and the workspace context

- **The bug:** the sync queue (tests, local development) cleared the request's tenant context after running a job inline.
- **The fix:** jobs still start and end with no context, and the request's context is saved and put back.

## Consequences

- **Secrets needed:**
  - Meta: `UWH_WHATSAPP_APP_SECRET`, `UWH_WHATSAPP_VERIFY_TOKEN`, plus business verification;
  - Reverb: `REVERB_APP_ID`, `REVERB_APP_KEY`, `REVERB_APP_SECRET` per cell;
  - optionally `UWH_EXPO_ACCESS_TOKEN`;
  - an EAS project id for mobile push.
- **Meta billing:** Meta charges per template message (utility and marketing); service replies inside the window are free. Companies choose when job updates go out.
- **Still to come:**
  - mobile live sockets (the phone uses push plus refresh);
  - Embedded Signup;
  - WhatsApp catalogues and buttons;
  - chat files;
  - inbox push from Microsoft and Google (Graph subscriptions, Gmail Pub/Sub), which stays polling every 2 minutes for now.

## Alternatives considered

- **A BSP (Twilio, 360dialog, Clickatell):** quicker setup, but a markup per message, another sub-processor holding customer messages, and less control. Cloud API direct is cheaper and simpler for POPIA.
- **Edge-side WhatsApp routing (KV by phone number id):** needed only if Meta allowed one webhook URL per app. Per-WABA callback overrides make the workspace address work, with no shared routing table.
- **Pusher or Ably for live updates:** less to run, but every event leaves our cells and costs per message. Reverb runs next to the app.
- **Chat privacy only in code:** a missed check would leak private chats. Row-level security makes leaks impossible even through raw SQL.

# POPIA requirements

> Status: **Proposed** (Sprint 1). This is an engineering requirements list, not legal advice. It must be reviewed by a qualified privacy/legal adviser before launch (Sprint 31).

The Protection of Personal Information Act (POPIA) governs how personal information is processed in South Africa.

## Our roles

| Data | Unified Work Hub's role | Customer's role |
|---|---|---|
| Customer business data (their staff, clients, suppliers, messages) | **Operator** (processes on the customer's instructions) | **Responsible party** |
| Our own customers' account and billing data | **Responsible party** | Data subject / contact |

Each customer signs a data processing agreement defining these roles.

## Requirements mapped to product features

| POPIA condition | What the platform must do | Sprint |
|---|---|---|
| Accountability | Information officer role and register in HQ; per-group privacy settings; records of processing | 6, 31 |
| Processing limitation | Collect only fields needed; consent captured for marketing messages and WhatsApp opt-in | 9, 29 |
| Purpose specification | Purpose recorded for each data category; retention periods configurable per company | 5, 44 |
| Further processing limitation | No customer data used for AI model training; AI prompts minimised | 15 (ADR-0011) |
| Information quality | Data subjects (guests, staff) can view and correct their profile | 5 |
| Openness | In-app privacy notice; guest-facing notice on portal and WhatsApp first contact | 9, 30 |
| Security safeguards | See [threat model](threat-model.md): encryption, RLS, MFA, audit, backups | All |
| Data subject participation | Export a person's data; deletion/anonymisation on request, respecting legal retention (e.g. tax records) | 31, 44 |
| Special personal information | Health data (healthcare practices pack) stored with extra controls and explicit purpose | 44 |
| Direct marketing | WhatsApp/SMS marketing only with opt-in; opt-out honoured immediately | 9, 29 |
| Cross-border transfers | South African customer data stored in South African cells; sub-processors outside SA listed and covered by adequate safeguards | 6, 31 |
| Security compromise notification | Incident process supports notifying the Information Regulator and affected parties | 31 |

## Sign-in and identity (Sprint 3)

How Sprint 3 meets "collect the minimum" and "security safeguards" for sign-in data:

| Data | Where it lives | Why | Safeguard |
|---|---|---|---|
| Name, email address, cell number, password | The group's cell (`users`) | Sign-in | Passwords hashed (bcrypt); unique per cell; never sent elsewhere |
| Two-step secret, recovery codes | The cell | Two-step sign-in | Secret encrypted with the app key; recovery codes stored only as hashes |
| Devices | The cell (`known_devices`) | "New sign-in" emails, "Your devices" | A hash of a random device id and a label such as "Chrome on Windows". **No IP addresses are stored here.** |
| Audit log | The cell (`audit_events`) | Security investigations, accountability (threat model T9) | Who did what and when, with IP address and browser. Kept for the group's retention period (90 days to 7 years, default 1 year), then removed by `audit:prune`. Passwords, tokens and secrets are never recorded. Visible only to people with `audit.event.view` (ADR-0020). |
| Email address and cell number for "find my workspace" | Control plane | Emailing people their workspace links | Stored only as a keyed hash (HMAC-SHA-256). The key never leaves the control plane ([ADR-0013](../adr/0013-identity-per-cell.md)) |
| Queued jobs that carry email addresses or cell numbers | Valkey (briefly) | Updating the workspace finder | Job payloads are encrypted |
| Breached-password check | Have I Been Pwned (operator) | Refusing leaked passwords | Only the first 5 characters of a SHA-1 hash are sent (k-anonymity). Production egress must allow `api.pwnedpasswords.com`; the check **fails open** if the service can't be reached |
| Customer emails and attachments (shared inbox) | The group's cell (`inbox_messages`, `inbox_attachments`, private storage) | Shared inbox, email to job ([ADR-0023](../adr/0023-unified-inbox-email.md)) | Cleaned on arrival: no remote images, so opening an email doesn't tell the sender or leak IP addresses. Company and group inboxes are separated by row-level security. Attachments open through 5-minute links. Never sent to AI providers for training. Retention: "Messages and jobs" |
| Microsoft 365 / Google mailbox tokens | The group's cell (`inbox_mailboxes.credentials`) | Reading and replying from connected mailboxes | Encrypted with the app key; never returned by the API; forgotten on disconnect. Least scopes: read mail and send mail |
| Inbound email for forwarding addresses | Cloudflare Email Routing and our edge worker (operator) | Delivering mail to the right cell | Passed through, not stored; signed request to the cell. Add to the operator register |
| Customer WhatsApp messages and media | The group's cell (`inbox_messages`, private storage) | Shared inbox, job updates ([ADR-0024](../adr/0024-whatsapp-team-chat-and-live-updates.md)) | Webhooks verified with Meta's signature; media fetched only from Meta's host; template messages only after 24 hours (Meta's rules). Meta (WhatsApp) is an operator: add to the register |
| WhatsApp access tokens | The group's cell (`inbox_mailboxes.credentials`) | Sending and receiving WhatsApps | Encrypted; never returned by the API |
| Team chat messages | The group's cell (`chat_messages`) | Staff talking about work | Visible only to the chat's members, enforced by row-level security (admins included). Retention: "Messages and jobs" |
| Phone push tokens | The cell (`push_tokens`) | Push notifications | Removed on sign-out or when Expo reports the app uninstalled. Push text never includes customer names, subjects or message content. Expo is an operator: add to the register |
| Calendar entries (visits, meetings, attendees, notes) | The group's cell (`calendar_events`) | Scheduling work ([ADR-0025](../adr/0025-calendar-documents-e-signature.md)) | Visible to the organiser, attendees and people who can see that company's calendar. Retention: "Messages and jobs" |
| Busy times copied from Outlook or Google | The group's cell (`calendar_events`, kind `external`) | Avoiding double bookings | Colleagues see only "Busy" and the time; titles, places and notes are shown only to the owner. Removed on disconnect |
| Microsoft 365 / Google calendar tokens | The group's cell (`calendar_connections`) | Two-way calendar sync | Encrypted; visible only to their owner by row-level security; never returned by the API; forgotten on disconnect. Microsoft and Google are operators: add to the register |
| Documents and signed copies | The group's cell (`doc_documents`, private storage) | Quotes, agreements and job cards on jobs | Opened through 5-minute signed links. Never sent to AI providers. Retention: "Messages and jobs" (or longer where the contract requires) |
| Signer details and signing trail | The group's cell (`doc_signers`, `doc_events`) | Proving who signed and when (ECTA) | Name, email, IP address, browser, typed name and optional drawn signature. The trail cannot be changed or deleted by the app (database trigger). Codes stored only as keyed hashes; 10 minutes; 5 per hour |
| Approval requests and decisions | The group's cell (`approval_requests`, `approval_decisions`) | Approving quotes, purchases, expenses ([ADR-0026](../adr/0026-approvals-time-targets-escalation.md)) | Visible to the requester, the approvers and people with `approvals.request.view`. Records who decided, how (app, email, WhatsApp), comment and IP address. Personal links stored only as hashes, 7 days, single use. Retention: "Messages and jobs" |
| Approvers' cell numbers for WhatsApp approvals | The cell (`users.phone`, verified only) | Sending Approve / Reject buttons | Only verified numbers; a button press counts only from that number. Meta (WhatsApp) is already an operator |
| Time target clocks | The group's cell (`target_clocks`) | Reminders and escalation on late work | No personal data beyond job ids; escalation summaries are built when sent, not stored |
| Morning summary choice | The cell (`home_preferences`) | Sending the summary ([ADR-0027](../adr/0027-dashboards-search-offline.md)) | Only the person can read it (row-level security). The summary is built when sent with that person's own access and is not stored. On WhatsApp it uses the group's number |
| Jobs saved on phones for offline use | The phone (app storage) | Working with no signal | Only the person's own open jobs (up to 30) and what they could already see; removed when they sign out or the app is removed. Lock-screen push rules unchanged |
| Workflow definitions and run history | The group's cell (`wf_versions`, `wf_runs`, `wf_run_steps`) | Running and explaining automations ([ADR-0028](../adr/0028-workflow-engine.md)) | Run lines name the people told or given work, as on the job's own history. Retention: "Messages and jobs" |
| Words and voice notes for drafting workflows | Sent to the AI provider (Anthropic) and the transcription provider; not stored | Drafting workflows ([ADR-0030](../adr/0030-ai-drafting-custom-fields-wording.md)) | Only the owner's own words and the company's vocabulary (status, role and field names); never client records or messages. Not used for training. Voice notes and transcripts aren't kept. Both providers go on the operator register before they are switched on |
| Custom job fields | The group's cell (`work_job_types.fields`, `work_jobs.custom_fields`) | The details each kind of job needs | Companies choose the fields; keep them to what the work needs. Same access and retention as the job ("Messages and jobs") |
| Shared client list | The group's cell (`clients`) | Recognising clients across the group's companies and routing their requests ([ADR-0031](../adr/0031-routing-and-work-between-companies.md)) | Name, email addresses and cell numbers only; visible to people with `clients.client.view`; changed only by managers of the companies concerned; removable. Retention: "Messages and jobs" |
| Routing decisions | The group's cell (`routing_requests`) | Showing where each request went and why; triage | Ids, the reason in words and who sorted it. Message text is read in the cell, never sent to AI providers. Retention: "Messages and jobs" |
| Business description for setup | Sent to the AI provider only when AI is switched on; not stored | Suggesting a company set-up ([ADR-0032](../adr/0032-setup-guide-template-studio.md)) | The owner's own words about their business; no client data. Not used for training |
| Personal preferences | The cell (`home_preferences`) | Light/dark, language, guided tours done | Only the person can read them (row-level security) |
| Ideas and issues | The group's cell (`feedback_items`, `feedback_votes`); a copy at HQ (`hq_feedback`) | Improving the product ([ADR-0033](../adr/0033-feedback-imports-acceptance.md)) | Issues are seen by the reporter and group admins; HQ's copy has no names. Retention: "Messages and jobs" |
| Imported clients | The group's cell (`clients`) | Moving over from spreadsheets | Only name, email addresses and cell numbers are kept from the file; the file itself isn't stored |
| Email confirmations for invite links | The cell (`join_confirmations`) | Letting people with a company address join | Token stored only as a hash; single use; 48 hours |
| All web traffic | Cloudflare (operator) | Firewall, DDoS protection, routing ([ADR-0016](../adr/0016-edge-cloudflare-for-saas.md)) | Add to the operator register with its safeguards before pilot |

Answers never reveal whether an email address or cell number has an account: sign-up, password reset, "find my workspace" and sign-in failures all give the same message.

## Data residency

> **Pilot-blocking (before real personal information is loaded in Sprint 48):** interim hosting is DigitalOcean, which has no African datacenter. See [ADR-0010](../adr/0010-cloud-provider.md) for the safeguards or move required before real personal information is loaded.


- Primary storage and backups for South African groups stay in South African regions.
- Disaster recovery to a second South African location where the chosen provider allows ([ADR-0010](../adr/0010-cloud-provider.md)).
- Sub-processors (e.g. WhatsApp, AI provider, email providers) are listed publicly with the data they receive.

## Retention defaults (configurable)

| Data | Default |
|---|---|
| Audit events | 7 years |
| Financial and payroll records | 5 years minimum (per tax law; confirm with accountant) |
| Messages and jobs | Life of subscription + 90 days, then deleted |
| Deleted users' personal data | Anonymised within 30 days unless legally retained |
| Backups | 35 days rolling |

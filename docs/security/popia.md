# POPIA requirements

> Status: **Self-reviewed** (Sprint 31D; see [review findings](#sprint-31d-popia-review)). This is an engineering requirements list, not legal advice. The independent review by a qualified privacy lawyer is still to come and must happen before launch.

The Protection of Personal Information Act (POPIA) governs how personal information is processed in South Africa.

## Our roles

| Data                                                               | Unified Work Hub's role                                 | Customer's role        |
| ------------------------------------------------------------------ | ------------------------------------------------------- | ---------------------- |
| Customer business data (their staff, clients, suppliers, messages) | **Operator** (processes on the customer's instructions) | **Responsible party**  |
| Our own customers' account and billing data                        | **Responsible party**                                   | Data subject / contact |

Each customer signs a data processing agreement defining these roles.

## Requirements mapped to product features

| POPIA condition                  | What the platform must do                                                                                                                                | Sprint        |
| -------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------- |
| Accountability                   | Information Officer set in HQ and shown on `/privacy`; [record of processing](record-of-processing.md); [PAIA manual](../legal/paia-manual.md) (draft)   | 6, 31D        |
| Processing limitation            | Collect only fields needed; consent captured for marketing messages and WhatsApp opt-in                                                                  | 9, 29         |
| Purpose specification            | Purpose recorded for each data category; retention periods configurable per company                                                                      | 5, 44         |
| Further processing limitation    | No customer data used for AI model training; AI prompts minimised                                                                                        | 15 (ADR-0011) |
| Information quality              | Data subjects (guests, staff) can view and correct their profile                                                                                         | 5             |
| Openness                         | In-app privacy notice; guest-facing notice on portal and WhatsApp first contact                                                                          | 9, 30         |
| Security safeguards              | See [threat model](threat-model.md): encryption, RLS, MFA, audit, backups                                                                                | All           |
| Data subject participation       | Self-service copy of a person's data; deletion on request decided by owners, naming what the law keeps (ADR-0085). Client-facing request page: Sprint 44 | 31D, 44       |
| Special personal information     | Health data (healthcare practices pack) stored with extra controls and explicit purpose                                                                  | 44            |
| Direct marketing                 | WhatsApp/SMS marketing only with opt-in; opt-out honoured immediately                                                                                    | 9, 29         |
| Cross-border transfers           | South African customer data stored in South African cells; sub-processors outside SA listed and covered by adequate safeguards                           | 6, 31         |
| Security compromise notification | HQ log: tell affected customers at once, Regulator via eServices, close only when done ([runbook](../operations/security-compromise.md))                 | 31D           |

## Sign-in and identity (Sprint 3)

How Sprint 3 meets "collect the minimum" and "security safeguards" for sign-in data:

| Data                                                   | Where it lives                                                                      | Why                                                                                                                                         | Safeguard                                                                                                                                                                                                                                                                               |
| ------------------------------------------------------ | ----------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Name, email address, cell number, password             | The group's cell (`users`)                                                          | Sign-in                                                                                                                                     | Passwords hashed (bcrypt); unique per cell; never sent elsewhere                                                                                                                                                                                                                        |
| Two-step secret, recovery codes                        | The cell                                                                            | Two-step sign-in                                                                                                                            | Secret encrypted with the app key; recovery codes stored only as hashes                                                                                                                                                                                                                 |
| Devices                                                | The cell (`known_devices`)                                                          | "New sign-in" emails, "Your devices"                                                                                                        | A hash of a random device id and a label such as "Chrome on Windows". **No IP addresses are stored here.**                                                                                                                                                                              |
| Audit log                                              | The cell (`audit_events`)                                                           | Security investigations, accountability (threat model T9)                                                                                   | Who did what and when, with IP address and browser. Kept for the group's retention period (90 days to 7 years, default 1 year), then removed by `audit:prune`. Passwords, tokens and secrets are never recorded. Visible only to people with `audit.event.view` (ADR-0020).             |
| Email address and cell number for "find my workspace"  | Control plane                                                                       | Emailing people their workspace links                                                                                                       | Stored only as a keyed hash (HMAC-SHA-256). The key never leaves the control plane ([ADR-0013](../adr/0013-identity-per-cell.md))                                                                                                                                                       |
| Queued jobs that carry email addresses or cell numbers | Valkey (briefly)                                                                    | Updating the workspace finder                                                                                                               | Job payloads are encrypted                                                                                                                                                                                                                                                              |
| Breached-password check                                | Have I Been Pwned (operator)                                                        | Refusing leaked passwords                                                                                                                   | Only the first 5 characters of a SHA-1 hash are sent (k-anonymity). Production egress must allow `api.pwnedpasswords.com`; the check **fails open** if the service can't be reached                                                                                                     |
| Customer emails and attachments (shared inbox)         | The group's cell (`inbox_messages`, `inbox_attachments`, private storage)           | Shared inbox, email to job ([ADR-0023](../adr/0023-unified-inbox-email.md))                                                                 | Cleaned on arrival: no remote images, so opening an email doesn't tell the sender or leak IP addresses. Company and group inboxes are separated by row-level security. Attachments open through 5-minute links. Never sent to AI providers for training. Retention: "Messages and jobs" |
| Microsoft 365 / Google mailbox tokens                  | The group's cell (`inbox_mailboxes.credentials`)                                    | Reading and replying from connected mailboxes                                                                                               | Encrypted with the app key; never returned by the API; forgotten on disconnect. Least scopes: read mail and send mail                                                                                                                                                                   |
| Inbound email for forwarding addresses                 | Cloudflare Email Routing and our edge worker (operator)                             | Delivering mail to the right cell                                                                                                           | Passed through, not stored; signed request to the cell. Add to the operator register                                                                                                                                                                                                    |
| Customer WhatsApp messages and media                   | The group's cell (`inbox_messages`, private storage)                                | Shared inbox, job updates ([ADR-0024](../adr/0024-whatsapp-team-chat-and-live-updates.md))                                                  | Webhooks verified with Meta's signature; media fetched only from Meta's host; template messages only after 24 hours (Meta's rules). Meta (WhatsApp) is an operator: add to the register                                                                                                 |
| WhatsApp access tokens                                 | The group's cell (`inbox_mailboxes.credentials`)                                    | Sending and receiving WhatsApps                                                                                                             | Encrypted; never returned by the API                                                                                                                                                                                                                                                    |
| Team chat messages                                     | The group's cell (`chat_messages`)                                                  | Staff talking about work                                                                                                                    | Visible only to the chat's members, enforced by row-level security (admins included). Retention: "Messages and jobs"                                                                                                                                                                    |
| Phone push tokens                                      | The cell (`push_tokens`)                                                            | Push notifications                                                                                                                          | Removed on sign-out or when Expo reports the app uninstalled. Push text never includes customer names, subjects or message content. Expo is an operator: add to the register                                                                                                            |
| Calendar entries (visits, meetings, attendees, notes)  | The group's cell (`calendar_events`)                                                | Scheduling work ([ADR-0025](../adr/0025-calendar-documents-e-signature.md))                                                                 | Visible to the organiser, attendees and people who can see that company's calendar. Retention: "Messages and jobs"                                                                                                                                                                      |
| Busy times copied from Outlook or Google               | The group's cell (`calendar_events`, kind `external`)                               | Avoiding double bookings                                                                                                                    | Colleagues see only "Busy" and the time; titles, places and notes are shown only to the owner. Removed on disconnect                                                                                                                                                                    |
| Microsoft 365 / Google calendar tokens                 | The group's cell (`calendar_connections`)                                           | Two-way calendar sync                                                                                                                       | Encrypted; visible only to their owner by row-level security; never returned by the API; forgotten on disconnect. Microsoft and Google are operators: add to the register                                                                                                               |
| Documents and signed copies                            | The group's cell (`doc_documents`, private storage)                                 | Quotes, agreements and job cards on jobs                                                                                                    | Opened through 5-minute signed links. Never sent to AI providers. Retention: "Messages and jobs" (or longer where the contract requires)                                                                                                                                                |
| Signer details and signing trail                       | The group's cell (`doc_signers`, `doc_events`)                                      | Proving who signed and when (ECTA)                                                                                                          | Name, email, IP address, browser, typed name and optional drawn signature. The trail cannot be changed or deleted by the app (database trigger). Codes stored only as keyed hashes; 10 minutes; 5 per hour                                                                              |
| Approval requests and decisions                        | The group's cell (`approval_requests`, `approval_decisions`)                        | Approving quotes, purchases, expenses ([ADR-0026](../adr/0026-approvals-time-targets-escalation.md))                                        | Visible to the requester, the approvers and people with `approvals.request.view`. Records who decided, how (app, email, WhatsApp), comment and IP address. Personal links stored only as hashes, 7 days, single use. Retention: "Messages and jobs"                                     |
| Approvers' cell numbers for WhatsApp approvals         | The cell (`users.phone`, verified only)                                             | Sending Approve / Reject buttons                                                                                                            | Only verified numbers; a button press counts only from that number. Meta (WhatsApp) is already an operator                                                                                                                                                                              |
| Time target clocks                                     | The group's cell (`target_clocks`)                                                  | Reminders and escalation on late work                                                                                                       | No personal data beyond job ids; escalation summaries are built when sent, not stored                                                                                                                                                                                                   |
| Morning summary choice                                 | The cell (`home_preferences`)                                                       | Sending the summary ([ADR-0027](../adr/0027-dashboards-search-offline.md))                                                                  | Only the person can read it (row-level security). The summary is built when sent with that person's own access and is not stored. On WhatsApp it uses the group's number                                                                                                                |
| Jobs saved on phones for offline use                   | The phone (app storage)                                                             | Working with no signal                                                                                                                      | Only the person's own open jobs (up to 30) and what they could already see; removed when they sign out or the app is removed. Lock-screen push rules unchanged                                                                                                                          |
| Workflow definitions and run history                   | The group's cell (`wf_versions`, `wf_runs`, `wf_run_steps`)                         | Running and explaining automations ([ADR-0028](../adr/0028-workflow-engine.md))                                                             | Run lines name the people told or given work, as on the job's own history. Retention: "Messages and jobs"                                                                                                                                                                               |
| Words and voice notes for drafting workflows           | Sent to the AI provider (Anthropic) and the transcription provider; not stored      | Drafting workflows ([ADR-0030](../adr/0030-ai-drafting-custom-fields-wording.md))                                                           | Only the owner's own words and the company's vocabulary (status, role and field names); never client records or messages. Not used for training. Voice notes and transcripts aren't kept. Both providers go on the operator register before they are switched on                        |
| Custom job fields                                      | The group's cell (`work_job_types.fields`, `work_jobs.custom_fields`)               | The details each kind of job needs                                                                                                          | Companies choose the fields; keep them to what the work needs. Same access and retention as the job ("Messages and jobs")                                                                                                                                                               |
| Shared client list                                     | The group's cell (`clients`)                                                        | Recognising clients across the group's companies and routing their requests ([ADR-0031](../adr/0031-routing-and-work-between-companies.md)) | Name, email addresses and cell numbers only; visible to people with `clients.client.view`; changed only by managers of the companies concerned; removable. Retention: "Messages and jobs"                                                                                               |
| Routing decisions                                      | The group's cell (`routing_requests`)                                               | Showing where each request went and why; triage                                                                                             | Ids, the reason in words and who sorted it. Message text is read in the cell, never sent to AI providers. Retention: "Messages and jobs"                                                                                                                                                |
| Business description for setup                         | Sent to the AI provider only when AI is switched on; not stored                     | Suggesting a company set-up ([ADR-0032](../adr/0032-setup-guide-template-studio.md))                                                        | The owner's own words about their business; no client data. Not used for training                                                                                                                                                                                                       |
| Personal preferences                                   | The cell (`home_preferences`)                                                       | Light/dark, language, guided tours done                                                                                                     | Only the person can read them (row-level security)                                                                                                                                                                                                                                      |
| Ideas and issues                                       | The group's cell (`feedback_items`, `feedback_votes`); a copy at HQ (`hq_feedback`) | Improving the product ([ADR-0033](../adr/0033-feedback-imports-acceptance.md))                                                              | Issues are seen by the reporter and group admins; HQ's copy has no names. Retention: "Messages and jobs"                                                                                                                                                                                |
| Imported clients                                       | The group's cell (`clients`)                                                        | Moving over from spreadsheets                                                                                                               | Only name, email addresses and cell numbers are kept from the file; the file itself isn't stored                                                                                                                                                                                        |
| Email confirmations for invite links                   | The cell (`join_confirmations`)                                                     | Letting people with a company address join                                                                                                  | Token stored only as a hash; single use; 48 hours                                                                                                                                                                                                                                       |
| All web traffic                                        | Cloudflare (operator)                                                               | Firewall, DDoS protection, routing ([ADR-0016](../adr/0016-edge-cloudflare-for-saas.md))                                                    | Add to the operator register with its safeguards before pilot                                                                                                                                                                                                                           |

Answers never reveal whether an email address or cell number has an account: sign-up, password reset, "find my workspace" and sign-in failures all give the same message.

## Google, Microsoft and passkeys (Sprint 20D)

- For a connected Google or Microsoft account we store the provider's account id and the email it reported. Nothing else from the provider is kept. People can disconnect it under Security.
- For passkeys we store the public key, a counter and the device name the person chose. The private key never leaves their device.
- "See the app as someone else" shows the menus and buttons a person gets, not their data. Each use is recorded in the audit log.

## Chat ticks, saved replies, HQ overview (Sprint 20E)

- In team chat, the other members of a chat can see how far you've read in that chat ("seen" ticks). Nobody outside the chat can, admins included.
- Saved replies are company text. A customer's name is filled in on the person's device when they use one, and is not stored with the reply.
- The HQ overview shows counts only: customers by status, seats, revenue and cell health. No customer business data.

## Data residency

> **Pilot-blocking (before real personal information is loaded in Sprint 48):** interim hosting is DigitalOcean, which has no African datacenter. See [ADR-0010](../adr/0010-cloud-provider.md) for the safeguards or move required before real personal information is loaded.

- Primary storage and backups for South African groups stay in South African regions.
- Disaster recovery to a second South African location where the chosen provider allows ([ADR-0010](../adr/0010-cloud-provider.md)).
- Sub-processors (e.g. WhatsApp, AI provider, email providers) are listed publicly with the data they receive.

## Retention defaults (configurable)

| Data                          | Default                                                                                                                                                                           |
| ----------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Audit events                  | 1 year (each group can choose 90 days to 7 years); `audit:prune` daily                                                                                                            |
| Financial and payroll records | 5 years minimum (per tax law; confirm with accountant)                                                                                                                            |
| Staff and leave records       | 3 years after the last entry (BCEA s31)                                                                                                                                           |
| Messages and jobs             | Life of subscription + 90 days, then deleted by `hq:delete-cancelled-data` after two emails (Sprint 53I, ADR-0149). HQ can switch this off (on by default); invoices stay for tax |
| Deleted users' personal data  | Erased or blanked when the owners approve, within 30 days of asking, unless legally retained                                                                                      |
| "Download my data" copies     | 7 days; `identity:purge-privacy-exports` daily                                                                                                                                    |
| Backups                       | 35 days rolling (bucket lifecycle)                                                                                                                                                |

## Sprint 21A: Integrations

- Keys for payment gateways, mail servers and IMAP accounts are encrypted at rest. They are never returned to a browser, and never written to the audit log: only the provider, the mode and non-secret settings are recorded.
- Platform keys set in HQ are encrypted in the control-plane database and in each cell's cache. They travel only over signed internal calls.
- Keys are tested with the provider before they are saved, and nothing else is sent to the provider during the test.
- An IMAP account first brings in only the latest 20 emails, not the whole mailbox. This is data minimisation.
- Hosts typed by customers are checked to be public, so the forms can't reach our private network.

## Sprint 21B: Client page

- People at a client hold only a name, role, email and cell number, which is what's needed to work with them.
- A client can be kept to the companies that serve them, so other companies in the group don't see them.
- Timeline entries come from each module with that module's own permission checks; nothing is copied into the client record.

## Sprint 21D: Leads from messages

- To suggest a lead, the latest customer message (up to 3,000 characters) goes to the AI provider. This happens only when someone presses "Make a lead", and the text is never used for training. Nothing is saved until a person confirms.
- WhatsApp follow-ups go only to the deal owner's own verified number, and buttons pressed from any other number change nothing.

## Sprint 21E: Sales numbers and the phone

- The numbers only count deals the person may already see, and the deals behind each figure follow the same rule.
- To tidy a dictated visit note, its text (up to 4,000 characters) goes to the AI provider only when someone presses "Tidy it up". It is never used for training, and nothing is saved until the person presses Save.

## Sprint 22A: Quotes

- A quote keeps only what a quote needs about the client: name, email, phone, address and VAT number. Each company keeps its own copy of what it last used for a client, under its own row-level security.
- "Write the lines for me" sends the description of the work (up to 3,000 characters) and the company's saved item names to the AI provider, only when someone presses "Suggest lines". It is never used for training, and nothing is saved until the person adds the lines.

## Sprint 22B: Sending quotes and the client's answer

- A quote link opens that one quote and nothing else; only a hash of the link is stored, and the page is rate-limited.
- When a client accepts online we keep their typed name, the time, their IP address and, if they drew one, their signature: the minimum needed to show they agreed. On WhatsApp we keep the number the quote was sent to.
- Notices to staff on the phone never name the client.

## Sprint 22C: Invoices and credit notes

- An invoice keeps the client's name, address, email and VAT number as they were when it was issued, because SARS requires them on a tax invoice over R5 000 and tax records must be kept for five years.
- The company's bank details are its own business information, shown only on its invoices; changes are in the audit log.
- The VAT summary CSV holds only what the tax invoices already show.

## Sprint 22D: Payments and reminders

- Card details never reach us: the payer types them on Paystack's or Payfast's own page. We keep the provider's reference, the amount and (for Paystack) the payer's email for the receipt.
- Provider notifications are accepted only when signed (Paystack) or signed and confirmed by the provider (Payfast).
- Reminders go only to the email or cell number on the invoice, for invoices still owed, and each company can turn them off.

## Sprint 23A: Purchase requests and goods received

- Photos on requests and deliveries are stored privately and open only through links that work for five minutes. Photos show in the page with a locked-down content policy; other files download.
- Reading a photo sends only that photo to the AI provider (not used for training). The prompt tells it to leave out names, phone numbers and ID numbers, and a person checks everything before asking.
- Supplier contact details on orders are business details the buyer types; nothing is collected from the supplier.

## Sprint 23B: Suppliers and the supplier portal

- Supplier records hold business contact details (a contact person's name, work email and phone) and documents (B-BBEE certificate, tax clearance). They are shared by the companies of one group only (row-level security on the group).
- The portal needs no account: a private link (48 random characters, only its hash stored, valid 90 days) shows that supplier only their own orders. Wrong or old links say only that the link isn't valid.
- Suppliers can update their contact details and send documents; every change is in the audit log. Bank details can't be changed in the portal (verified changes come in Sprint 23D).
- The name a supplier types when answering is kept on the order's history; their browser remembers it only on their own device.

## Sprint 23C: Supplier invoice inbox and quote questions

- Invoices arrive at addresses with a random 12-character part. Unknown addresses bounce, automated email is ignored, and the same email is kept once.
- Only the invoice file is sent to the AI provider (not used for training). The prompt tells it to leave out bank account numbers and personal details, and a person checks every field before an invoice is confirmed.
- Invoices that couldn't be routed are visible only to people who check supplier invoices in some company of the group, until one of them picks the company. After that, only that company's checkers see them.
- Questions to suppliers come from the company's own email connection. Replies come back to the invoice address and are matched by Message-ID or the invoice reference. Only the new part of a reply is kept.
- Quote questions keep the client's typed name and question on the quote.

## Sprint 23D: Protecting supplier payments

- Supplier bank account numbers are encrypted at rest (Laravel `encrypted` cast with the app key) and never returned by the API. Screens and emails show only the last four digits. These are business accounts that a supplier gives so it can be paid; they're kept only for paying them.
- A new account counts only after someone other than the requester phones the supplier on the number on file before the request, and records it. The supplier's contact on file is emailed about every request and every change.
- Bank confirmation letters are stored as private supplier documents behind signed links.
- Reasons given for going past an invoice warning are kept on the invoice and in the audit log, with who gave them.

## Sprint 24A: Project timeline

- No new personal data: the timeline shows jobs people can already see, with the owner's name as on the job.
- Dependencies and baselines hold only job ids and dates; they're company-scoped with RLS and deleted with the job.
- Moves go through the normal job update, so history and the audit log record who moved what and what moved with it.

## Sprint 24B: Timesheets

- Time entries hold who worked, on which job, on which day, for how long, and an optional note. No location, GPS or device data is collected (minimum data); a site check-in, if added later, will be opt-in.
- People see their own time; only `time.team.view` holders see the company's timesheets. Entries and sheets are company-scoped with RLS.
- Reminders go only to people who can be assigned work in that company, by their chosen channels.
- Approval decisions and reminders are in the audit log; nothing is sent to AI providers.

## Sprint 24C: Job costing

- Hourly cost rates are close to pay, so they're visible only to `time.rates.manage` (sensitive, finance and owners by default). People with `time.cost.view` see totals per job, never a person's rate; people logging time see budget health without money.
- The audit log records that rates changed, not the amounts. Rates are company-scoped with RLS.
- Billing hours puts names and hours on a draft invoice for a person to check before it's sent to the client.

## Sprint 24D: Supplier connections

- Supplier API keys are stored as SHA-256 hashes and signing secrets encrypted; suppliers see them once in their portal and staff never do. Removing a connection deletes them.
- The API returns only that supplier's orders with that company; every failed key gets the same answer, so it reveals nothing about which keys or suppliers exist.
- Updates to a supplier's system carry order and invoice details already shared with that supplier, signed, over https to public addresses only (checked before each send).
- Requests, approvals, key views, new keys and address changes are in the audit log.

## Sprint 25A: Service desk

- A ticket keeps only who asked (name, email, phone) and how it came in: the minimum needed to reply. If their email or phone matches a client, the ticket is linked to that client instead of copying more details.
- Tickets are jobs, so who can see them follows job permissions and company RLS; desk tables are company-scoped with RLS.
- Turning the desk on and making jobs from tickets are in the audit log.

## Sprint 25B: Client portal and ratings

- The help page collects only name, email, an optional cell number and the problem, and says what they're used for. The answer is the same whether or not the person is already a client.
- Private links store only a SHA-256 hash with the requester's email or phone, expire after 90 days, and show only that requester's tickets with that company.
- WhatsApp ratings are accepted only from the number the ticket was asked from. Ratings, replies and client messages are company-scoped with RLS and in the audit log where they change a ticket.

## Sprint 25C: Help articles

- Before a ticket goes to the AI to draft an article, emails, South African phone numbers, 13-digit ID-like numbers and the names of the requester and staff on the ticket are replaced. Only the ticket title and messages are sent, with no client record.
- Drafts never reach the help page on their own: a person with `desk.article.publish` checks and publishes them, and the editor warns them to check nothing is about one client.
- Article votes and views are counts only; we don't record who read or voted. Articles are company-scoped with RLS, and publishing and taking down are audited.

## Sprint 25D: Staff records

- Staff records hold only what runs the work: name, job title, team, manager, employment type, start and last day, a work email or cell, and a first-day note. No ID numbers, salary, bank details, home address or next of kin are collected here.
- Records are company-scoped with RLS. People who keep staff records see their company's records; managers see their own team; everyone sees their own. Contact details show only to those three. Changes are audited.
- Invites go to the work email or cell given, with the baseline staff role only.

## Sprint 26-0: Client photos and ticket threads

- Clients may attach up to 5 photos to a request. They're stored privately as files on the ticket's job, checked as images by content, and opened only through links that expire after 5 minutes; a client's link opens only their own ticket's photos.
- Client emails and WhatsApps already held in the Inbox are copied onto the ticket so the team sees one thread; nothing new is collected. Quoted email history is left out.

## Sprint 27B: Construction site

- A client's approval of a variation or snag sign-off keeps their typed name, the time and their IP address as evidence, nothing more.
- Site logs record the crew from timesheets (names and minutes) for the company only. Site photos are private and open through 30-minute signed links.

## Sprint 54C: Files, payroll, keys and backups

- **Malware scanning** happens inside our own cluster (ClamAV); files are never sent to another company to be checked.
- **The locked backup copy** is kept in South Africa (AWS Cape Town), encrypted before it leaves (age), for 35 days.
- **Employees are told** when the account their pay goes into is being changed, so they can stop a change they didn't ask for.
- **Each workspace's personal numbers** (tax, ID, bank) are encrypted with that workspace's own key.

## Sprint 54B: Phishing and abuse

- **Abuse reports** keep only what the reporter chooses to give: the reason, optional details and an optional email. The network address is kept as a one-way hash, to spot floods. Handled reports are deleted a year later.
- **Phishing warnings** are worked out from the email's own headers and links as it arrives; nothing is sent anywhere else.
- **Throwaway email addresses** are refused at sign-up, so we can always reach the account holder about their data.

## Sprint 52: Public launch

- **Sign-ups only to safeguarded cells** from launch: HQ switches this on in the same step that opens sign-ups.
- **While sign-ups are paused** everyone gets the same answer, so the sign-up page can't be used to find out whether an email has an account.

## Sprint 51: Launch review

- **Self-review against the eight conditions**, with evidence and what's open before launch: [popia-launch-review.md](popia-launch-review.md). A privacy lawyer still reviews it, and that's a launch check in HQ.
- **The load test uses synthetic people only**, made inside the staging cell by the pipeline. The command refuses to run on production.

## Sprint 48B: Importing real data and the starting point

- **Bulk imports of people, clients and jobs** are refused until HQ moves the workspace to "ready", which needs the cell's safeguards (ADR-0139).
- **Only what's needed is read:** contact, company and role for staff; contact for clients; work details for jobs. Unused columns are listed and ignored, never stored.
- **The starting point holds counts and the owner's estimates only:** no names, messages or clients.

## Sprint 48A: Hosting safeguards and copying a set-up

- **Section 72 and ADR-0010:** a cell outside South Africa takes real personal information only after HQ confirms six safeguards: an operator agreement, encryption at rest, a breach plan, an information officer, a written cross-border basis, and customers told where their information is kept. A South African region needs the first four.
- **Stage gate:** workspaces move from setup to ready to live only through HQ, and ready and live are refused until the cell's safeguards are confirmed. Each confirmation is audited with a note of the evidence.
- **Set-up files hold no personal information:** no people, inboxes, contact details, clients, messages or files. Named people in workflows become "the job's owner". The file is checked for changes and only the group's owner or admins can use it.

## Sprint 47B-3: My Buddy on the phone and WhatsApp

- **WhatsApp is off until the company switches it on,** and only answers staff from their own work number; customers' messages are never sent to the assistant.
- **The short sign-in** used to act for someone lasts minutes and is deleted straight after.
- **What goes to the AI provider** is the same as in the app: the person's words, their allowed actions and what they may see.

## Sprint 47B-2: Company, group and HQ assistants

- **Hand-over** uses only the companies the person already works in; nothing about other companies is sent.
- **The HQ assistant** sees what HQ staff see (customer names, status, counts), never business data inside workspaces, and keeps no conversation on the server.

## Sprint 47B-1: My Buddy

- **What it keeps:** the person's conversations, drafted plans and nickname for it, readable only by that person (own_only row-level security).
- **What goes to the AI provider:** the person's words, the list of actions they may take and the results of look-ups they're allowed to see. Never used for training (ADR-0011); no passwords, ID numbers or bank details are asked for.
- **Changes:** only after the person confirms, through the same API and audit as pressing the button themselves.

## Sprint 47A-3: Scale test and ISO 27001 readiness

- **Scale test data is synthetic** ("Scale workspace 1", made-up addresses and hashes) and rolled back at the end; no real personal information is used.
- **Placement** uses only counts of workspaces per cell.

## Sprint 47A-2: Moving a workspace between cells

- **What moves:** the workspace's rows and its people's accounts and sign-in records, from one of our cells to another, over signed calls. Nothing goes to anyone else.
- **What stays behind:** the workspace record and its addresses, marked moved, plus the archive. Both are removed after 7 days.
- **People in other workspaces** in the old cell keep their accounts there; only people who belonged to nothing else are removed.

## Sprint 47A-1: Enterprise cells

- **No personal information** moves when a cell is built: the control plane records the cell, its size and which customer it is for.
- **Where it is:** the region is chosen in HQ; the interim region and its safeguards are ADR-0010's.
- **Keys:** the cell's signing key is handed to its build once and never shown in HQ.

## Sprint 46B: Rewards v2 and the security bug bounty

- **Thanks by name:** off unless the person ticks it, per idea or issue. Only their first name and workspace name are sent to HQ and shown in What's new. Never their email or surname.
- **Badges and contributions:** worked out from the person's own ideas and issues; nothing new is stored; nobody else sees them.
- **Security reports:** the researcher's name and email, to reply and pay the reward; the finding itself, seen only by HQ admins and owners.
- **Hall of thanks:** a name and month, only for researchers who agreed. Never the finding or the email.

## Sprint 46A: Partner programme

- **About partners:** the business name, the contact person's name and email, and what we owe them. A payout label (like "FNB •••• 4021") is allowed; full account numbers aren't.
- **About invited businesses:** the business name and owner's email the partner gives us, to send the invitation; nothing else until they sign up.
- **What partners see:** only their own customers' workspace name, stage and number of paid people. Never business data.
- **What the control plane keeps:** the referral code with the workspace. No other sign-up detail.

## Sprint 45C: OneDrive, Google Drive and company sign-in

- **Drive connections:** each person's own, usable only by them. We keep the account address and an encrypted access token.
- **Files on jobs:** we keep the name, type, size and address of each linked file, never its contents. Opening a file uses the viewer's own Drive access.
- **Invoice copies:** invoice PDFs go only to the folder an owner, admin or finance person chose, in their own Drive. We keep the file name and when it was saved.
- **Company sign-in:**
  - we read the email and name from the company's own provider, and nothing else;
  - the client secret is encrypted;
  - new people join only when the owner switched that on, for the company's own domains.

## Sprint 45B: Public API and webhooks

- **What partners get:** with a key, only what its scopes open, in its one company, and never more than the person who made it may see.
- **Webhooks carry ids, numbers and statuses only.** No names, amounts or contact details leave in a webhook; the partner fetches details with its key, under the same permissions. The delivery log keeps these thin payloads for 30 days.
- **Key activity:** the route, the answer and the time of each request, kept 30 days. No request or response bodies.
- **Keys and secrets:** keys are stored only as a hash. Signing secrets are encrypted, and both are shown once. The audit log names the key behind each change.

## Sprint 44B: POPIA records

- **What we collect:** for a request, the person's name, how to reach them and what they asked; for a security compromise, what happened and how many people, never the affected people's details.
- **Who sees it:** only people with `compliance.popia.manage` (owners and admins, and whoever is made the Information Officer).
- **Notifications** say only that a request is due or a compromise was recorded: no names or details.

## Sprint 44A: Compliance checks

- **What we collect:** check answers, notes and photos of the premises, who did the check and when, and certificates with their copies. People aren't the subject; photos are of equipment and rooms.
- **Who sees it:** people with `compliance.record.view` or `.manage`. People who only do checks see the checks due, not the record.
- **Files:** photos and copies on the private disk in the group's folder, opened only through 30-minute signed links.

## Sprint 43C: Expense claims

- **What we collect:** the amount, date, place, category, an optional note and job, and the photo of the slip. Kilometre claims also hold where the person drove, which they write themselves.
- **AI reading:** only the slip photo is sent, never used for training. The reader is told to leave out card numbers, names, phone and ID numbers, and the person checks what was read before sending.
- **Who sees a claim:** the person who made it, the people asked to approve it, and people with `expenses.claim.view_all` or `expenses.claim.pay` in that company. Colleagues don't see each other's claims.
- **Slips:** stored in the person's own folder on the private disk, opened only through signed links that last 30 minutes.

## Sprint 43B: Contracts

- **What we collect:** the other party's business name, an optional reference and notes, and the signed copy. No personal details are asked for; notes are free text, so the form doesn't suggest any.
- **The signed copy:** on the private disk in the group's folder, opened only through a signed link that lasts 30 minutes, and never sent to an AI provider.
- **Who sees it:** people with `contracts.contract.view` in that company. Changes need `contracts.contract.manage` and are recorded in the audit log.

## Sprint 43A: Online bookings

- **What we collect:** a name, a cell number or email, an address only when we go to the client, and an optional note. That is all a booking needs.
- **What the page shows:** staff by first name only, when the company lets clients choose who they see. Calendars give only busy times, never titles.
- **The client's link:** a long random token, stored as a hash. It shows only that booking.
- **Spam protection:** a hidden field for robots and rate limits.

## Sprint 42C: Offline field work

- **Kept on the phone:** the day's visits and their job cards, so they open with no signal. They are cleared on signing out.
- **Waiting to send:** photos and signatures stay in the app's own storage until they are sent, and are then removed from the outbox.

## Sprint 42B: Job cards

- **What a job card holds:** the answers about the work, photos of the work, and the client's signature and typed name.
- **Photos:** opened only through short-lived signed links. The phone asks technicians to photograph the work, not people.
- **The client's report link:** private, signed and good for 30 days; it shows only that visit's report.
- **Retention:** reports are part of the job record and follow the company's retention settings for jobs.

## Sprint 42A: Field visits

- **What a visit holds:** the site address, and the client contact's name and number for that visit, so the technician can find them. Nothing else about the client.
- **Who can see it:** people who plan visits for the company, and the technician on that visit.
- **Leave:** field service is told only that someone is away on a day, never the type of leave or the reason.
- **Calendar:** visits go to the technician's own calendar, and to Outlook or Google only when they have connected it.

## Sprint 41C: Logbook, labels and the phone

- **The logbook:** shows business trips in full. Private trips show kilometres only; no places, as SARS needs none.
- **Who can download it:** only the driver who has the vehicle and the people who look after vehicles. Each download is audited.
- **Labels:** carry only the asset's link, tag, name, registration and company. The link opens nothing without signing in.
- **Trips waiting on the phone:** removed when the person signs out, like everything else waiting in the outbox.

## Sprint 41B: Vehicles and trips

- **What is kept:** a trip logbook of who drove, where, why, and the odometer readings. Vehicle papers hold dates and the insurer only; no policy numbers.
- **Who can see it:** only people who can see the company's equipment.
- **Download my data:** the person's trips are included.
- **Erasure:** the places on private trips are removed. Business trips stay for five years (Tax Administration Act, section 29), and the person is told why.
- **Delivery vans:** when they move to Equipment, only the van's own details and its driver go with them.

## Sprint 41A: Equipment and maintenance

Assets record who has each one and who logged each event (user ids, shown as names to people who can see assets). No other personal data is kept. Fault notes are free text; the form asks what is wrong with the equipment, not about people.

## Sprint 40C: Parts on jobs

Parts used record who used them (a user id) and the job. The phone camera is used only to read barcodes on the screen; no picture is taken or stored. Offline parts wait on the phone and are removed from it once sent, and on sign-out.

## Sprint 40B: Reorders

Reorder notifications name items only, never values or people. Purchase requests made from reorders are made as the person who taps, so they appear under their name, as any request does.

## Sprint 40A: Stock

Stock holds items, places, quantities and movements: business data, not personal data. The only personal data is who made each movement and who holds a van (a user id, shown as a name to people who can see stock), kept for the audit trail.

## Sprint 39C: Performance and sign-off

The load test uses invented people and figures only. The row-security change alters how often the tenant settings are read, not what any role can see, and the isolation tests prove that. The sign-off pack asks specialists to test on staging; real payroll data used for a parallel run stays in that company's account and follows its retention settings.

## Sprint 39B: Finance audit trail

The audit log download carries who did what, when, from which IP address, and the recorded changes (never secrets or full account numbers, which are not logged). It needs the audit log permission, is never cached, and the download itself is recorded.

## Sprint 39A: Finance dashboard

The dashboard shows totals from the books; the only names it shows are the customers who owe the most, already visible to the same people on the Customers tab.

## Sprint 38D: Payroll from elsewhere

SimplePay is read with a key kept encrypted on the Integrations page; only pay run accounting lines (totals per payroll item) are read, never employees’ personal details. Uploaded payroll journal files are read for their totals and not kept.

## Sprint 38C: Timesheets, leave and approval in pay runs

Payroll reads only totals from timesheets (minutes per week) and leave (days by type in the period) through published interfaces; it stores those totals on the payslip so the pay can be explained later. Leave reasons and notes are not read. Approval requests carry the take-home total and the number of people, not anyone’s individual pay.

## Sprint 38B: EMP501 and tax certificates

SARS requires each employee’s home address on their IRP5, so payroll now asks for it; the street is encrypted, and only payroll managers see it. The e@syFile file (which carries ID, tax and bank numbers as SARS requires) and each tax certificate are sent `no-store`; downloading the file is recorded in the audit log. People see only their own certificates.

## Sprint 38A: EMP201 and bank payments

The bank payments file is the only place full account numbers leave the platform. It is limited to people who manage payroll, only for final runs, never cached, and every download is recorded in the audit log. The screen tells people to keep the file safe and delete it once imported. The EMP201 record keeps amounts and SARS’s payment reference only, no personal data.

## Sprint 37C: Pay runs and payslips

Each person sees only their own payslips, and only once a run is final. Anyone else gets “not found”, so nobody learns whether a payslip exists. Payslip PDFs show ID and bank numbers only by their last four digits and are never cached. “Your payslip is ready” emails and pushes carry no amounts. A person’s data export now includes their payslip totals. Payslips are kept for five years with the other pay records (Tax Administration Act, section 29).

## Sprint 37B: PAYE, UIF and SDL

The pay calculator uses the pay details already held (pay, age from the date of birth, medical scheme members); it stores nothing new.

## Sprint 37A: Payroll

Payroll holds the most sensitive personal information on the platform. Only people with “Set up pay and see everyone’s salaries” see others’ pay. ID numbers, income tax numbers and bank account numbers are needed to pay people and report to SARS; they are checked, encrypted at rest and only ever shown by their last four digits. The audit log records which pay details changed, never their values. Pay records are kept for five years as the Tax Administration Act (section 29) requires.

## Sprint 36C: Moving over

Customers brought over keep only a name and email address. Unpaid invoices bring the customer’s name and the invoice lines. Trial balance files hold account totals only and aren’t kept after they’re read.

## Sprint 36B: Sync with Sage and QuickBooks

The same rules as Xero apply. For Sage (South Africa), which has no sign-in page, the Sage user’s email address and password are kept encrypted and used only to sync; a user just for the sync is recommended. Customer names and invoice and payment details go only to the company’s own Sage or QuickBooks company.

## Sprint 36A: Sync with Xero

Customer names and invoice and payment details are sent to the company’s own Xero organisation only when someone who manages the books connects it and chooses to send. Only the refresh token is kept, encrypted. Disconnecting stops all sending; links (ids and numbers) are kept so nothing is copied twice.

## Sprint 35C: Group consolidation

Group statements combine account totals from companies the person can already see; no personal information is added and nothing leaves the platform.

## Sprint 35B: Budgets

Budgets hold planned amounts per account and month, no personal information.

## Sprint 35A: Financial statements

Financial statements show account totals only, no personal information, to people who can see the company’s books.

## Sprint 34C: Statements

A statement goes only to the address on the client’s invoices or one typed by staff, through the company’s email connection. It shows the client’s own invoices and payments. Each send is audited with the address it went to.

## Sprint 34B: VAT201

The VAT201 shows amounts and the names already on invoices and in the books. A submitted return keeps its field amounts, the eFiling reference and who marked it. Nothing is sent to SARS by us.

## Sprint 34A: Customer and supplier ageing

Ageing shows names already on invoices and supplier invoices, and amounts. It is visible only to people who can see the company’s books. The Excel download contains names and amounts only.

## Sprint 33C: Reconciliation and bank feeds

A bank feed shares account details and transactions through Stitch only after a person signs in to their bank and agrees. We keep the refresh token, encrypted and replaced on every use, and the transactions themselves (as with statements). Turning the feed off deletes the token. A sign-off stores balances, counts, who signed and an optional note.

## Sprint 33B: Matching bank lines

Matching uses what is already in the books: invoice numbers, client and supplier names, amounts and dates. Nothing is sent outside the platform and no AI provider sees bank lines. Recording a payment on a client’s invoice is done by the person matching, under Billing’s own permission check.

## Sprint 33A: Bank statements

Bank lines keep the date, description, reference, amount and balance from the statement. Descriptions can name people the company paid or was paid by, so lines are treated as personal information: only people who can see the company’s books see them, and changes are audited. For a bank account we keep at most the last four digits of the number. The uploaded file is read in memory and not stored.

## Sprint 32D: E-invoices and the group view

An e-invoice carries what the tax invoice already shows: the client’s name, address, VAT number and the email or reference they gave. It is downloaded by a person who can see the invoice and isn’t sent anywhere by us. The group view shows company totals only.

## Sprint 32C: Automatic posting

Posting copies amounts, dates, document numbers and the client or supplier name already on the document into the entry description. No contact details are copied. Supplier and client ids stay ids.

## Sprint 32B: General ledger

Ledger lines can name a client or supplier by ID for statements later, never their personal details. Journals posted and reversed by hand are audited with the reason.

## Sprint 32A: Books and chart of accounts

The books hold accounts and amounts, not people. Who set up the books, changed an account or closed or reopened a month is in the audit log; the reason for reopening is kept there because the accountant needs it.

## Sprint 31D: POPIA review

Self-review against the eight conditions, with fixes. The independent review by a privacy lawyer is still to come.

- **Rights people use themselves.** Anyone can download a copy of what their workspace holds about them, at once (s23). They can ask for it to be deleted (s24). The owners answer within 30 days, and a decline needs a reason the person reads, with the Regulator named. Approved deletions erase chats, idea notes and sign-in details, and blank the account if no other workspace has it. Records the law keeps are named to the person.
- **Breaches.** HQ keeps a security-compromise log: affected customers are told at once (s21(2)); the Regulator is told on eServices when the data is ours; nothing closes until both are done. [Runbook](../operations/security-compromise.md).
- **Accountability.** The Information Officer is set in HQ and shown on the website's `/privacy` page. [Record of processing](record-of-processing.md) and [PAIA manual](../legal/paia-manual.md) drafted.
- **Retention checked:**
  - **Fixed:** the audit default here said 7 years; the code keeps 1 year (groups choose 90 days to 7 years). The table now matches the code. Staff and leave records (3 years) and download copies (7 days) were added.
  - **Matches:** backups (35 days); website questions (purged daily).
  - **Closed in Sprint 53I (ADR-0149):** a group's data is deleted automatically 90 days after it cancels, after an email about 30 days before and a last one 7 days before. The cell deletes every row, the people who belong to no other workspace, and every file. HQ keeps the invoices and billing name, because tax law asks for them, but drops card and debit-order tokens. HQ → Cancelled workspaces has one switch, on by default; switched off, nothing is deleted and the page warns what that means.
- **Minimum data.** The copy holds only the person's own rows. The breach email to owners carries what happened and what may be affected, but never the affected people's details.

## Sprint 31C: Quarantine

- A quarantine never deletes or exports anything: it stops changes and sending while HQ checks. The owners are told why, in plain words, when it starts and ends.
- Two HQ people are needed to start one; who asked, who approved, the evidence and the lifting note are kept in HQ and in the workspace's audit log.
- Messages from the customer's own customers keep arriving, so nothing is lost while it's in place.

## Sprint 31B: Recovery and status

- Backups are read by a read-only role and encrypted to a key only HQ holds; every restore goes into a new database first, never over live data.
- Putting one group back touches only that group's rows; other customers' data isn't read or changed.
- The status page shows regions and incidents only, never customer names or data.

## Sprint 31A: Penetration test

- Automated checks prove on every change that one customer, or one company, can't read another's records, and that every tenant table has row-level security.
- The session cookie is sent only over HTTPS in production.
- Report: [pen-test-2026-12.md](pen-test-2026-12.md).

## Sprint 30E: Website bot

- Email addresses and phone numbers are taken out of questions before they reach the AI provider or HQ; the AI sees only our published facts and the redacted question, and nothing is used for training.
- Demo bookings hold a name, an email or cell number, a business name and a day; they're used only to arrange the demo and deleted 90 days after the day. Questions nobody repeats are deleted after a year.
- The bot never looks up accounts or workspaces, so it can't reveal whether one exists.

## Sprint 30D: Rewards

- Rewards belong to the workspace, not a person: HQ's ledger holds the workspace id, the amount, and the idea's title. No names.
- Thank-you credit from staff needs a reason and is written to HQ's audit log; only staff who manage subscriptions can give it.

## Sprint 30C: Ideas and what's new

- Matching similar ideas is done by words on our own servers; no idea text goes to an AI provider.
- Issues only match the person's own issues (or all, for people who manage the board), so nobody sees another person's report.
- HQ still receives ideas without names; merging joins answers across workspaces, but no workspace sees another's items or people.
- "What's new, last seen" stays in the person's browser; we keep no record of who read what.

## Sprint 30B: Our WhatsApp

- The help link types only the workspace name and address; the person chooses what else to send. Support never asks for passwords and opens a customer's workspace only when asked, through HQ's audited view-as.

## Sprint 30A: Website and demo hubs

- A demo hub holds no personal data: only the business description, which goes to the AI provider just to suggest a setup and is never used for training.
- Keeping a demo hub asks for a name, email and password; the email is confirmed before it's used, and the answer never says whether the address has an account.
- Demo hubs nobody keeps are paused after three days.

## Sprint 29D: WhatsApp credit

- The record of each charge keeps Meta's message id, the category, whether the number is South African or not, and the business number used. It never keeps the customer's phone number or the message.
- Wallets and charges are company-scoped with RLS: a company admin sees only their company; group owners see all.
- Top-ups are confirmed by HQ with a signed call; amounts come from HQ, never from the browser.

## Sprint 29C: Subscriptions

- We never see or store card or bank account numbers. The customer types them on the provider's page, and we keep only the provider's token (encrypted) and a label such as "Visa •••• 4081".
- Billing details are the company name, invoice email, optional VAT number and address: what a tax invoice needs. They are kept at HQ, not in the workspace.
- The cell asks HQ with a signed call, only about its own workspaces. Payment results are always checked with the provider, never taken from the browser. The provider's webhook is signature-checked.

## Sprint 29B: Self sign-up

- Sign-up asks only for what's needed: the business name, a few optional sentences about the business, the owner's name, email and password, and an optional cell number for setup tips. Google sign-up uses only the name and verified address Google returns.
- The cell number is used only for getting-started tips. It is cleared when the tips stop: all steps done, the owner stops them, or the trial ends. Every tip email has a stop link.
- The business description is business information. It goes to the AI provider only to suggest a setup, never for training (ADR-0032).
- Answers never say whether an address has an account: email sign-up always says "check your email". A Google sign-up for an existing address gets the same answer and the existing-workspace email.
- Sign-up details are group-scoped with RLS.

## Sprint 29A: Packages

- HQ sends a cell only package data (modules, limits, offers), never business data; the call is signed and only the control plane may send it.
- Locking a module keeps its data; retention settings still apply.

## Sprint 28C: Client IT

- Devices hold what a technician needs (name, model, serial number, site, who uses it, warranty), never passwords; the form says so.
- A help article written for one client is never shown on the public help page or to other clients.
- Company-scoped with RLS; only people allowed in the company see a client's devices and contract.

## Sprint 28B-2: Tracking and fleet

- The tracking page shows the receiver their own delivery: what, where, when, stops ahead, their code, and afterwards the photo and who signed. It never shows the driver's location or surname. The link is stored hashed.
- Drivers' licence and PrDP dates are kept for compliance; only dispatchers and the driver see them, and reminders about a driver's papers go to that driver and the managers.

## Sprint 28B-1: Deliveries

- Stops hold an address and, when given, the contact's name and cell number; proof holds photos, the receiver's signature and typed name, and the time. The phone's location is stored only when the phone sends it.
- Drivers see their own stops, never the receiver's code; dispatchers see their company's. Company-scoped with RLS.
- Proof photos are on the private disk and open only through 30-minute signed links; they follow retention settings and are never sent to AI providers.

## Sprint 28A: Property

- Units hold the owner's name and contact details; leases hold the tenant's name, contact details, dates, rent and deposit; nothing more is asked. Company-scoped with RLS.
- The contractor's link shows the job and the address; the tenant's name and cell number appear only once the repair is approved, so the contractor can arrange access.
- The owner's and tenant's links show only their own repair or inspection; no account, the 48-character link is the key and is stored hashed. Signatures record the name typed, the time and the IP address in the audit log.
- Inspection and repair photos are on the private disk and open only through 30-minute signed links. They follow the company's retention settings and are never sent to AI providers.

## Sprint 27A: Client documents (FICA)

- FICA documents are collected only when staff ask, through a private link that works for 30 days; the client needs no account.
- Files are on the private disk and open only through five-minute signed links, for owners, admins and finance (`clients.documents.manage`). Every request, upload, decision and expiry is audited.
- Documents that run out are asked for again, not kept forever; retention settings apply. Documents are never sent to AI providers.
- The client's page shows only their own open work: reference, title, status and the next key date. No notes, people or money.

## Sprint 26C: Modules

- Every module declares what it keeps and marks personal information; owners see it in Settings → Modules before switching a module on. This list feeds the POPIA record of processing.
- Switching a module off hides and blocks it but keeps its data, so retention settings still apply; deleting data stays a separate, deliberate act.
- Leave's "who sees who's away" setting: colleagues only ever see that someone is away, never the kind of leave.

## Sprint 26B: Leave requests

- A reason is optional and limited to 500 characters; managers see it, nobody else. A reason for saying no is shown only to the person.
- Sick notes are health information: optional, photo or PDF up to 8 MB, stored on the private disk, opened only through a 5-minute signed link by the person and people who manage leave. They follow the company's retention settings and are never sent to AI providers.
- Calendars show leave as "On leave" with no type, so sick leave is never visible on a shared or synced calendar; assign lists show only the return date.
- WhatsApp "leave" replies only to a number on a staff record, and the reply holds balances, not dates or reasons.

## Sprint 26A: Leave

- Leave holds dates, leave types and day counts only; no reason is required for annual leave. Sick notes are kept by the employee for now (26B adds an optional photo, stored privately on the request).
- Everyone sees their own balances, managers their team's, people who manage leave their company's. Balance corrections are audited with a reason. Company-scoped with RLS.

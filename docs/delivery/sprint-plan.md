# Sprint plan

> Source of truth for sprint scope. Two-week sprints, one team of ~9–10 people. Estimates are re-checked at each phase gate.
>
> **Decided 2026-12-22:** all 47 build sprints (every module and all 15 industries) are completed before anyone uses the platform for real work. The pilot with Muzi's three companies follows Sprint 47 (Sprints 48–50), then the public launch (Sprints 51–52). Sprints 18–20 are acceptance reviews on staging, and Sprint 31 is a security checkpoint. From Sprint 21 every module publishes its actions in one standard form, so the My Buddy assistant (Sprint 47B) can use them. The PDF in [`docs/product`](../product/) predates this change and is regenerated at the next phase gate.
>
> Each sprint is delivered as sub-sprints. For every sub-sprint we review what the market leaders do, the gaps, and how to make it easier to use and to customise per group, company and person.

| Milestone | When                        | Meaning                                                                    |
| --------- | --------------------------- | -------------------------------------------------------------------------- |
| M1        | End of sprint 6 · week 12   | First production cell live; HQ console working                             |
| M2        | End of sprint 12 · week 24  | The full journey works end to end                                          |
| M3        | End of sprint 17 · week 34  | Owners set up and change everything themselves                             |
| M4        | End of sprint 20 · week 40  | Muzi accepts the full journey on staging (no live use yet)                 |
| M5        | End of sprint 31 · week 62  | Commercial features built; mid-way security checkpoint passed (not public) |
| M6        | End of sprint 39 · week 78  | Accounting and payroll complete                                            |
| M7        | End of sprint 47 · week 94  | Unified Work Hub v1.0 complete (all modules, all 15 industries)            |
| M8        | End of sprint 50 · week 100 | Pilot live with Gatsheni, Ekasi and Julocode                               |
| M9        | End of sprint 52 · week 104 | Public launch in South Africa                                              |

## Phase 0: Foundations (sprints 1–2)

Agree the blueprint and set up the way we build, so every later sprint moves fast and safely.

### Sprint 1: Discovery and architecture

- **Weeks:** 1–2
- **Goal:** Agree what we build and how.
- **Team focus:** Product, Design, Backend, DevOps
- **Depends on:** None

**Deliverables**

- [ ] Workshops with Gatsheni, Ekasi and Julocode to map today's workflows
- [ ] Record a baseline of how each company works today (for pilot results)
- [ ] Domain model: group, company, user, role, job, workflow, approval
- [ ] Architecture decisions written down: cells, tenancy, stack, cloud provider
- [ ] Security design and threat model; POPIA requirements list
- [ ] UX principles and first clickable prototype of the key screens

**Done when:** Architecture walkthrough and clickable prototype approved by Muzi.

### Sprint 2: Repository, pipelines and design system

- **Weeks:** 3–4
- **Goal:** Set up the engine room.
- **Team focus:** DevOps, Backend, Web, Mobile, Design
- **Depends on:** Sprint 1

**Deliverables**

- [ ] One repository: api, web, mobile, site and shared packages
- [ ] Automated build, tests and security scans on every change
- [ ] Development and staging environments; cell defined as code
- [ ] Monitoring, logging and error tracking baseline
- [ ] Design system v1: colours, type, spacing, core components (web and mobile)
- [ ] API conventions and automatic API client generation

**Done when:** A test feature goes from code to a test cell automatically, with tests and scans passing.

## Phase 1: Platform core (sprints 3–6)

Build the structure everything sits on: accounts, groups, companies, branding, roles and the first live cell.

### Sprint 3: Identity and sign-in

- **Weeks:** 5–6
- **Goal:** Let people create accounts and sign in securely.
- **Team focus:** Backend, Web, Mobile, DevOps
- **Depends on:** Sprint 2

**Deliverables**

- [ ] Sign-up, sign-in, password reset
- [ ] Two-step sign-in; passkeys groundwork
- [ ] Invite people by email or cell number
- [ ] Customer directory in the control plane
- [ ] Edge routing: each address finds its cell

**Done when:** A new group signs up, invites a colleague, and both sign in with two-step security.

### Sprint 4: Groups, companies and branding

- **Weeks:** 7–8
- **Goal:** Model groups and companies with their own identity.
- **Team focus:** Backend, Web, Design, DevOps
- **Depends on:** Sprint 3

**Deliverables**

- [ ] Create a group and add companies
- [ ] Logo, colours and wording per company
- [ ] Custom web address per company, with automatic HTTPS
- [ ] Branded sign-in page per company
- [ ] Company switcher for people in several companies

**Done when:** Gatsheni, Ekasi and Julocode each have their own branded sign-in page and web address.

### Sprint 5: Roles, permissions and audit

- **Weeks:** 9–10
- **Goal:** Make sure everyone sees exactly what they should.
- **Team focus:** Backend, Web, QA
- **Depends on:** Sprint 4

**Deliverables**

- [x] Roles given per company; custom roles
- [x] Permission engine in the app and in the database (row-level security)
- [x] Free guests limited to their own job
- [x] Hidden fields by role (e.g. salaries)
- [x] Audit log v1: who did what, and when
- [x] Grace period before compulsory two-step sign-in, bulk invites and invite links (Sprint 3 competitor review)

**Done when:** A technician sees only Ekasi's work; a guest sees only their job; every change is in the audit log.

### Sprint 6: HQ console and first live cell

- **Weeks:** 11–12
- **Goal:** Give HQ control and switch on production.
- **Team focus:** DevOps, Backend, Web
- **Depends on:** Sprint 5

**Deliverables**

- [x] HQ console: customers, draft packages, feature switches
- [x] Module and template registry (skeleton)
- [x] First production cell as code (interim `fra1` per ADR-0010; applied with HQ approval, South African region before the pilot)
- [x] Backups, alerts, uptime monitoring
- [x] Baseline load test (k6 script and CI query budgets; first staging run once applied)
- [x] Guest roles don't count towards paid seats in packages (Sprint 5 competitor review)

**Done when:** HQ console working; first production cell live and monitored. Milestone M1.

## Phase 2: Work hub (sprints 7–12)

Make the everyday journey work end to end: inbox, jobs, WhatsApp, calendar, approvals, escalation and dashboards.

### Sprint 7: Jobs and tasks

- **Weeks:** 13–14
- **Goal:** Every piece of work gets an owner and a deadline.
- **Team focus:** Backend, Web, Mobile
- **Depends on:** Sprint 6

**Deliverables**

- [x] Jobs with owner, deadline, status, priority and history
- [x] Comments, mentions and attachments
- [x] List, board and timeline views
- [x] Mobile app shell: sign-in, "My work", job details
- [x] Share jobs with guests through access grants (ADR-0020); load-test guests with many grants

**Done when:** Staff create and update jobs on web and phone; supervisors see their team's board.

### Sprint 8: Unified inbox: email

- **Weeks:** 15–16
- **Goal:** Bring email into one shared inbox.
- **Team focus:** Backend, Web, AI
- **Depends on:** Sprint 7

**Deliverables**

- [x] Connect Microsoft 365 and Google mailboxes
- [x] Shared inbox per company and for the group
- [x] One tap turns an email into a job, linked both ways
- [x] Reply from the hub; forwarding address as a fallback
- [x] Branded emails: company name and logo on invitations, resets and notifications (Sprint 4 competitor review)
- [x] Tell admins when someone asks to join; confirm email ownership so domain-limited invite links can approve automatically (Sprint 5)

**Done when:** An email to info@ appears in the inbox, becomes a job, and the reply goes out from the hub.

### Sprint 9: WhatsApp and team chat

- **Weeks:** 17–18
- **Goal:** Bring WhatsApp and chat into the work.
- **Team focus:** Backend, Web, Mobile
- **Depends on:** Sprint 8

**Deliverables**

- [x] WhatsApp Business connection: messages into the inbox, replies out
- [x] Message templates for updates
- [x] Chat on the job, direct and group messages
- [x] Live updates on screen; push notifications on phones

**Done when:** A client's WhatsApp becomes a job; the team discusses it on the job; the client gets a reply.

### Sprint 10: Calendar and documents

- **Weeks:** 19–20
- **Goal:** Dates and documents in the same place as the work.
- **Team focus:** Backend, Web, Mobile
- **Depends on:** Sprint 9

**Deliverables**

- [x] Built-in calendar with two-way Outlook and Google sync
- [x] Job deadlines and site visits appear in calendars
- [x] Meetings linked to jobs, with notes
- [x] Documents on jobs, templates and e-signature v1

**Done when:** A site visit booked on a job appears in the technician's Outlook; the client signs a document online.

### Sprint 11: Approvals, time targets and escalation

- **Weeks:** 21–22
- **Goal:** Decisions in minutes; nobody has to chase.
- **Team focus:** Backend, Web, Mobile, AI
- **Depends on:** Sprint 10

**Deliverables**

- [x] Approval chains by amount, type or company
- [x] Approve in the app, by email or from WhatsApp
- [x] Time targets counted in working hours and SA public holidays
- [x] Reminders at 50% and warnings at 75% of time
- [x] Escalation chain with an automatic summary

**Done when:** A R185,000 quote reaches Muzi on WhatsApp and is approved; a stalled job escalates on its own.

### Sprint 12: Dashboards and end-to-end hardening

- **Weeks:** 23–24
- **Goal:** Everyone sees what matters; the journey works end to end.
- **Team focus:** Web, Mobile, Backend, QA
- **Depends on:** Sprint 11

**Deliverables**

- [x] Dashboards for staff, supervisor, company owner and group owner
- [x] Morning summary on WhatsApp
- [x] Search across jobs, messages and documents
- [x] Offline jobs on the phone, v1
- [x] Performance and security review
- [x] Group view across companies with a company filter (Sprint 4 competitor review)

**Done when:** The full journey (enquiry to close, across companies) runs end to end. Milestone M2.

## Phase 3: Self-service (sprints 13–17)

Let owners set up and change everything themselves: workflow builder, chat and voice, routing and the guide.

### Sprint 13: Workflow engine

- **Weeks:** 25–26
- **Goal:** Workflows run as data that businesses can change.
- **Team focus:** Backend, QA
- **Depends on:** Sprint 12

**Deliverables**

- [x] Workflow definitions stored as data, with versions
- [x] Running work stays on the version it started on
- [x] Steps: trigger, task, condition, approval, message, escalation, handover
- [x] Test-run mode with sample requests

**Done when:** A workflow is changed and tested without any code change; running jobs are unaffected.

### Sprint 14: Visual workflow builder

- **Weeks:** 27–28
- **Goal:** Owners see and edit workflows as a simple flow.
- **Team focus:** Web, Design, Backend
- **Depends on:** Sprint 13

**Deliverables**

- [x] Drag-and-drop canvas with step palette
- [x] Step settings panel
- [x] Plain-English summary of every workflow
- [x] Undo and version history
- [x] Only admins can switch workflows on; staff can suggest
- [x] Locked group-rule steps inside company workflows

**Done when:** A company owner builds a quote workflow by dragging steps, tests it and switches it on.

### Sprint 15: Build by chat and voice; custom forms

- **Weeks:** 29–30
- **Goal:** Owners describe changes in their own words.
- **Team focus:** AI, Backend, Web, Mobile
- **Depends on:** Sprint 14

**Deliverables**

- [x] Chat and voice note (including WhatsApp voice notes) turned into draft workflows
- [x] Draft always opens in the builder for review
- [x] Custom forms and fields
- [x] Company wording (e.g. "matter" instead of "job")

**Done when:** A 30-second voice note becomes a correct draft workflow that the owner checks and switches on.

### Sprint 16: Routing and work between companies

- **Weeks:** 31–32
- **Goal:** Every request finds the right company and person.
- **Team focus:** Backend, AI, Web
- **Depends on:** Sprint 15

**Deliverables**

- [x] Front-door routing: channel, known client, request type, split, not sure
- [x] Requests needing two companies become linked jobs
- [x] Triage queue with a time limit and escalation
- [x] Company assignment by skill, workload or turns
- [x] Work orders between companies; transfer with full history; shared client list

**Done when:** "App and Wi-Fi" is split between Julocode and Ekasi automatically; Julocode sends Ekasi a work order.

### Sprint 17: Setup from a description; the guide

- **Weeks:** 33–34
- **Goal:** A company sets itself up from a few sentences.
- **Team focus:** AI, Web, Mobile, Design
- **Depends on:** Sprint 16

**Deliverables**

- [x] Company description suggests industry, modules, roles, workflows and dashboard
- [x] Draft routing rules for the group owner to approve
- [x] Built-in guide: explain, "show me", "do it for me" with approval
- [x] Guided tours for each role
- [x] Template studio v1 for HQ
- [x] Favicon and app icon per company; personal preferences (light/dark, language) (Sprint 4 competitor review)

**Done when:** A new company goes from description to working in under a day, without help. Milestone M3.

## Phase 4: Acceptance (sprints 18–20)

Prove the full journey against Muzi's real workflows on staging, without anyone depending on it for real work yet.

### Sprint 18: Acceptance preparation

- **Weeks:** 35–36
- **Goal:** Muzi's companies modelled end to end on staging.
- **Team focus:** Product, Backend, Web, QA
- **Depends on:** Sprint 17

**Deliverables**

- [x] IT services pack v1 from Ekasi's and Julocode's workflows
- [x] Gatsheni group rules and approval limits
- [x] Import tools for contacts, clients and staff (tested with sample data)
- [x] Baseline measures agreed for the later pilot (proposed; Muzi to agree)
- [x] "Suggest an idea" and "Report an issue" buttons v1

**Done when:** All three companies set up on staging from the pack with sample data.

### Sprint 19: Acceptance walkthroughs

- **Weeks:** 37–38
- **Goal:** Muzi and his teams walk through their real scenarios.
- **Team focus:** All
- **Depends on:** Sprint 18

**Deliverables**

- [x] Guided walkthroughs with each company: enquiry to job to approval to close (scripts written and rehearsed; Muzi to walk them)
- [x] Mobile walkthroughs for field staff (script written; ideas, issues and light/dark now on the phone)
- [x] Feedback captured on the idea board (from web and phone)
- [x] Fast fixes (from the rehearsal)

**Done when:** Each company has walked its main scenarios end to end on staging.

### Sprint 20: Acceptance learnings

- **Weeks:** 39–40
- **Goal:** Improve from the walkthroughs.
- **Team focus:** All
- **Depends on:** Sprint 19

**Deliverables**

- [x] Fix and polish from walkthrough feedback (from the rehearsal; Muzi's findings to add)
- [x] Performance improvements
- [x] Decide changes for the rest of the build

**Done when:** Muzi accepts the full journey on staging. Milestone M4.

## Phase 4b: Ease of use (sprints 20A–20G)

Added after the review of Sprints 1–20 (see the [ease-of-use scorecard](ux-scorecard.md)): the engine was strong but the screens were text and forms first. Seven sprints make everything visual and easy before the business modules, so that every sprint scores at least 9 out of 10. With the My Buddy sprint (47B), the pilot moves from Sprints 48–50 to 56–58 and the launch to 59–60. The sprint numbers below are kept as they are, so links stay stable.

### Sprint 20A: Menu and look

- [x] Menu grouped by what people do, with icons, counts, pins and an icons-only mode; a bottom bar on phones
- [x] Visual language: icons, faces (initials), priority colours, pictures in empty screens and dashboard tiles
- [x] Quick bar (Ctrl K): go anywhere, create, search or ask the guide

### Sprint 20B: Work you can see

- [x] Job board with drag-and-drop, faces, priority colours and due chips; list with edit in place and bulk changes; timeline
- [x] Checklists inside jobs with owner, due date and progress; My work as a board
- [x] Calendar month and day views with drag to reschedule; inbox with faces and quick actions
- [x] Dashboard charts and tiles people choose

### Sprint 20C: A builder anyone can use, with AI

- [x] Build by chat or voice first: describe it, watch the flow appear, change it by asking, confirm to switch on
- [x] Simple builder: steps as sentences with blanks, "+" between steps; the detailed builder behind "Advanced"
- [x] Visual template gallery; drag-and-drop forms with a live preview
- [x] The same sentence style for approval rules, time targets and routing

### Sprint 20D: Signing in and access

- [x] Sign in with Google, Microsoft or a passkey; two-step rules still apply; on the phone too
- [x] Roles chosen per area (no access, can see, full access) and shown as cards
- [x] See the app as a person or a role, with changes off and an audit entry
- [x] Company switcher with logos, recent companies first and search

### Sprint 20E: Talking and running the group

- [x] Team chat that looks and feels like WhatsApp: bubbles, replies, reactions, unread marks
- [x] Inbox saved replies and keyboard shortcuts
- [x] HQ console with charts and health cards
- [x] Ideas as a board people vote on

### Sprint 20F: Seeing and changing things

- [x] Calendar: drag to resize; documents as a grid with previews
- [x] Click a chart to see the jobs behind it
- [x] Workflow run history as a picture; drag to reorder steps
- [x] Routing rules edited as sentences; approve several at once on the phone

### Sprint 20G: Finishing and the final rating

- [x] Screen designs for the discovery documents; pictures for big empty screens
- [x] Recurring jobs and task templates
- [x] A speed panel people can see
- [x] Final rerating of Sprints 1–20: at least 9 out of 10 for every sprint

## Phase 5: Business modules, wave 1 (sprints 21–26)

Add the modules businesses need most: CRM, quotes and invoicing, purchasing, projects, service desk, timesheets and HR.

### Sprint 21: CRM and sales

- **Weeks:** 41–42
- **Goal:** Track leads, clients and deals.
- **Team focus:** Backend, Web, Mobile
- **Depends on:** Sprint 20

**Sub-sprints** (each with a leader review and a rating; see the definition of done)

- [x] 21A: Integrations hub: payments, email in and out, WhatsApp and calendars on one page, with keys tested before saving; platform keys in HQ ([ADR-0043](../adr/0043-integrations-hub-and-platform-keys.md))
- [x] 21B: One page per client: contacts, messages, jobs, quotes and money on a timeline; clients shared with the group per client
- [x] 21C: Sales pipeline board: drag deals, value per stage, stuck deals glow, stage rules as sentences
- [x] 21D: Inbox to lead in one tap (AI fills it in, a person confirms); follow-up reminders on WhatsApp
- [x] 21E: Sales dashboard you click into; sales on the phone (log a visit by voice, move a deal)

**Done when:** An enquiry becomes a lead, moves through the pipeline and becomes a client.

### Sprint 22: Quotes and invoicing

- **Weeks:** 43–44
- **Goal:** From quote to payment in one flow.
- **Team focus:** Backend, Web
- **Depends on:** Sprint 21

**Deliverables**

- [ ] Quotes with approval, sent and signed online
- [ ] Invoices with 15% VAT; credit notes
- [ ] Online payment links (e.g. Paystack, PayFast)
- [ ] Payment reminders

**Sub-sprints** (each with a leader review and a rating; see the definition of done)

- [x] 22A: Quote builder you edit on the page: SA VAT per line, saved items, "write the lines for me" (AI suggests, a person checks), numbers and details per company ([ADR-0046](../adr/0046-quotes-vat-and-billing-module.md))
- [x] 22B: Approval before sending; the client accepts and signs online or on WhatsApp ([ADR-0047](../adr/0047-quote-approval-sending-and-acceptance.md))
- [x] 22C: Quote to invoice, credit notes, numbering per company, VAT summary ([ADR-0048](../adr/0048-invoices-credit-notes-and-vat-summary.md))
- [x] 22D: Payment links through the Integrations connections, a "who owes us" board, polite reminders (WhatsApp first) ([ADR-0049](../adr/0049-payments-receivables-and-reminders.md))

**Done when:** A quote is approved, accepted, invoiced and paid online.

### Sprint 23: Purchasing, suppliers and supplier invoices

- **Weeks:** 45–46
- **Goal:** Control spending, and take in supplier invoices however suppliers send them ([ADR-0019](../adr/0019-supplier-invoices-vendor-api-and-e-invoicing.md)).
- **Team focus:** Backend, Web, Mobile
- **Depends on:** Sprint 22

**Deliverables**

- [x] Purchase requests and approvals (23A, [ADR-0050](../adr/0050-purchase-requests-orders-and-goods-received.md))
- [x] Purchase orders and goods received (23A)
- [x] Supplier records shared across the group; suppliers join free (supplier portal) (23B, [ADR-0051](../adr/0051-group-suppliers-and-supplier-portal.md))
- [x] Supplier invoice inbox: a hosted invoice address per company, plus forwarding or a connected mailbox; AI reads the invoice, a person confirms (23C, [ADR-0052](../adr/0052-supplier-invoice-inbox.md))
- [x] Invoices routed to the right company (address, order number, VAT number, supplier rule) and into its invoice workflow (23C)
- [x] Two-way thread with the supplier on each invoice (email reply, portal message) (23C)
- [x] Bank-detail change verification and duplicate invoice checks, with three-way matching (23D, [ADR-0053](../adr/0053-payment-protection.md))

**Done when:** A technician requests parts, the supervisor approves, the order goes to the supplier; and an MCS invoice sent to the group reaches Julocode's finance team, a query goes back to MCS, and the answer returns to the same thread.

### Sprint 24: Projects, job costing and timesheets

- **Weeks:** 47–48
- **Goal:** Know where time and money go.
- **Team focus:** Backend, Web, Mobile
- **Depends on:** Sprint 23

**Deliverables**

- [x] Projects with milestones, dependencies, critical path and baselines (24A, [ADR-0054](../adr/0054-project-timeline.md)) and budgets (24C)
- [x] Actual cost against budget (24C, [ADR-0056](../adr/0056-job-costing.md))
- [x] Timesheets on web and phone, against jobs and clients (24B, [ADR-0055](../adr/0055-timesheets.md))
- [x] Billable hours to invoices (24C)
- [x] Vendor API and webhooks (24D, [ADR-0057](../adr/0057-supplier-connections.md)): supplier connection page per company, per-supplier keys the company approves, signed status updates back to the vendor's platform

**Done when:** A project shows live cost against budget from timesheets and purchases.

### Sprint 25: Service desk and HR basics

- **Weeks:** 49–50
- **Goal:** Support targets and staff records.
- **Team focus:** Backend, Web
- **Depends on:** Sprint 24

**Deliverables**

- [x] Support tickets with response and fix targets (25A, [ADR-0058](../adr/0058-service-desk.md))
- [x] Client portal for tickets (25B, [ADR-0059](../adr/0059-client-portal-and-ratings.md)), with WhatsApp replies and one-tap ratings
- [x] Help articles from fixed tickets (25C, [ADR-0060](../adr/0060-help-articles.md)): AI drafts without personal details, a person publishes, answers shown on the help page
- [x] Staff records and onboarding checklists (25D, [ADR-0061](../adr/0061-staff-records-and-onboarding.md)), with leaving checklists and an invite to join

**Done when:** A client logs a ticket in the portal; it's fixed within target; a new hire's onboarding is tracked.

### Sprint 26: HR and leave; module framework

- **Weeks:** 51–52
- **Goal:** Finish wave 1 and lock the plug-in model.
- **Team focus:** Backend, Web, QA
- **Depends on:** Sprint 25

**Deliverables**

- [x] 26-0: Sprint 25 gaps closed ([ADR-0062](../adr/0062-closing-sprint-25-gaps.md)): one ticket thread, client photos, repeat questions, checklist "who"
- [x] 26A: leave types and balances with the BCEA built in ([ADR-0063](../adr/0063-leave-types-and-balances.md))
- [x] 26B: leave requests, approvals and who's away ([ADR-0064](../adr/0064-leave-requests-approvals-and-whos-away.md))
- [x] 26C: module framework finalised: manifest v1, Settings → Modules, generated settings ([ADR-0065](../adr/0065-module-manifest-v1-and-company-modules.md))
- [x] 26D: regression and speed: pages on demand, budgets in every PR, staging load test ([ADR-0066](../adr/0066-speed-budgets.md))

**Done when:** Leave approved on a phone and shown in calendars; a new module installs without touching others.

## Phase 6: Industries and commercial build (sprints 27–31)

Five full industry packs, packages and billing, website and feedback portal, built and tested but not opened to the public, then a mid-way security checkpoint.

### Sprint 27: Industry packs: professional services and construction

- **Weeks:** 53–54
- **Goal:** Two more launch industries.
- **Team focus:** Product, Backend, Web, Design
- **Depends on:** Sprint 26

**Deliverables**

- [x] 27A: professional services pack: key dates, FICA documents, one-step billing ([ADR-0067](../adr/0067-professional-services-pack.md))
- [x] 27B: construction pack: variations, site logs, snags, safety inspections ([ADR-0068](../adr/0068-construction-site.md))
- [ ] Built and tested with founding businesses: kit and first steps ready ([ADR-0069](../adr/0069-first-steps-and-founding-trials.md)); sessions wait for the businesses

**Done when:** Founding businesses in both industries set up from the pack and confirm it fits.

### Sprint 28: Industry packs: property and logistics

- **Weeks:** 55–56
- **Goal:** Complete the five launch packs.
- **Team focus:** Product, Backend, Web, Mobile
- **Depends on:** Sprint 27

**Deliverables**

- [x] Property pack: tenant repairs by WhatsApp, leases, inspections ([ADR-0070](../adr/0070-property-pack.md))
- [x] Transport and logistics pack: dispatch, proof of delivery, fleet reminders ([ADR-0071](../adr/0071-deliveries-dispatch-and-proof.md), [ADR-0072](../adr/0072-tracking-and-fleet-reminders.md))
- [x] IT services pack v2 from acceptance lessons ([ADR-0073](../adr/0073-client-it-devices-and-contracts.md))

**Done when:** All five packs ready and approved by founding businesses.

### Sprint 29: Packages, billing and WhatsApp credits

- **Weeks:** 57–58
- **Goal:** Customers can buy and pay.
- **Team focus:** Backend, Web
- **Depends on:** Sprint 28

**Deliverables**

- [x] Packages and entitlements managed in HQ ([ADR-0074](../adr/0074-packages-and-entitlements.md))
- [x] Self sign-up and free trial (built behind a feature flag; opened at launch) ([ADR-0075](../adr/0075-self-sign-up-and-free-trial.md))
- [x] Subscriptions in rand, by card or debit order; VAT invoices ([ADR-0076](../adr/0076-subscriptions-in-rand.md))
- [x] WhatsApp credit wallet, split between companies ([ADR-0077](../adr/0077-whatsapp-credit-wallet.md))

**Done when:** On staging, a new group signs up, trials, subscribes and buys WhatsApp credits without help.

### Sprint 30: Website, onboarding and feedback portal

- **Weeks:** 59–60
- **Goal:** Customers find us, try us and help shape us.
- **Team focus:** Web, Design, AI
- **Depends on:** Sprint 29

**Deliverables**

- [x] Marketing website with the "build my hub" demo ([ADR-0078](../adr/0078-website-and-build-my-hub.md))
- [x] WhatsApp sales and support channel ([runbook](../operations/our-whatsapp-sales-and-support.md))
- [x] Idea board with voting and status updates ([ADR-0079](../adr/0079-idea-board-duplicates-and-whats-new.md))
- [x] Rewards v1: credits for accepted ideas and confirmed bugs ([ADR-0080](../adr/0080-rewards-for-ideas-and-bugs.md))
- [x] Website bot: answers questions about Unified Work Hub from our own pages and help, books a demo, and starts the "build my hub" demo (no customer data) ([ADR-0081](../adr/0081-website-bot.md))

**Done when:** On staging, a visitor describes their business on the website and lands in a working hub.

### Sprint 31: Security checkpoint

- **Weeks:** 61–62
- **Goal:** Check security and performance half-way, while fixes are still cheap.
- **Team focus:** All
- **Depends on:** Sprint 30

**Deliverables**

- [x] Internal penetration test and fixes ([report](../security/pen-test-2026-12.md), [ADR-0082](../adr/0082-security-guards-in-ci.md))
- [ ] Independent penetration test by an outside firm, before launch (brief written: [pen-test-brief.md](../security/pen-test-brief.md); still to do: book the firm, then confirm in HQ → Launch readiness)
- [x] Disaster-recovery drill, single-group restore and public status page ([runbook](../operations/disaster-recovery.md), [ADR-0083](../adr/0083-recovery-drill-group-restore-and-status-page.md))
- [ ] Load test to launch targets on staging (Sprint 51: started from HQ → Launch readiness with no manual command, [ADR-0144](../adr/0144-launch-readiness.md); still to do: run it once staging is up)
- [x] Quarantine tool for any group ([ADR-0084](../adr/0084-workspace-quarantine.md), [runbook](../operations/quarantine.md))
- [x] POPIA self-review and fixes: download my data, deletion requests, security-compromise log, Information Officer on `/privacy`, record of processing, PAIA manual draft ([ADR-0085](../adr/0085-popia-self-service-rights-and-breach-log.md), [findings](../security/popia.md#sprint-31d-popia-review))
- [ ] Independent POPIA review by a privacy lawyer, before launch (brief: the findings, record of processing and PAIA manual)
- [x] Delete a group's data automatically 90 days after it cancels (found in the POPIA retention check). Built in Sprint 53I with two emails first and an HQ switch, on by default ([ADR-0149](../adr/0149-deleting-cancelled-workspaces.md))

**Done when:** Security test findings fixed; load and recovery tests passed. Milestone M5.

## Phase 7: Finance suite (sprints 32–39)

Build accounting and payroll into the platform, with optional sync to Sage, Xero, QuickBooks and SimplePay.

### Sprint 32: Accounting foundations

- **Weeks:** 63–64
- **Goal:** The books, inside the platform.
- **Team focus:** Backend, Web
- **Depends on:** Sprint 31

**Deliverables**

- [x] Chart of accounts per industry
- [x] Journals, general ledger, financial periods
- [x] Books per company, ready for the group
- [x] Invoice data in the Peppol / EN 16931 structure, ready for SARS e-invoicing

**Sub-sprints** (each with a leader review and a rating; see the definition of done)

- [x] 32A: Books per company from an industry chart of accounts; months you close and owners reopen with a reason ([ADR-0086](../adr/0086-accounting-books-and-chart-of-accounts.md))
- [x] 32B: Journals and the general ledger: balanced, unchangeable entries, reversals, opening balances, trial balance ([ADR-0087](../adr/0087-general-ledger.md))
- [x] 32C: Invoices, credit notes, payments and supplier invoices post to the ledger by themselves; where each item and supplier lands ([ADR-0088](../adr/0088-automatic-posting.md))
- [x] 32D: Invoices in the Peppol / EN 16931 structure; the group's books side by side, ready for consolidation ([ADR-0089](../adr/0089-e-invoices-and-group-books.md))
- [ ] Run the e-invoice XML through the official Peppol validator before offering e-invoices to clients

**Done when:** Invoices and purchases post to the ledger automatically.

### Sprint 33: Banking and reconciliation

- **Weeks:** 65–66
- **Goal:** Match money in and out.
- **Team focus:** Backend, Web
- **Depends on:** Sprint 32

**Deliverables**

- [x] Bank feeds and statement import
- [x] Reconciliation rules and matching
- [x] Payments matched to invoices and bills

**Sub-sprints** (each with a leader review and a rating; see the definition of done)

- [x] 33A: Bank accounts and statement import (OFX and every SA bank's CSV), with a preview and no duplicates ([ADR-0090](../adr/0090-bank-accounts-and-statement-import.md))
- [x] 33B: Matching: suggestions, rules, payments matched to invoices and supplier invoices ([ADR-0091](../adr/0091-bank-matching-and-rules.md))
- [x] 33C: Reconciling a month and signing it off; bank feeds through Stitch under Integrations ([ADR-0092](../adr/0092-reconciliation-and-bank-feeds.md))
- [ ] First live Stitch bank-feed run once the group's Stitch keys are added (as secrets)

**Done when:** A month of bank transactions reconciled with most matched automatically.

### Sprint 34: Debtors, creditors and VAT

- **Weeks:** 67–68
- **Goal:** Who owes what, and VAT done right.
- **Team focus:** Backend, Web
- **Depends on:** Sprint 33

**Deliverables**

- [x] Customer and supplier accounts, ageing
- [x] VAT reports for VAT returns
- [x] Statements and reminders

**Sub-sprints** (each with a leader review and a rating; see the definition of done)

- [x] 34A: Customer and supplier accounts and ageing, tied to Debtors and Creditors ([ADR-0093](../adr/0093-customer-and-supplier-ageing.md))
- [x] 34B: VAT201 report from the books ([ADR-0094](../adr/0094-vat201-from-the-books.md))
- [x] 34C: Statements and reminders ([ADR-0095](../adr/0095-client-statements.md))
- [ ] Accountant checks the ageing and a VAT201 on real figures (Sprint 39 sign-off)

**Done when:** Ageing reports and the VAT report agree with the accountant's check.

### Sprint 35: Financial statements and consolidation

- **Weeks:** 69–70
- **Goal:** See the numbers for each company and the group.
- **Team focus:** Backend, Web
- **Depends on:** Sprint 34

**Deliverables**

- [x] Profit and loss, balance sheet, cash flow
- [x] Budgets against actuals
- [x] Group consolidation with transactions between companies removed

**Sub-sprints** (each with a leader review and a rating; see the definition of done)

- [x] 35A: Profit and loss, balance sheet and cash flow from the books ([ADR-0096](../adr/0096-financial-statements.md))
- [x] 35B: Budgets against actuals ([ADR-0097](../adr/0097-budgets.md))
- [x] 35C: Group consolidation with transactions between companies removed ([ADR-0098](../adr/0098-group-consolidation.md))

**Done when:** Muzi sees consolidated statements for the group and each company.

### Sprint 36: Accounting sync

- **Weeks:** 71–72
- **Goal:** Keep your accounting tool if you prefer.
- **Team focus:** Backend, AI
- **Depends on:** Sprint 35

**Deliverables**

- [x] Two-way sync with Sage, Xero and QuickBooks
- [x] Import tools for moving over
- [x] Side-by-side mode during migration

**Sub-sprints** (each with a leader review and a rating; see the definition of done)

- [x] 36A: Two-way sync with Xero: invoices, credit notes and payments, no double capturing ([ADR-0099](../adr/0099-accounting-sync.md))
- [x] 36B: Sage Business Cloud (South Africa) and QuickBooks on the same engine ([ADR-0100](../adr/0100-sage-quickbooks-sync.md))
- [x] 36C: Import tools for moving over, and side-by-side mode during migration ([ADR-0101](../adr/0101-moving-over-side-by-side.md))

**Done when:** A company on Xero syncs invoices and payments both ways without double capturing.

### Sprint 37: Payroll foundations

- **Weeks:** 73–74
- **Goal:** Pay people correctly.
- **Team focus:** Backend, Web, Mobile
- **Depends on:** Sprint 36

**Deliverables**

- [x] Employees, pay structures, deductions and overtime
- [x] PAYE, UIF and SDL with current tax tables
- [x] Payslips on web and phone
- [ ] Checked by a payroll specialist

**Sub-sprints** (each with a leader review and a rating; see the definition of done)

- [x] 37A: Employees, pay structures, earnings and deductions ([ADR-0102](../adr/0102-payroll-foundations.md))
- [x] 37B: PAYE, UIF and SDL with the 2026/27 SARS tables, and overtime ([ADR-0103](../adr/0103-paye-uif-sdl.md))
- [x] 37C: Pay runs, and payslips on web and phone ([ADR-0104](../adr/0104-pay-runs-and-payslips.md))

**Done when:** A test payroll matches the payroll specialist's calculations.

### Sprint 38: Payroll submissions and links

- **Weeks:** 75–76
- **Goal:** Payroll connected to the rest of the business.
- **Team focus:** Backend, Web
- **Depends on:** Sprint 37

**Deliverables**

- [x] Monthly and annual SARS submission files
- [x] Leave and timesheets feed payroll
- [x] Payroll approvals
- [x] Sync with Sage Payroll and SimplePay (SimplePay by API; Sage Payroll, PaySpace and VIP by journal file)

**Sub-sprints** (each with a leader review and a rating; see the definition of done)

- [x] 38A: EMP201 each month and bank payment files ([ADR-0105](../adr/0105-emp201-and-bank-payments.md))
- [x] 38B: EMP501 reconciliation and IRP5 tax certificates ([ADR-0106](../adr/0106-emp501-and-tax-certificates.md))
- [x] 38C: Timesheets and leave feed pay runs; payroll approvals ([ADR-0107](../adr/0107-time-leave-and-approval-in-pay-runs.md))
- [x] 38D: Sync with Sage Payroll and SimplePay ([ADR-0108](../adr/0108-payroll-from-elsewhere.md))

**Done when:** A month's payroll runs from timesheets and leave, approved, with submission files ready.

### Sprint 39: Finance hardening

- **Weeks:** 77–78
- **Goal:** Ready for real money.
- **Team focus:** All
- **Depends on:** Sprint 38

**Deliverables**

- [ ] Accountant and payroll specialist sign-off
- [x] Finance audit trail review
- [x] Finance dashboards
- [x] Performance testing

**Sub-sprints** (each with a leader review and a rating; see the definition of done)

- [x] 39A: Finance dashboard ([ADR-0109](../adr/0109-finance-dashboard.md))
- [x] 39B: Finance audit trail review ([ADR-0110](../adr/0110-finance-audit-trail.md))
- [x] 39C: Performance testing, and the specialist sign-off pack ([ADR-0111](../adr/0111-finance-performance-and-sign-off.md)); sign-off itself is open, see the [pack](finance-sign-off-pack.md)

**Done when:** Finance suite signed off by specialists and released. Milestone M6.

## Phase 8: Grow (sprints 40–47)

Complete v1.0: wave 2 modules, 10 starter templates, more integrations, partners, rewards and scale tooling.

### Sprint 40: Stock and inventory

- **Weeks:** 79–80
- **Goal:** Know what you have and where.
- **Team focus:** Backend, Web, Mobile
- **Depends on:** Sprint 39

**Deliverables**

- [x] Items, locations and stock movements
- [x] Reorder alerts
- [x] Linked to purchasing and jobs

**Sub-sprints** (each with a leader review and a rating; see the definition of done)

- [x] 40A: Items, places and stock movements ([ADR-0112](../adr/0112-stock-items-places-movements.md))
- [x] 40B: Reorder alerts and purchasing ([ADR-0113](../adr/0113-reorders-and-purchasing.md))
- [x] 40C: Parts on jobs, from the phone ([ADR-0114](../adr/0114-parts-on-jobs.md))

**Done when:** Using parts on a job reduces stock and triggers a reorder at the right level.

### Sprint 41: Assets, maintenance and fleet

- **Weeks:** 81–82
- **Goal:** Look after equipment and vehicles.
- **Team focus:** Backend, Web, Mobile
- **Depends on:** Sprint 40

**Deliverables**

- [x] Equipment register and planned maintenance
- [x] Vehicles, licence and service reminders, trips

**Sub-sprints** (each with a leader review and a rating; see the definition of done)

- [x] 41A: Equipment register and planned maintenance ([ADR-0115](../adr/0115-assets-and-planned-maintenance.md))
- [x] 41B: Vehicles, reminders and the trip logbook ([ADR-0116](../adr/0116-vehicles-papers-and-trip-logbook.md))
- [x] 41C: Assets on the phone, labels and the SARS logbook ([ADR-0117](../adr/0117-assets-on-the-phone-labels-and-sars-logbook.md))

**Done when:** A vehicle's service is due and the job is created automatically.

### Sprint 42: Field service and scheduling

- **Weeks:** 83–84
- **Goal:** Run teams in the field.
- **Team focus:** Mobile, Backend, Web
- **Depends on:** Sprint 41

**Deliverables**

- [x] Dispatch board and routes
- [x] Mobile forms, photos and signatures
- [x] Full offline working with sync

**Sub-sprints** (each with a leader review and a rating; see the definition of done)

- [x] 42A: Field visits and the dispatch board ([ADR-0118](../adr/0118-field-visits-and-dispatch-board.md))
- [x] 42B: My visits on the phone, job cards, photos and signatures ([ADR-0119](../adr/0119-job-cards-photos-signatures.md))
- [x] 42C: Finishing a job with no signal, and sync ([ADR-0120](../adr/0120-field-offline-and-sync.md))

**Done when:** A technician completes a job with no signal; it syncs when back online.

### Sprint 43: Bookings, contracts and expenses

- **Weeks:** 85–86
- **Goal:** Three everyday modules.
- **Team focus:** Backend, Web, Mobile
- **Depends on:** Sprint 42

**Deliverables**

- [x] Online bookings with reminders
- [x] Contracts and renewal alerts
- [x] Expense claims with receipts and approvals

**Sub-sprints** (each with a leader review and a rating; see the definition of done)

- [x] 43A: Online bookings with reminders ([ADR-0121](../adr/0121-online-bookings.md))
- [x] 43B: Contracts and renewal alerts ([ADR-0122](../adr/0122-contracts-and-renewal-alerts.md))
- [x] 43C: Expense claims with receipts and approvals ([ADR-0123](../adr/0123-expense-claims.md))

**Done when:** A client books online; a contract renewal alert fires; an expense is claimed and approved.

### Sprint 44: Compliance module; starter templates batch 1

- **Weeks:** 87–88
- **Goal:** Compliance plus five industries.
- **Team focus:** Product, Backend, Web
- **Depends on:** Sprint 43

**Deliverables**

- [x] Checklists, inspections, POPIA records
- [x] Starter templates: retail, hospitality, healthcare practices, education, manufacturing

**Sub-sprints** (each with a leader review and a rating; see the definition of done)

- [x] 44A: Compliance checks, inspections and certificates ([ADR-0124](../adr/0124-compliance-checks-and-certificates.md))
- [x] 44B: POPIA records ([ADR-0125](../adr/0125-popia-records.md))
- [x] 44C: Starter templates batch 1 ([ADR-0126](../adr/0126-starter-templates-batch-1.md))

**Done when:** Five new industries can set up from a starter template.

### Sprint 45: Starter templates batch 2; more integrations

- **Weeks:** 89–90
- **Goal:** Five more industries and open connections.
- **Team focus:** Product, Backend, AI
- **Depends on:** Sprint 44

**Deliverables**

- [x] Starter templates: wholesale, security, facilities, agriculture, solar
- [x] OneDrive and Google Drive; single sign-on
- [x] Public API and webhooks with documentation (builds on the Sprint 24 vendor API)
- [x] SARS e-invoicing (Peppol) add-on through an accredited provider, once SARS rules are final (readiness built; SARS rules not final as of 25 Dec 2026)

**Sub-sprints** (each with a leader review and a rating; see the definition of done)

- [x] 45A: Starter templates batch 2 ([ADR-0127](../adr/0127-starter-templates-batch-2.md))
- [x] 45B: Public API and webhooks ([ADR-0128](../adr/0128-public-api-and-webhooks.md))
- [x] 45C: OneDrive, Google Drive and single sign-on ([ADR-0129](../adr/0129-drives-and-single-sign-on.md))
- [x] 45D: SARS e-invoicing (Peppol) add-on: readiness; sending waits for SARS final rules ([ADR-0130](../adr/0130-sars-e-invoicing-readiness.md))

**Done when:** All 15 industries available; a partner connects through the public API.

### Sprint 46: Partner programme and rewards v2

- **Weeks:** 91–92
- **Goal:** Grow through partners and the community.
- **Team focus:** Backend, Web
- **Depends on:** Sprint 45

**Deliverables**

- [x] Partner portal for IT resellers, starting with Ekasi
- [x] Referral tracking
- [x] Rewards v2: badges and credit by name in the changelog
- [x] Security bug bounty

**Sub-sprints** (each with a leader review and a rating; see the definition of done)

- [x] 46A: Partner portal and referral tracking ([ADR-0131](../adr/0131-partner-programme.md))
- [x] 46B: Rewards v2 (badges, credit by name in the changelog) and the security bug bounty ([ADR-0132](../adr/0132-rewards-v2-and-bug-bounty.md))

**Done when:** A partner onboards a customer and is credited; contributors see their rewards.

### Sprint 47: v1.0 hardening and scale

- **Weeks:** 93–94
- **Goal:** Ready for 100,000 groups.
- **Team focus:** DevOps, Backend, QA
- **Depends on:** Sprint 46

**Deliverables**

- [x] Enterprise cell set-up in one step
- [x] Move a group between cells
- [x] Multi-cell scale test against the 100,000-group design
- [x] ISO 27001 readiness review

**Sub-sprints** (each with a leader review and a rating; see the definition of done)

- [x] 47A-1: Enterprise cell in one step ([ADR-0133](../adr/0133-cells-on-demand.md))
- [x] 47A-2: Move a group between cells ([ADR-0134](../adr/0134-moving-a-workspace-between-cells.md))
- [x] 47A-3: Multi-cell scale test and ISO 27001 readiness review ([ADR-0135](../adr/0135-capacity-and-scale-test.md))

**Done when:** Scale test passed; enterprise cell created on demand; v1.0 complete. Milestone M7.

### Sprint 47B: My Buddy (bots across the hub)

- **Goal:** One friendly assistant that can answer anything and do any task a person is allowed to do, in the app, on the phone and on WhatsApp.
- **Team focus:** AI, Backend, Web, Mobile
- **Depends on:** Sprint 47 (every module publishes its actions)

**Deliverables**

- [x] My Buddy for staff: "what's on my plate", add, change and finish tasks and jobs, ask for leave, by text or voice
- [x] Company bot: answers anything in that company and does any task there; hands over to another company in the group when the work belongs there
- [x] Group bot: answers across the group and its companies, for people allowed to see them
- [x] Each group and company names its bot and picks its picture, tone and language; each person can give it their own nickname. It always says it's an AI.
- [x] HQ bot for our own team: customers, health, packages and support, read-mostly
- [x] Every module publishes its actions in one standard form (from Sprint 21 on), so Buddy can use them with the person's own permissions
- [x] Buddy shows what it will do and the person confirms before anything changes (ADR-0011); everything is audited
- [x] POPIA: only what the person may see; nothing sent to AI providers for training

**Sub-sprints** (each with a leader review and a rating; see the definition of done)

- [x] 47B-1: My Buddy for staff, the action catalogue, confirm and audit ([ADR-0136](../adr/0136-my-buddy.md))
- [x] 47B-2: Company and group bots, hand-over between companies, HQ bot ([ADR-0137](../adr/0137-company-group-and-hq-assistants.md))
- [x] 47B-3: Buddy on the phone and WhatsApp; the fifteen-task acceptance run ([ADR-0138](../adr/0138-buddy-on-the-phone-and-whatsapp.md))

**Done when:** On staging, a staff member, a company admin and a group owner each complete five everyday tasks by talking to Buddy, with every change confirmed and audited.

## Phase 9: Pilot (sprints 48–50)

Go live with Gatsheni Holdings, Ekasi iT Solutions and Julocode on the finished product, learn fast and prove the value. Real personal information goes in for the first time, so the POPIA hosting safeguards ([ADR-0010](../adr/0010-cloud-provider.md)) must be in place first.

### Sprint 48: Pilot preparation

- **Weeks:** 95–96
- **Goal:** Muzi's companies ready to go live.
- **Team focus:** Product, Backend, Web, QA

**Deliverables**

- [ ] POPIA hosting safeguards in place for real personal information (48A built the checklist in HQ and the stage gate, [ADR-0139](../adr/0139-hosting-safeguards-and-copying-a-setup.md); still to do: sign the agreements and confirm each item with evidence)
- [ ] Production set-up for all three companies from their staging set-up (48A built Settings → Copy set-up; still to do: run it once production is up)
- [ ] Real data imported; staff invited (48B built Settings → Bring your data in for staff, clients and open jobs, [ADR-0140](../adr/0140-import-centre-and-pilot-baseline.md); still to do: run the imports with your files once the safeguards are confirmed)
- [ ] Baseline recorded (48B built Settings → Starting point; still to do: each owner enters their answers and measures on go-live day)

**Done when:** All three companies set up in production, data imported, staff invited, baseline recorded.

### Sprint 49: Pilot go-live

- **Weeks:** 97–98
- **Goal:** Live with real work.
- **Team focus:** All

**Deliverables**

- [ ] Go live with Gatsheni Holdings, Ekasi iT Solutions and Julocode (49A built Settings → Go live, [ADR-0141](../adr/0141-go-live.md); still to do: press it in production)
- [x] Daily support channel on WhatsApp (the help button on every page and on Go live; the number and hours are set in HQ → Platform keys, [ADR-0142](../adr/0142-pilot-board-check-ins-and-fast-fixes.md))
- [x] Fast fixes from pilot feedback (HQ → Pilot puts feedback waiting over a day first, ADR-0142)
- [x] Weekly check-ins with each company (HQ → Pilot and the customer page: health, notes and actions, ADR-0142)

**Done when:** Real enquiries handled end to end in all three companies.

### Sprint 50: Pilot learnings

- **Weeks:** 99–100
- **Goal:** Improve from real use and measure results.
- **Team focus:** All

**Deliverables**

- [ ] Fix and polish from pilot feedback (ongoing during the pilot through HQ → Pilot, ADR-0142)
- [x] Results against the baseline (Settings → Pilot results with a PDF report, [ADR-0143](../adr/0143-pilot-results-and-launch-scope.md); the numbers come once the pilot runs)
- [x] Confirm launch scope (HQ → Launch scope, ADR-0143; Muzi confirms it there)

**Done when:** Pilot results report shared with Muzi; launch scope confirmed. Milestone M8.

## Phase 10: Public launch (sprints 51–52)

Open to South African businesses.

### Sprint 51: Launch readiness

- **Weeks:** 101–102
- **Goal:** Safe, fast and ready for the public.
- **Team focus:** All

**Deliverables**

- [x] Internal penetration test and fixes ([report](../security/pen-test-2026-12.md), [ADR-0082](../adr/0082-security-guards-in-ci.md))
- [ ] Independent penetration test by an outside firm, before launch (brief: the internal report)
- [x] Disaster-recovery drill, single-group restore and public status page ([runbook](../operations/disaster-recovery.md), [ADR-0083](../adr/0083-recovery-drill-group-restore-and-status-page.md))
- [ ] Load test to launch targets on staging (script fixed and smoke-tested in Sprint 31B; the 200-person run needs staging)
- [x] POPIA review; help centre; support processes ([self-review](../security/popia-launch-review.md), `/help-centre`, [support](../operations/support.md); the lawyer’s review is a launch check)
- [ ] Founding businesses confirm each of the 15 industries fits (recorded in HQ → Launch scope → Industries; still to do: each founding business confirms)

**Done when:** All launch checks passed.

### Sprint 52: Public launch

- **Weeks:** 103–104
- **Goal:** Open the doors.
- **Team focus:** All

**Deliverables**

- [x] Self sign-up, trials and billing switched on (HQ → Launch → Open the doors, [ADR-0145](../adr/0145-public-launch.md); Muzi presses it on launch day)
- [x] Website and WhatsApp sales channel public (from Sprint 30; the sales number is a pre-flight check, ADR-0145)
- [x] Launch support rota and close monitoring (HQ → Launch, ADR-0145)

**Done when:** Public launch in South Africa. Milestone M9.

## Sprint 53: Role-by-role polish

- **Goal:** Every main page shows the numbers that matter for the person looking, with charts, for HQ, each industry and each staff role.
- **Team focus:** All

**Deliverables**

- [x] 53A: the numbers framework, and numbers on jobs, inbox, approvals, clients, service desk, timesheet and HQ's customers, ideas, packages and partners ([ADR-0146](../adr/0146-numbers-on-every-page.md))
- [x] 53B: quotes, invoices, purchases, expenses, payroll, stock and contracts (accounting already had its finance overview charts; ADR-0146)
- [x] 53C: property, delivery, field visits, bookings, assets, compliance, leave, staff and key dates on their pages; client devices and documents on Home; Home shows the numbers for the business's industry (ADR-0146)

- [x] 53D: sales, projects, my work, workflows, fleet and help articles; HQ cells, status page, quarantines, security compromises, security reports and sign-ups (ADR-0146)
- [x] 53E: summary strips on detail pages: job, client, quote, invoice, unit, staff record, supplier, asset and contract (ADR-0146)
- [x] 53F: phone app: numbers on 14 screens, summaries on job and equipment, Home with greeting and the trade's numbers, friendly empty screens, inbox rows with faces and times (ADR-0146)
- [x] 53H: the right visual for each number (meters, segmented bars, funnels, money lines, heatmaps, timelines, dumbbells, ranked lists), colour by meaning, web and phone ([ADR-0147](../adr/0147-the-right-visual-for-each-number.md))
- [x] 53G: role-by-role walkthrough with a report and fixes ([report](sprint-53g.md), [ADR-0148](../adr/0148-pages-follow-the-companies-a-person-works-in.md))

**Done when:** every main page opens with its numbers and a chart, and each person sees only what they're allowed to.

## Sprint 54: Security before deployment

From the [security review](../security/security-review-2026-12.md), 26 December 2026.

- [x] 54A: front door: the visitor's real address signed by the edge and the cells closed to anything else; one account capped whatever the address; Cloudflare's human check after a few misses; two-step required for owners, admins, finance and HR; browser protections on every page ([ADR-0150](../adr/0150-the-front-door.md))
- [x] 54A-2: passkeys and a 30-minute idle sign-out for HQ staff; "confirm it's you" with a password, code or passkey before risky changes to money, access and data ([ADR-0151](../adr/0151-hq-passkeys-idle-and-confirm-it-is-you.md))
- [x] 54B: phishing and abuse: names imitating banks, government and brands refused; no throwaway emails; the human check on every public form; a daily email cap for new workspaces; "Report it" on our emails, landing with HQ; a daily AI cap; phishing warnings and Report phishing in the inbox; SPF/DKIM/DMARC runbook ([ADR-0152](../adr/0152-phishing-and-abuse.md))
- [x] 54C: files, payroll and keys: ClamAV on every upload and incoming file; payroll bank changes need a second person and the employee is told; each workspace's secrets encrypted with its own key; a locked backup copy with a second provider (AWS Cape Town, Object Lock) ([ADR-0153](../adr/0153-files-payroll-keys-backups.md))
- [x] 54D: actions pinned to commits, Dependabot, SBOM, vulnerability gate and signed release images; security alerts to HQ (email for high and critical, HQ page); outgoing calls pinned to the checked address; disclosure policy and an updated penetration-test brief ([ADR-0154](../adr/0154-supply-chain-alerts-and-outgoing-calls.md)). Next: the outside penetration test

**Done when:** every finding in the review is fixed or has a named owner and date, and the outside test has nothing high or critical.

## Sprint 55: Website, brand and being found

Goal: a website South African owners connect with and act on, and steady visibility in search and AI answers within one or two quarters.

- [x] 55A: landing page: hero carousel with four hooks and product visuals, "See my hub" in the hero, the frustration picker, the day before and after, the cost of chasing, the zero-risk trial (30 days free, money back on the first paid month; free move-in dropped on 29 December 2026), FAQ structured data ([report](sprint-55a.md))
- [x] 55B: sign-in, sign-up, forgot password, invitations and HQ sign-in redesigned: form beside a panel for each step; company addresses in the company's colours ([report](sprint-55b.md))
- [x] 55C: website builder in HQ: pages and blog posts from blocks with colours, a live preview that is exactly what visitors get, plain search and AI-answer checks, publish; server-rendered pages with titles, descriptions, share image, JSON-LD, sitemap, robots and llms.txt; workspaces kept out of search ([ADR-0155](../adr/0155-website-builder-and-server-rendered-pages.md), [report](sprint-55c.md))
- [x] 55D: AI content engine: two pages and two blogs drafted every day for South African searches, each with visuals and a call to action, approved in HQ before publishing
- [x] 55E: brand identity (logo, colours, type, tagline) and a page for each industry

**Done when:** the site is live, every page is crawlable with structured data, and the content queue publishes approved pages every day.

## Sprint 56: Set-up made simple, every payment provider, proof end to end

Goal: an owner can connect every outside service from HQ by following steps, take payments through any major provider, and see the whole group journey proven step by step.

- [x] 56A: HQ menu in plain groups (Customers, Sales and growth, Launch, Product, Platform, Security, Me); one Integrations page with sections, status (connected, needs attention, not set up), steps to get the keys, Test on every card; email sending set in HQ instead of server files ([ADR-0158](../adr/0158-email-sending-set-in-hq.md), [report](sprint-56a.md))
- [x] 56B: payment links on invoices and quotes through Paystack, PayFast, Yoco, Ozow, Peach Payments, iKhokha, Netcash, PayPal and Stripe, each with set-up steps, a test and signed confirmations
- [x] 56C: end-to-end journey of Gatsheni Holdings, Ekasi iT Solutions and Julocode across every module, run on a local copy with positive and negative tests, fixed until all pass, then a PDF for the tester

**Done when:** every integration card has steps and a test, a company can choose any of the nine providers, and the journey PDF shows every step passing.

## Phase 11: Africa (about 4 sprints per country)

1. **Country set-up:** currency, tax rules, holidays, formats, in-country cell.
2. **Payments and messaging:** local payment providers, WhatsApp/SMS, local pricing.
3. **Finance and payroll rules:** local reports and payroll, or sync with a trusted local tool.
4. **Language, templates and launch:** translations, template tweaks, partner onboarding, launch.

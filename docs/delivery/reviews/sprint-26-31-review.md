# Sprints 26–31 review: leaders, gaps, our recommendation and the 10/10 bar

- **Date:** 2026-12-23
- **Status:** For Muzi's approval before Sprint 26 starts
- **Target:** 10/10 on both ratings for every sub-sprint: **ease of use** and **against the leaders**.

## What "10/10" means from here on

A sub-sprint is only rated 10 when all of these are true. If any is missing, the rating says which and stays below 10.

1. **Against the leaders:** every leader feature that matters to a South African small or mid-size business is matched, and at least one gap the leaders leave is closed. Nothing the customer needs is a paid add-on.
2. **First use without help:** a first-time user finishes the main task unaided, on a phone and on the web, in the time set for that sub-sprint (tested with a script and, from Sprint 27, with founding businesses).
3. **Phone parity:** the main task works on a phone (approve, capture, reply), with WhatsApp where the person lives.
4. **Plain words:** no jargon ("time target", never "SLA"); every empty state says what goes here and offers the first step; every error says how to fix it.
5. **No dead ends:** every status has a next action; nothing waits silently (reminders, escalation).
6. **Accessible and fast:** WCAG 2.2 AA (labels, focus, contrast, 44 px targets); API p95 under 300 ms; pages usable in under 2 s on a mid-range phone.
7. **Safe:** cross-tenant tests, audit, POPIA minimum data, AI drafts / humans approve.
8. **No known gap left open:** gaps found in review are fixed in the sub-sprint, not listed as "later".

Point 8 is the change from the 9/10 rule: "not 10 because…" items are now work, not footnotes. Scope per sub-sprint grows; where it grows too much the sub-sprint is split (shown below).

---

## Sprint 26: HR and leave; module framework

### 26-0 (new): close the Sprint 25 gaps

| Gap left at 9/10                                                       | Fix                                                                                                                                             |
| ---------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------- |
| Later client WhatsApp/email messages show in the Inbox, not the ticket | Messages on a conversation linked to a ticket appear in the ticket thread and reopen or restart its clock; the Inbox shows them as "on EKA-71". |
| No photos on the help page                                             | Clients attach up to 5 photos (signed URLs, size and type checks, virus scan hook).                                                             |
| Help articles drafted one ticket at a time                             | "Questions that keep coming back": groups fixed tickets by similar title, suggests an article for each group.                                   |
| Checklist tasks all go to the manager                                  | Each checklist task gets a "who": manager, the new starter, a role (IT, HR), or a named person.                                                 |

**10/10 test:** each item demonstrable in previews and covered by tests; 25B, 25C, 25D re-rated.

### 26A Leave types and balances (South Africa built in)

- **Leaders:** Sage HR ships BCEA leave policies (annual, sick with first-six-months rule, monthly accrual); BambooHR has a clean time-off and "who's out" calendar; Timetastic is the simplest and most visual.
- **Gaps:** Sage HR and BambooHR are separate HR tools from the work; Timetastic and BambooHR don't know South African rules; balances confuse staff (accrual, cycles, carry-over).
- **Recommendation:**
  - BCEA presets switched on for every SA company: annual (21 consecutive days / 15 working days per 12-month cycle, accrual, carry-over as agreed), sick (36-month cycle, 1 day per 26 worked in the first 6 months), family responsibility (3 days a cycle, after 4 months, 4+ days a week), maternity (4 months), parental and adoption leave; custom types for anything else.
  - South African public holidays excluded automatically (including Sunday → Monday rule); half days.
  - Balance in plain words: "You have 11 days. After this you'll have 7."
  - Sick leave over 2 days asks for a note (photo upload), as the BCEA allows.
- **10/10 test:** staff member sees their balance and books leave in under 30 seconds on a phone; owner sets up leave in under 2 minutes (presets on by default); balances match a hand-worked BCEA example for 5 test cases.

### 26B Request, approve and see who's away

- **Leaders:** BambooHR web and mobile requests; most tools offer manager approval and a shared calendar; multi-level approvals in larger tools.
- **Gaps:** approval needs the app open; clashes are found after approving; cover isn't planned; leave doesn't show where the work is planned.
- **Recommendation:**
  - Request on phone, web or WhatsApp ("I need leave 2–4 Jan").
  - Approve with one tap from WhatsApp buttons, push or email (existing approvals engine, time targets and escalation).
  - Clash warning before approving: "2 of 5 in Support are already away that week."
  - Choose who covers; their open jobs and tickets can be handed over in one step.
  - Leave shows on the team calendar, job board availability and the assign list ("Away until Mon").
  - Calendar sync to Outlook and Google through Integrations.
- **10/10 test:** "Done when" — leave approved on a phone and shown in calendars; a manager approves from a WhatsApp message without opening the app; the assign list never offers someone who is away without saying so.

### 26C Module framework finalised

- **Leaders:** Shopify extends through declared extension points and sandboxed functions; WordPress hooks are flexible but hard to sandbox, and plugin faults are hard to trace to plugin or core.
- **Gaps:** open plugin models trade safety for flexibility; customers can't see what a plugin can touch.
- **Recommendation:**
  - Freeze `module.json` v1 (validated schema): permissions, events published and consumed, settings schema, actions for bots, deployment roles, data it stores.
  - Settings forms generated from the settings schema; no hand-built screen per module.
  - Settings → Modules: what each module does, what it can see, switch on or off per company without losing data.
  - First-party modules only for v1; third-party later through the public API and webhooks (Sprint 45).
  - Arch tests stay the enforcement; a new module installs with no change to others.
- **10/10 test:** "Done when" — a sample module installs, appears in Settings → Modules with its permissions, and switches off cleanly; an owner understands what switching it on means in one read.

### 26D Regression and speed across modules

- **Recommendation:** end-to-end journeys for every module (sign-in → work → invoice → pay); performance budgets in CI (p95, N+1 detection, bundle size); load test on staging; fix every regression found.
- **10/10 test:** every journey green on web and phone; budgets met; no page over 2 s on a mid-range phone.

---

## Sprint 27: Industry packs: professional services and construction

### 27A Professional services pack (accountants, attorneys, consultants)

- **Leaders:** Clio centralises matters, client communication, deadlines, documents, time, billing and payments; its AI turns court documents into calendar events and time into draft invoices.
- **Gaps:** priced per user in US dollars; reviewers say its accounting is thin (trust management, integrations, reporting); not South African (FICA, SARS dates, rand).
- **Recommendation:**
  - Client onboarding with a FICA checklist (ID, proof of address) collected through the client portal, with documents expiring and re-requested.
  - Matters as a job type with key dates (SARS deadlines, prescription dates, court dates) and reminders days ahead; one deadline calendar.
  - Time to invoice in one step ("Bill this matter"), using 24B/24C time, rates and budgets; fixed-fee and retainer billing.
  - Clients see their matter status and send documents in the portal.
  - Trust accounting is out of scope for v1 (stated in the pack, so nobody expects it).
- **10/10 test:** a founding firm opens a matter, logs time and sends an invoice in under 5 minutes; no missed date in a 2-week trial.

### 27B Construction pack (small contractors and builders)

- **Leaders:** Procore covers drawings, RFIs, daily logs, punch lists and change orders, starting around $10K a year; Fieldwire is mobile-first but change orders need its $89 per user plan; Raken specialises in daily logs.
- **Gaps:** price; office-heavy tools crews avoid; change orders not tied to billing for small firms.
- **Recommendation:**
  - Variations: price, photos and a WhatsApp link the client approves with one tap; approved variations update the job budget and go on the next invoice.
  - Daily site log on a phone: weather filled in, crew from timesheets, deliveries, photos; works offline.
  - Snags with a photo and location, assigned and closed with an "after" photo; the client signs off the list.
  - Safety inspections from OHS checklists, with failed items becoming jobs.
- **10/10 test:** a foreman fills a daily log in under 2 minutes on site with no signal; a client approves a variation from WhatsApp; every approved variation reaches an invoice.

### 27C Founding businesses (both industries)

- Set up from the pack in under 15 minutes, a 2-week real trial, scripted usability sessions, and every finding fixed before 28.

---

## Sprint 28: Industry packs: property and logistics

### 28A Property pack (agents and managers)

- **Leaders:** WeConnectU built ticketing because managers were juggling tenant WhatsApp messages, email and calls, and turns tenant requests and inspection findings into work orders; PayProp includes maintenance at no extra cost.
- **Gaps:** WhatsApp still sits beside the system; contractor and owner steps happen by phone.
- **Recommendation:**
  - Tenant reports a repair by WhatsApp with a photo; AI drafts the ticket, a person confirms.
  - Contractor quotes through the supplier portal (24D); owner approves over a limit with one tap.
  - Tenant gets updates and rates the fix (25B).
  - Leases with renewal and escalation reminders.
  - Ingoing and outgoing joint inspections on a phone with photos, compared side by side; the report is signed by both.
- **10/10 test:** a repair goes tenant → contractor → fixed → rated with no phone call; an inspection report is done on a phone in one visit.

### 28B Transport and logistics pack

- **Leaders:** Onfleet leads on dispatch, live tracking, proof of delivery (photo, signature, barcode) and customer notifications, up to $2,999 a month for enterprise; Tookan charges per task, with route optimisation a paid add-on and proof only at the end delivery.
- **Gaps:** price; reviewers note Android issues and weaker offline working; tracking messages by SMS rather than WhatsApp.
- **Recommendation:**
  - Dispatch board (drag stops to drivers), simple route order.
  - Driver app offline-first: stops, navigation hand-off, proof at pick-up and delivery (photo, signature, one-time code).
  - Customer tracking link and ETA by WhatsApp.
  - Fleet reminders: licence disc, service, roadworthy, driver PrDP.
- **Split:** 28B-1 dispatch and proof of delivery; 28B-2 tracking and fleet reminders (offline driver app makes this too big for one).
- **10/10 test:** a driver completes 10 stops with no signal and everything syncs; a customer follows their delivery on WhatsApp.

### 28C IT services pack v2

- From the acceptance lessons and 25A–25D: client devices register, recurring maintenance, contracts with time targets, help articles per client.
- **10/10 test:** Ekasi runs a full week of IT support on it with no workarounds.

---

## Sprint 29: Packages, billing and WhatsApp credits

### 29A Packages and entitlements (HQ)

- **Recommendation:** packages with modules and limits edited in HQ; one entitlement check; upgrade prompts at the point of need ("Construction pack is in Growth: try it free for 14 days"); downgrades never delete data.
- **10/10 test:** an HQ change applies without a deploy; no screen errors when a module is off.

### 29B Self sign-up and free trial (behind a flag)

- **Leaders and practice:** 14 days is the most common trial; most trial users never return after the first session, so the first 48 hours decide; best products get to the first useful result in under 15 minutes.
- **Recommendation:** sign up with Google, Microsoft, email or cell; no card for the trial; "describe your business" builds the hub at sign-up (Sprint 17); a short getting-started checklist; WhatsApp and email nudges tied to what they haven't done yet.
- **10/10 test:** "Done when" — a new group signs up, sets up and does real work in under 15 minutes without help.

### 29C Subscriptions in rand

- **Leaders and gaps:** Stripe-based billing tools don't work in South Africa; local gateways (Paystack, Peach, Payfast) store cards for recurring charges; Stitch and Netcash collect DebiCheck and debit orders; Capitec Pay VRP is new.
- **Recommendation:** card or debit order (DebiCheck) chosen at checkout, all under Settings → Integrations / HQ with no manual commands; VAT invoices; prorated plan changes; failed card → retries, then offer debit order; billing page shows next charge and history in plain words.
- **10/10 test:** subscribe in under 2 minutes; a failed payment recovers without a support call.

### 29D WhatsApp credit wallet

- **Leaders and facts:** Meta charges per delivered message, by category and country; since 1 October 2026 service replies are charged after 1,000 free a month and in-window utility replies are charged.
- **Recommendation:** wallet in rand, split between companies; cost shown before sending ("This broadcast to 240 clients costs about R190"); low-balance alerts and auto top-up; free-window replies counted; monthly statement.
- **10/10 test:** an owner always knows what WhatsApp costs before sending; no surprise bill.

---

## Sprint 30: Website, onboarding and feedback portal

### 30A Website with the "build my hub" demo

- **Practice:** interactive demos and a guided path from the website lift trial activation.
- **Recommendation:** describe your business → a working demo hub in about a minute, no sign-up until they want to keep it; rand prices visible; South African examples; fast and accessible.
- **10/10 test:** "Done when" — a visitor describes their business and lands in a working hub.

### 30B WhatsApp sales and support (ours)

- We run our own sales and support on our Inbox and service desk; every rough edge we feel gets fixed.

### 30C Idea board, voting and changelog

- **Leaders:** Canny puts the board, roadmap and changelog in one place; the common failures are messy duplicate requests and never closing the loop.
- **Recommendation:** extend the 20E ideas board to customers: similar ideas shown as you type (merge instead of duplicate), status (Thinking, Planned, Building, Live), voters told when it ships, changelog in the app.
- **10/10 test:** no duplicate idea gets through; every voter hears the outcome.

### 30D Rewards v1

- Credits for accepted ideas and confirmed bugs, shown in a ledger and applied to the next invoice automatically.

### 30E Website bot

- Answers from our own pages and help articles (25C), books a demo, starts "build my hub", hands over to a person on WhatsApp; no customer data.
- **10/10 test:** right answer or a hand-over for 20 test questions; never invents a feature.

---

## Sprint 31: Security checkpoint

### 31A Independent penetration test

- **Practice:** SaaS tests centre on tenant isolation; broken access control is A01 in the OWASP Top 10:2025; ASVS 5.0 8.4.1 requires cross-tenant controls.
- **Scope:** cross-tenant reads and writes through every channel (API, files, exports, search, webhooks, portals, AI), roles, SSO, billing, admin (HQ), mobile; retest included.
- **10/10 test:** every high and medium finding fixed and retested.

### 31B Load test and disaster recovery drill

- Load to launch targets on staging; timed restore of a group from backup; recovery point and time targets met; a public status page.

### 31C Quarantine tool

- HQ can freeze a group (read-only, sending paused) with two-person approval, a plain message to the owner, evidence kept, fully reversible and audited.

### 31D POPIA review

- Information Officer and PAIA manual, record of processing, self-serve "download my data" and deletion requests, breach steps (notify the Regulator and people affected), retention settings checked.
- **10/10 test:** an external POPIA review with no open findings.

---

## Effect on the plan

- New: 26-0 (Sprint 25 gaps). Split: 28B into 28B-1 and 28B-2.
- Sprints 27 and 28 need founding businesses booked now (professional services, construction, property, logistics).
- 29C needs a gateway choice (Paystack or Peach for cards; Stitch or Netcash for debit orders) and merchant accounts in Gatsheni's name.

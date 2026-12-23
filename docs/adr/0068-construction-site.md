# ADR-0068: Construction site module: variations, site logs, snags, safety

- **Status:** Accepted
- **Date:** 2026-12-24
- **Sprint:** 27B

## Context

Small builders lose money on variations agreed by phone and never invoiced, write site diaries on paper, and chase snag lists at handover. Leaders: Procore covers drawings, RFIs, daily logs, punch lists and change orders, but it's quote-based and built for larger contractors; Fieldwire is mobile-first but RFIs, submittals and change orders need its Business Plus plan ($89–104 per user a month); Raken specialises in daily logs. Gaps: price, office-heavy tools crews avoid, and change orders not tied to billing for small firms.

## Decision

1. **A new optional module, Construction site** (`site`), starting switched off; the construction pack switches it on (packs can now list `modules`, and the manifest's optional `default_on` lets an industry module start off).
2. **Variations:** title, price, extra days and photos. Sending makes a private link and a ready WhatsApp message (a `wa.me` link, so no Meta template is needed) or the link to copy. The client approves with their name in one tap, or declines with a reason. Approval is audited (name, time, IP), noted on the job, grows the job's money budget (`VariationApproved`, handled by Time) and waits as "not invoiced yet" until **Put on an invoice** makes a draft with one line per variation.
3. **Daily site log** on web and phone: weather in one tap, work done, deliveries, problems, photos; the crew comes from that day's timesheets. On the phone a log made without signal is kept with its photos and sent when back online; the phone's own id makes a resend count once.
4. **Snags:** what, where, who and a photo; closed only with an "after" photo. When all are fixed the client gets a link to check before-and-after photos and sign off with their name (kept with a snapshot of the list).
5. **Safety inspections** from checklists based on the Construction Regulations, 2014 (a weekly site safety list and a daily toolbox talk to start; companies add their own). Each failed item needs a note and becomes a job linked to the inspection.
6. Permissions: `site.variation.manage` (owners, admins, supervisors, job leads, finance), `site.log.write` (everyone on site), `site.checklist.manage`. Photos are on the private disk and open through 30-minute signed links.

## Consequences

- Every approved variation is visible until invoiced; the budget moves with it.
- Drawings and RFIs aren't included (stated in the pack); drawings go in Documents on the job.
- Weather is chosen, not looked up, so it works without signal and without a weather service.

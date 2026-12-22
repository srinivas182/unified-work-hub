# ADR-0026: Approvals, time targets and escalation

- **Status:** Accepted
- **Accepted:** 2026-12-22 by product owner (standing approval for Sprints 11–20)
- **Date:** 2026-12-22
- **Deciders:** Product owner, CTO/architect

## Context

Sprint 11: decisions in minutes; nobody has to chase. Done when: a R185 000 quote reaches Muzi on WhatsApp and is approved, and a stalled job escalates on its own.

The competitor review ([sprint-11-approvals-time-targets](../delivery/competitor-reviews/sprint-11-approvals-time-targets.md)) found approvals tied to one app and one channel, WhatsApp approval only through paid connectors, and timers that ignore South African public holidays.

## Decision

### Approvals module

- **Rules are data** (ADR-0008): per company or group-wide, for a type (quote, purchase, expense, discount, leave, contract, other) from an amount, with ordered steps. Each step names approvers by role (group roles look group-wide) or by person, and needs "any one" or "all".
- **Which rule applies:** the highest "from" amount the request reaches, then a company's own rule before the group's, then the exact type before "any". Group limits therefore always win for big amounts. Without a rule, the company owner approves.
- **Nobody approves their own request**, unless they are the only person who can (then it is recorded).
- **Approve anywhere:**
  - in the app;
  - from email through a personal link (random 40 characters, stored as a SHA-256 hash, 7 days, single use, rate limited, POST only so link scanners can't approve);
  - on WhatsApp with Approve / Reject buttons from the company's (or group's) own number. Inside the 24-hour window an interactive message; outside it the approved template `uwh_approval_request` with quick replies. A press counts only when it comes from the approver's **verified** cell number.
- **Quick-approve limit:** a rule can require approval in the app (signed in) above an amount; then no email link or WhatsApp buttons are sent.
- **Chasing:** a reminder after a step's `remind_after_minutes` of working time (default 4 h), then the step's escalation people (default the group owner) are brought in with a summary after `escalate_after_minutes` (default 2 working days). They can decide the step.
- **Results** are written to the job's history and published as `ApprovalDecided` for the module that asked.

### Inbox: WhatsApp actions

A published contract `WhatsAppActions` (send buttons, reply) and event `WhatsAppActionPressed`. Button payloads start with `uwh:`; such presses never become inbox messages.

### Targets module

- **Working time** is a published contract (`WorkingTime`): the company's hours (or the group's, or Mon–Fri 08:00–17:00), South African public holidays (Public Holidays Act, Easter computed, Sunday → Monday, declared days from config) and the company's closed days.
- **Time target rules** per company or group, by job type and priority: "pick up within" and "finish within" in working minutes, statuses that pause the clock, reminder and warning percentages, and an escalation chain.
- **Clocks** start when a job is created (rule snapshot taken), pause in pause statuses, and stop when the job is done or cancelled (outcome met or missed). "Pick up" stops when the job first leaves its starting status.
- **Alerts:** reminder to the owner at 50 %, warning to owner and supervisors at 75 %, then each escalation step once the job is that many working minutes late. Every escalation carries an automatic summary built from facts (no AI): how late, priority, status, owner, how it came in, the last update and who was already told.
- **Scheduling:** `targets:check` (every minute) and `approvals:chase` (every 5 minutes) read small id-and-time tables without RLS (`target_checks`, `approval_checks`) to find workspaces with due work, then run inside each workspace's tenant context.

## Consequences

- Owners approve where they already are, safely: email links can't be replayed, WhatsApp presses are tied to verified numbers, and big amounts can be kept in the app.
- Each group creates the `uwh_approval_request` template in WhatsApp Manager once (two quick-reply buttons, Approve and Reject); until Meta approves it, approvals outside the 24-hour window go by email and push only.
- The words "SLA" never appear in the product; it is "time target".
- AI-written summaries can come later (Sprint 15) as drafts; today's summary is factual.

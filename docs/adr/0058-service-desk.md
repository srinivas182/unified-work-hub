# ADR-0058: Service desk: tickets are jobs with reply and fix time targets

- **Status:** Accepted
- **Date:** 2026-12-23
- **Sprint:** 25A

## Context

Ekasi iT Solutions answers client problems all day: calls, emails, WhatsApps. Leaders (Zendesk, Freshdesk, Jira Service Management, HubSpot) give ticket queues with SLA timers, business hours, pause rules and pre-breach warnings, but price per agent (Zendesk Suite Professional, where SLA management really lives, is about $115 per agent per month), keep tickets apart from the field work they lead to, and some show paused timers still ticking (a long-open Jira Service Management suggestion).

## Decision

1. **A ticket is a job** of a "Support ticket" job type (key `support_ticket`) that the `Desk` module makes per company when an owner or admin turns the desk on (`desk.settings.manage`). Tickets get comments, files, watchers, timesheets (24B) and cost (24C) with no new code. Statuses: New, Working on it, Waiting on the client, Waiting on a job, Fixed.
2. **Reply and fix time targets** come from the existing Targets module (Sprint 11, working hours and SA public holidays): defaults by priority (urgent 1 h / 4 h … low 8 h / 40 h of working time), editable in Time targets. The reply clock stops on the first move out of New; both clocks **pause** in the two waiting statuses and the board says "paused" rather than counting.
3. **`desk_tickets`** keeps only what tickets add: channel (phone, email, portal, WhatsApp, staff), who asked (name, email, phone: the minimum to reply), and the job it became. A requester's email or phone links the ticket to the client when known.
4. **The board** (`GET /desk/board`) lists tickets by status with both clocks; cards are ordered by the next running due time; counts of past-target, close and unassigned; all / mine / nobody's. Visibility is the job's (people see the tickets they can see as jobs).
5. **A ticket becomes a job** when someone must go out: the new job (same client) is linked as the same request, the ticket waits on it with its clock paused, and when the job is done (`JobStatusChanged`) the ticket moves to Fixed and its fix clock stops.
6. **Contracts, not tables:** Desk uses `Work\Contracts\Jobs` (new: `ensureType`, `createJob`, `setStatus`, `linkSameRequest`, `idsOfType`; `JobRef` gains status key and priority) and `Targets\Contracts\TimeTargets` (new: `clocksFor`, `ensureRules`).

## Consequences

- One board and one set of rules for internal jobs and client tickets; field work keeps the ticket's history.
- Email and WhatsApp still arrive in the Inbox; making tickets from them, the client portal and the client's rating come in 25B.
- Agent collision ("someone is replying"), macros/saved replies on tickets and CSAT reports come with 25B–25C.

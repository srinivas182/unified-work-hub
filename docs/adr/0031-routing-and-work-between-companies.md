# ADR-0031: Request routing, linked jobs, work orders and a shared client list

- **Status:** Accepted
- **Accepted:** 2026-12-22 by product owner (standing approval for Sprints 11–20)
- **Date:** 2026-12-22
- **Deciders:** Product owner, CTO/architect

## Context

Sprint 16: every request finds the right company and person. Done when: "App and Wi-Fi" is split between Julocode and Ekasi automatically, and Julocode sends Ekasi a work order. Help desks share work out well inside one company (Zoho Desk round robin by load or skill, Odoo Helpdesk balanced or random assignment, Bitrix24 open channel queues). None of them routes one request across the separate companies of a group, splits it into linked jobs, or lets one company order work from another while keeping each company's records private ([competitor review](../delivery/competitor-reviews/sprint-16-routing.md)).

## Decision

- **The front door is the group's inbox.** A new conversation in a group mailbox (email or WhatsApp) goes to the new **Routing** module. A company's own mailbox is already routed.
- **Rules are data (ADR-0008), set by group admins.** Each rule has a name, words or phrases (whole words, any case), optional channels and mailboxes, target companies, and who gets the job in each company. A rule must have at least one condition, so it can't catch everything. Rules are checked top to bottom, and every rule that fits adds its companies.
  - **One company:** a job there, and the conversation (with its messages and files) moves to that company's inbox so its team can reply.
  - **Several companies:** one job in each, **linked**. The conversation stays in the group's inbox.
  - **No rule fits:** a known client goes to the company that usually serves them (can be switched off).
  - **Otherwise "not sure":** the request goes to **triage**.
- **Rules, not AI.** Routing applies rules the group wrote, so it takes effect by itself; ADR-0011 is about AI output. A group can switch automatic routing off, so that every request waits in triage with the rules' suggestion. AI suggestions in triage are left for later, because they would send client messages to an AI provider. That needs an opt-in decision under POPIA.
- **Triage** shows requests with a time limit in working minutes (default 60, set per group). People with `routing.request.sort` (group admins and coordinators) choose one or more companies, or mark the request as not work. When sorting to one company they can choose to "remember this client". When the time limit passes, the group owner and admins are told, once (scheduler table `routing_checks`, `routing:chase`).
- **Who gets the job in a company:**
  - the least busy person (fewest open jobs), optionally among one role;
  - in turns (stable round robin, `routing_turns`);
  - by skill: people's skills per company (`routing_skills`), then the least busy among them, falling back to the role if nobody has the skill;
  - nobody yet.
  - With several companies on one rule: every company (linked jobs), one company in turns, or the company with the least open work.
- **Work between companies (Work module):**
  - **Links** (`work_job_links`, group-owned ids only). Across a link, each side sees only the other job's number, title, company, status, owner name and due date. The other job opens only for people who may view it.
  - **Work orders** (`work.job.order`): a job in another company, linked back. Its supervisors and owners are told. When it is done or cancelled, the job that asked gets a history line and its owner is told.
  - **Transfer** (`work.job.transfer`, sensitive): the job moves with its comments, files, history, watchers who work there, time targets and inbox link (`JobTransferred` event). It gets a number in the new company's series, and its old number stays in the history and the audit log.
  - Documents stay with the company that issued them. A quote or agreement is a legal record of the company that issued it.
- **Clients module:** one client list per group (`clients`): name, email addresses, cell numbers (normalised to +27…), the usual company and other companies.
  - Anyone with `clients.client.view` in any company sees the whole list, which is the point of sharing it.
  - Changes need `clients.client.manage`, and only for companies you manage.
  - Each email address or number belongs to one client, so routing never has to guess.
- **Group mailboxes see every company.** Background work for a group mailbox (forwarded email, mailbox sync, WhatsApp media, sending replies) runs with all of the group's companies in scope. That way a reply finds its conversation after it has moved to a company. Messages take the company of their conversation.

## POPIA

The client list holds only what's needed to recognise and contact a client. It follows the "Messages and jobs" retention, and clients can be removed. Routing reads message text only inside the group's own cell. No client data goes to any AI provider. Notifications about triage carry counts, not client details.

## Consequences

- A request for two companies becomes two linked jobs at once, and each company sees the other's progress without seeing its records.
- Companies in a group can order work from each other with a clear trail, and move work that landed in the wrong place without losing history.
- Group admins can see why each request went where it did ("Mentions “app” → Julocode (rule “Apps and websites”)").

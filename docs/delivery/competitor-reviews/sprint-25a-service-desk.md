# Competitor review: service desk (Sprint 25A)

| Product                 | What they do                                                                   | Gap for our customers                                                                                                      |
| ----------------------- | ------------------------------------------------------------------------------ | -------------------------------------------------------------------------------------------------------------------------- |
| Zendesk                 | Ticket queues, SLA by priority with business hours, pre-breach alerts, macros. | SLA management in Suite Professional (~$115/agent/month); setup complexity for small teams; tickets apart from field jobs. |
| Freshdesk               | SLA policies, business hours, pause on customer reply via automation.          | Pausing needs automations; field service is a separate add-on.                                                             |
| Jira Service Management | SLA goals, pause conditions, queues.                                           | Paused SLA fields still show a ticking next-breach time (open suggestion JSDCLOUD-15400); heavy for SMEs.                  |
| HubSpot Help Desk       | SLA goals by property, business hours, pause stages (newer).                   | Pausing arrived late (beta); tied to the HubSpot CRM tiers.                                                                |

## What we built instead

- Tickets are jobs, so the same board, comments, timesheets and costs work on them; no per-agent price.
- Reply and fix countdowns on every card in working hours, ordered most urgent first, with "paused" shown plainly while waiting on the client or a job.
- One press to make a job when someone must go out; the ticket is marked fixed when the job is done.
- Requesters link to the client from their email or phone; only the minimum details to reply are kept.

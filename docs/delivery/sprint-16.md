# Sprint 16: Routing and work between companies

- **Weeks:** 31–32
- **Goal:** Every request finds the right company and person.
- **Status:** Engineering complete, awaiting review.
- **Done when:** "App and Wi-Fi" is split between Julocode and Ekasi automatically; Julocode sends Ekasi a work order.

Decisions: [ADR-0031](../adr/0031-routing-and-work-between-companies.md). Competitor review: [sprint-16](competitor-reviews/sprint-16-routing.md). Previews: [previews/sprint-16](previews/sprint-16/).

## Sub-sprints

| #    | Subject            | Delivered                                                                                                                                                           |
| ---- | ------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 16.1 | Front-door routing | Rules by words, channel and mailbox; known clients go to their usual company; the reason is recorded; "Try a message" box; a setting to hold everything for review. |
| 16.2 | Linked jobs        | A request for two companies becomes a job in each, linked. Each side sees the other's number, status, owner and due date only.                                      |
| 16.3 | Triage             | "Requests to sort" with a working-time limit, escalated once to the group owner. Send to one or more companies, remember the client, or mark as not work.           |
| 16.4 | Who gets it        | Least busy, in turns, by skill (people's skills per company), or nobody yet; between companies by turns or workload.                                                |
| 16.5 | Between companies  | Work orders with progress and "done" shown back; move a job with its full history (new number, old one kept); one shared client list.                               |

## Verified

- **API:** the done-when journey (split, then a work order, done and reported back), single-company routing with the conversation moving inboxes, triage with escalation and learning the client, hold-for-review, rule checks, skills, transfer with history, client permissions and cross-tenant isolation. Full-suite numbers are in the pull request.
- **Web:** triage sorting and linked-job choice, rules in plain words and the test box, time-limit wording.

## Carried forward

- AI suggestions in triage (needs a POPIA opt-in decision with Muzi).
- Picking named people in the workflow builder (Sprint 17 polish).
- Mobile: triage on the phone (Sprint 17).

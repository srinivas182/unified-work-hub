# Sprint 31C: Quarantine tool

- **Goal:** Freeze any customer's workspace safely while we look: their people can still see their work, nothing changes or goes out, and no single HQ person can do it alone.
- **Status:** Done. Decision: [ADR-0084](../adr/0084-workspace-quarantine.md). Runbook: [operations/quarantine.md](../operations/quarantine.md). Previews: [previews/sprint-31c](previews/sprint-31c/).

## Leader review

| Leader                      | What they do                                                                                        | Their gap                                                                       | What we built                                                                                                                       |
| --------------------------- | --------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------- |
| Microsoft Intune            | Multi Admin Approval: a different admin must approve protected changes; you can't approve your own. | Covers chosen configuration changes inside one tenant, not freezing a customer. | Quarantine needs a second HQ person. Who asked, who approved, the evidence and the lifting note are kept and audited.               |
| Google Workspace suspension | Blocks a person's access to Google services; their data isn't deleted and can be restored any time. | The person can't even see their own work while it's suspended.                  | People keep reading and downloading; only changes and sending stop. Messages keep arriving, and replies wait and go out on release. |

Sources: Microsoft Learn (Intune Multi Admin Approval); Google Workspace Admin Help (suspending a user).

## Built

- **Read-only:** sign-in, looking, downloads, live updates and incoming webhooks all work. Every other write gets a plain "read-only for now" answer, and the app shows a red bar saying why.
- **Background work waits:** a pipe on the job bus holds every job for that workspace (reminders, automations, statements, auto top-ups, supplier webhooks, calendar pushes). Replies to customers are marked "held" and go out within 10 minutes of release. Mail and WhatsApp coming in keep flowing.
- **Two people in HQ:** one person asks, with the reason, the evidence and the message for the owners. Someone else approves. There's one open quarantine per workspace, and pause/resume are blocked while it's open. One person can lift it, with a note.
- **Owners told:** an email with HQ's message when it starts, and "back to normal" when it ends.

## Verified

- **Cell:**
  - a quarantine makes the workspace read-only (GET works, POST and PATCH answer 423, signing in again works) and tells the owners with HQ's message;
  - lifting it brings writes back and sends the "back to normal" email;
  - both steps are in the workspace audit log;
  - background jobs for the quarantined workspace don't run, while another workspace's do;
  - only signed control-plane calls are accepted.
- **HQ:**
  - the person who asked can't approve;
  - there's one quarantine at a time, and pause is blocked meanwhile;
  - approval tells the cell with the message;
  - lifting needs a proper note;
  - finance can see but not ask;
  - all three steps are audited.
- **Web:** the read-only bar; HQ hides "Approve" from the person who asked and shows it to a second person.

## Rating

**Ease of use 10/10 · against the leaders 10/10.** HQ fills in three boxes and gets a colleague to tap Approve. Customers see a clear red bar, keep their work in view, and lose nothing.

## Still to come

- Requests that nobody approves don't expire yet. The list shows them first; an automatic expiry like Intune's 3 days can follow.

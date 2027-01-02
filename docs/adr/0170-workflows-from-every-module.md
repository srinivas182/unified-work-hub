# ADR-0170: Workflows start from every module, not only jobs

- Status: accepted (owner's decision, 2 January 2027: "define workflow if pay is less than xyz accountant can pay, if more it should go for approvals"; module review fix 4)

## Context

Workflows could only start from job events (created, status, priority). The owner's examples (approve big payments, follow up overdue invoices, plan cover for long leave) start in other modules.

## Decision

- `Workflows/Engine/Triggers` is the one list of what can start a workflow, with plain labels and the fields each offers to conditions. Besides job events: invoice issued, payment received, invoice overdue, quote accepted, expense submitted and approved, leave requested, supplier invoice confirmed, goods received, timesheet approved, deal won, client added, pay run finalised, time target missed and site change approved. Amounts are in rand (`event.amount`), with cents for approval steps (`event.amount_cents`).
- New published events: `LeaveRequested`, `ExpenseSubmitted`, `DealWon`, `ClientAdded`, and `InvoiceOverdue` (a daily `billing:overdue` run at 06:20 SAST, once per invoice, the day after its due date).
- `ModuleTriggers` (Workflows) listens to them in the background after the change is saved, so a workflow can never hold up or undo what happened. Events about a job run on that job. The others start only workflows whose trigger and conditions match, and then get one small job named after what happened ("Invoice INV-0007 issued"), so tasks, approvals, messages, escalation and hand-over work unchanged. Nothing is created when nothing matches.
- The builder (simple and visual), the plain-words description and the AI drafter use the same list; a test keeps the web list and the server list identical.
- Four ready-made workflows: overdue invoices, big expense claims, long leave, won deals.

## Consequences

- Owners can build the CFO rule ("under R X finance pays, over R X it goes for approval") with an approval step on `supplier_invoice.confirmed` or `expense.submitted`, by dragging or by describing it to My Buddy.
- More triggers are a list entry plus an event in the module.

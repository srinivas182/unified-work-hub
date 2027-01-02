/**
 * Everything that can start a workflow (R4, ADR-0170). Mirrors
 * Workflows/Engine/Triggers.php on the server (a server test checks both
 * lists have the same events). Amounts are in rand.
 */
export interface Trigger {
  value: string;
  label: string;
  group: string;
  fields: { value: string; label: string }[];
}

const f = (value: string, label: string) => ({ value, label });

export const TRIGGERS: Trigger[] = [
  { value: 'job.created', label: 'a job is created', group: 'Jobs', fields: [] },
  {
    value: 'job.status_changed',
    label: 'a job changes status',
    group: 'Jobs',
    fields: [f('event.to', 'the new status')],
  },
  {
    value: 'job.priority_changed',
    label: 'a job’s priority changes',
    group: 'Jobs',
    fields: [f('event.to', 'the new priority')],
  },
  {
    value: 'time_target.missed',
    label: 'a time target is missed',
    group: 'Jobs',
    fields: [f('event.kind', 'which target (respond or fix)')],
  },
  {
    value: 'variation.approved',
    label: 'a client approves a change on a site',
    group: 'Jobs',
    fields: [f('event.amount', 'the amount (R)')],
  },
  {
    value: 'invoice.issued',
    label: 'an invoice is issued',
    group: 'Money',
    fields: [
      f('event.amount', 'the invoice total (R)'),
      f('event.number', 'the invoice number'),
      f('event.client', 'the client'),
    ],
  },
  {
    value: 'payment.received',
    label: 'a client pays an invoice',
    group: 'Money',
    fields: [
      f('event.amount', 'the amount paid (R)'),
      f('event.paid_in_full', 'paid in full (yes or no)'),
      f('event.method', 'how they paid'),
      f('event.number', 'the invoice number'),
    ],
  },
  {
    value: 'invoice.overdue',
    label: 'an invoice becomes overdue',
    group: 'Money',
    fields: [
      f('event.amount', 'what is still owed (R)'),
      f('event.number', 'the invoice number'),
      f('event.client', 'the client'),
    ],
  },
  {
    value: 'quote.accepted',
    label: 'a client accepts a quote',
    group: 'Money',
    fields: [f('event.amount', 'the quote total (R)'), f('event.number', 'the quote number')],
  },
  {
    value: 'expense.submitted',
    label: 'someone claims an expense',
    group: 'Money',
    fields: [
      f('event.amount', 'the amount claimed (R)'),
      f('event.category', 'the category'),
      f('event.person', 'who claimed'),
    ],
  },
  {
    value: 'expense.approved',
    label: 'an expense claim is approved',
    group: 'Money',
    fields: [f('event.amount', 'the amount (R)'), f('event.category', 'the category')],
  },
  {
    value: 'supplier_invoice.confirmed',
    label: 'a supplier invoice is confirmed',
    group: 'Buying',
    fields: [f('event.amount', 'the invoice total (R)'), f('event.supplier', 'the supplier')],
  },
  {
    value: 'goods.received',
    label: 'ordered goods arrive',
    group: 'Buying',
    fields: [
      f('event.amount', 'the value received (R)'),
      f('event.complete', 'the whole order arrived (yes or no)'),
    ],
  },
  {
    value: 'leave.requested',
    label: 'someone asks for leave',
    group: 'People',
    fields: [
      f('event.days', 'how many days'),
      f('event.type', 'the kind of leave'),
      f('event.person', 'who asked'),
    ],
  },
  {
    value: 'timesheet.approved',
    label: 'a timesheet is approved',
    group: 'People',
    fields: [f('event.hours', 'hours in the week'), f('event.person', 'whose timesheet')],
  },
  {
    value: 'payrun.finalised',
    label: 'a pay run is finalised',
    group: 'People',
    fields: [f('event.amount', 'total take-home pay (R)'), f('event.label', 'the pay run')],
  },
  {
    value: 'deal.won',
    label: 'a deal is won',
    group: 'Clients and sales',
    fields: [f('event.amount', 'the deal value (R)'), f('event.name', 'the deal')],
  },
  {
    value: 'client.added',
    label: 'a new client is added',
    group: 'Clients and sales',
    fields: [f('event.name', 'the client’s name')],
  },
];

export const triggerLabel = (event: string | undefined) =>
  TRIGGERS.find((t) => t.value === event)?.label ?? 'something happens';

export const triggerFields = (event: string | undefined) =>
  TRIGGERS.find((t) => t.value === event)?.fields ?? [];

/** Triggers grouped for a picker: Jobs, Money, Buying, People, Clients and sales. */
export const triggerGroups = () =>
  [...new Set(TRIGGERS.map((t) => t.group))].map((g) => ({
    group: g,
    triggers: TRIGGERS.filter((t) => t.group === g),
  }));

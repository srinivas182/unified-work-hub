import type { Condition, Definition, Step, StepType, WhoRef } from '../../../lib/workflows';

export interface PlacedStep extends Step {
  ui?: { x: number; y: number };
  locked?: boolean;
}

export const palette: { type: StepType; label: string; hint: string }[] = [
  { type: 'task', label: 'Task', hint: 'Give someone something to do' },
  { type: 'condition', label: 'Check', hint: 'Go one way or another' },
  { type: 'approval', label: 'Approval', hint: 'Ask for a yes or no' },
  { type: 'message', label: 'Message', hint: 'Tell the client or the team' },
  { type: 'escalation', label: 'Escalate', hint: 'Tell someone more senior' },
  { type: 'handover', label: 'Hand over', hint: 'To a person or another company' },
];

export const typeLabel: Record<StepType, string> = {
  trigger: 'Starts when',
  task: 'Task',
  condition: 'Check',
  approval: 'Approval',
  message: 'Message',
  escalation: 'Escalate',
  handover: 'Hand over',
};

/** The links each type has, with labels for the canvas and the settings panel. */
export const links: Record<
  StepType,
  { key: 'next' | 'then' | 'else' | 'approved' | 'rejected'; label: string }[]
> = {
  trigger: [{ key: 'next', label: 'Then' }],
  task: [{ key: 'next', label: 'Then' }],
  condition: [
    { key: 'then', label: 'If yes' },
    { key: 'else', label: 'If no' },
  ],
  approval: [
    { key: 'approved', label: 'If approved' },
    { key: 'rejected', label: 'If not approved' },
  ],
  message: [{ key: 'next', label: 'Then' }],
  escalation: [{ key: 'next', label: 'Then' }],
  handover: [{ key: 'next', label: 'Then' }],
};

const owner: WhoRef = { kind: 'job_owner' };
const supervisors: WhoRef = { kind: 'role', role: 'supervisor' };

export function newStep(type: StepType, id: string, x: number, y: number): PlacedStep {
  const base = { id, type, ui: { x, y } };
  switch (type) {
    case 'task':
      return {
        ...base,
        title: 'Call the client about {{job.reference}}',
        assign: owner,
        due_in_minutes: 60,
        next: null,
      };
    case 'condition':
      return {
        ...base,
        label: 'Big quote',
        conditions: [{ field: 'job.custom.quote_amount', op: 'gte', value: 100000 }],
        match: 'all',
        then: null,
        else: null,
      };
    case 'approval':
      return {
        ...base,
        subject_type: 'quote',
        title: 'Quote for {{job.reference}}',
        amount_field: 'job.custom.quote_amount',
        approved: null,
        rejected: null,
      };
    case 'message':
      return {
        ...base,
        to: 'client',
        text: 'Thanks, we’ve logged this as {{job.reference}}.',
        next: null,
      };
    case 'escalation':
      return {
        ...base,
        to: [supervisors],
        after_minutes: 60,
        text: 'This job needs attention.',
        next: null,
      };
    case 'handover':
      return { ...base, to: supervisors, next: null };
    default:
      return { ...base, event: 'job.created', conditions: [], next: null };
  }
}

export function nextId(def: Definition, type: StepType): string {
  const used = new Set(def.steps.map((s) => s.id));
  for (let i = 1; ; i++) {
    const id = `${type}-${i}`;
    if (!used.has(id)) return id;
  }
}

/** Removes a step and any links to it. */
export function removeStep(def: Definition, id: string): Definition {
  return {
    steps: def.steps
      .filter((s) => s.id !== id)
      .map((s) => {
        const c = { ...s };
        for (const k of ['next', 'then', 'else', 'approved', 'rejected'] as const)
          if (c[k] === id) c[k] = null;
        return c;
      }),
  };
}

/** Positions for steps that have none yet (older workflows): a simple top-down layout. */
export function withLayout(def: Definition): { steps: PlacedStep[] } {
  let y = 40;
  return {
    steps: (def.steps as PlacedStep[]).map((s, i) => {
      if (s.ui) return s;
      const placed = { ...s, ui: { x: 40 + (i % 2) * 300, y } };
      y += 160;
      return placed;
    }),
  };
}

export const conditionFields: { value: string; label: string }[] = [
  { value: 'job.priority', label: 'Priority' },
  { value: 'job.status', label: 'Status' },
  { value: 'job.source', label: 'Came in from' },
  { value: 'job.custom.quote_amount', label: 'Quote amount (rand)' },
  { value: 'event.to', label: 'New value (status or priority)' },
  { value: 'job.title', label: 'Job title' },
];

export const ops: { value: string; label: string }[] = [
  { value: 'is', label: 'is' },
  { value: 'is_not', label: 'is not' },
  { value: 'in', label: 'is one of' },
  { value: 'contains', label: 'contains' },
  { value: 'gte', label: 'is at least' },
  { value: 'gt', label: 'is more than' },
  { value: 'lte', label: 'is at most' },
  { value: 'lt', label: 'is less than' },
  { value: 'is_empty', label: 'is empty' },
  { value: 'is_not_empty', label: 'is filled in' },
];

export function parseValue(op: string, raw: string): Condition['value'] {
  if (op === 'in')
    return raw
      .split(',')
      .map((x) => x.trim())
      .filter(Boolean);
  if (['gte', 'gt', 'lte', 'lt'].includes(op)) return Number(raw.replace(/[^\d.]/g, '')) || 0;
  return raw;
}

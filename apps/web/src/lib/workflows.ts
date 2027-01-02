import { TRIGGERS } from './workflowTriggers';
import { roleLabel } from './approvals';

export type StepType =
  'trigger' | 'task' | 'condition' | 'approval' | 'message' | 'escalation' | 'handover';

export interface WhoRef {
  kind: 'job_owner' | 'role' | 'user';
  role?: string;
  id?: string;
}

export interface Condition {
  field: string;
  op: string;
  value?: unknown;
}

export interface Step {
  id: string;
  type: StepType;
  event?: string;
  conditions?: Condition[];
  match?: 'all' | 'any';
  label?: string;
  title?: string;
  text?: string;
  assign?: WhoRef;
  to?: WhoRef | WhoRef[] | 'client';
  to_company?: string;
  due_in_minutes?: number;
  after_minutes?: number;
  wait?: boolean;
  subject_type?: string;
  amount?: number;
  amount_field?: string;
  next?: string | null;
  then?: string | null;
  else?: string | null;
  approved?: string | null;
  rejected?: string | null;
}

export interface Definition {
  steps: Step[];
}

export interface WorkflowSummary {
  id: string;
  company_id: string | null;
  name: string;
  description: string | null;
  status: 'draft' | 'on' | 'off';
  version: number | null;
  template_key: string | null;
  summary?: string | null;
}

export interface VersionInfo {
  id: string;
  number: number | null;
  notes?: string | null;
  published_by?: string | null;
  published_at?: string | null;
  edited_by?: string | null;
  definition?: Definition;
}

export interface WorkflowDetail extends WorkflowSummary {
  active: VersionInfo | null;
  draft: VersionInfo | null;
  versions: VersionInfo[];
  can?: { manage: boolean; publish: boolean; suggest?: boolean; lock?: boolean };
  draft_summary?: string | null;
  summary?: string | null;
}

export interface TraceLine {
  step_id: string;
  type: StepType;
  outcome: string;
  summary: string;
}

export interface RunInfo {
  id: string;
  workflow: string | null;
  version: number | null;
  status: 'running' | 'waiting' | 'done' | 'failed';
  waiting_kind: string | null;
  started_at: string;
  steps: (TraceLine & { at: string })[];
}

export const eventText: Record<string, string> = Object.fromEntries(
  TRIGGERS.map((t) => [t.value, t.label]),
);

const fieldText: Record<string, string> = {
  'job.priority': 'priority',
  'job.status': 'status',
  'job.source': 'it came from',
  'job.title': 'title',
  'job.type': 'job type',
  'event.to': 'the new value',
};

const opText: Record<string, string> = {
  is: 'is',
  is_not: 'is not',
  in: 'is one of',
  not_in: 'is not one of',
  contains: 'contains',
  gt: 'is more than',
  gte: 'is at least',
  lt: 'is less than',
  lte: 'is at most',
  is_empty: 'is empty',
  is_not_empty: 'is filled in',
};

const placeholders: Record<string, string> = {
  'job.reference': '[job number]',
  'job.title': '[job title]',
  'job.priority': '[priority]',
  'job.status_name': '[status]',
  'job.owner': '[owner]',
  'job.client': '[client]',
};

/** "{{job.reference}}" shows as "[job number]" in descriptions. */
export function readable(text: string): string {
  return text.replace(
    /\{\{\s*([a-z0-9_.]+)\s*\}\}/gi,
    (_m, key: string) =>
      placeholders[key] ?? `[${key.replace(/^job\.(custom\.)?/, '').replaceAll('_', ' ')}]`,
  );
}

/** A trigger's own words for a field ("how many days"), else the first trigger that has it. */
function eventFieldText(field: string, event?: string): string | undefined {
  const own = TRIGGERS.find((t) => t.value === event)?.fields.find((x) => x.value === field);
  const any = own ?? TRIGGERS.flatMap((t) => t.fields).find((x) => x.value === field);
  return any?.label.replace(/\s*\(R\)$/, '');
}

export function conditionText(c: Condition, event?: string): string {
  const field =
    fieldText[c.field] ??
    (c.field.startsWith('event.') ? eventFieldText(c.field, event) : undefined) ??
    c.field.replace(/^(job\.custom|event)\./, '').replaceAll('_', ' ');
  const money = /amount/.test(c.field) && typeof c.value === 'number';
  const value = money
    ? `R${(c.value as number).toLocaleString('en-ZA').replace(/\u00a0/g, ' ')}`
    : Array.isArray(c.value)
      ? c.value.join(' or ')
      : c.value === undefined
        ? ''
        : String(c.value);
  const shown = c.field === 'job.source' && value === 'inbox' ? 'email or WhatsApp' : value;
  return `${field} ${opText[c.op] ?? c.op}${shown !== '' ? ` ${shown}` : ''}`.trim();
}

export function whoText(w: WhoRef | undefined): string {
  if (!w) return 'someone';
  if (w.kind === 'job_owner') return 'the job owner';
  if (w.kind === 'user') return 'a named person';
  return `the least busy ${(roleLabel[w.role ?? ''] ?? w.role ?? '').toLowerCase()}`;
}

function listText(to: WhoRef[] | undefined): string {
  return (to ?? [])
    .map((w) => (w.kind === 'role' ? (roleLabel[w.role ?? ''] ?? w.role ?? '') + 's' : whoText(w)))
    .join(' and ');
}

export function minutesText(m: number): string {
  const h = Math.floor(m / 60);
  const r = m % 60;
  return h === 0 ? `${r} min` : r === 0 ? `${h} h` : `${h} h ${r} min`;
}

/** One step in plain English (used for the summary and the step list). */
export function describe(step: Step, companies: Record<string, string> = {}): string {
  return readable(describeRaw(step, companies));
}

function describeRaw(step: Step, companies: Record<string, string>): string {
  switch (step.type) {
    case 'trigger': {
      const when = `When ${eventText[step.event ?? ''] ?? 'something happens'}`;
      const conds = step.conditions ?? [];
      return conds.length
        ? `${when} and ${conds.map((c) => conditionText(c, step.event)).join(' and ')}`
        : when;
    }
    case 'task':
      return `Give ${whoText(step.assign)} a task: “${step.title ?? ''}”${step.due_in_minutes ? `, due in ${minutesText(step.due_in_minutes)}` : ''}${step.wait ? ', and wait until it’s done' : ''}`;
    case 'condition':
      return `Check: ${(step.conditions ?? []).map((c) => conditionText(c)).join(step.match === 'any' ? ' or ' : ' and ')}`;
    case 'approval':
      return `Ask for approval of the ${step.subject_type ?? 'request'} (“${step.title ?? ''}”) using the approval rules`;
    case 'message':
      return step.to === 'client'
        ? `Message the client: “${step.text ?? ''}”`
        : `Tell ${listText(step.to as WhoRef[])}: “${step.text ?? ''}”`;
    case 'escalation':
      return `${step.after_minutes ? `If it’s still open after ${minutesText(step.after_minutes)} of working time, escalate` : 'Escalate'} to ${listText(step.to as WhoRef[])}`;
    case 'handover':
      return step.to_company
        ? `Hand over to ${companies[step.to_company] ?? 'another company'}${step.to && !Array.isArray(step.to) && step.to !== 'client' ? ` (${whoText(step.to)})` : ''}`
        : `Hand the job to ${whoText(step.to as WhoRef)}`;
  }
}

/** Steps in the order they run, following "then" before "else". */
export function ordered(def: Definition): { step: Step; depth: number; via?: string }[] {
  const byId = new Map(def.steps.map((s) => [s.id, s]));
  const start = def.steps.find((s) => s.type === 'trigger');
  const out: { step: Step; depth: number; via?: string }[] = [];
  const seen = new Set<string>();
  const walk = (id: string | null | undefined, depth: number, via?: string) => {
    if (!id || seen.has(id)) return;
    const s = byId.get(id);
    if (!s) return;
    seen.add(id);
    out.push({ step: s, depth, via });
    if (s.type === 'condition') {
      walk(s.then, depth + 1, 'If yes');
      walk(s.else, depth + 1, 'If no');
    } else if (s.type === 'approval') {
      walk(s.approved, depth + 1, 'If approved');
      walk(s.rejected, depth + 1, 'If not approved');
    } else {
      walk(s.next, depth);
    }
  };
  walk(start?.id, 0);
  return out;
}

import { useQuery } from '@tanstack/react-query';
import { getJson } from './jobs';
export type ApprovalStatus = 'pending' | 'approved' | 'rejected' | 'cancelled';
export type SubjectType =
  | 'quote'
  | 'purchase'
  | 'expense'
  | 'discount'
  | 'leave'
  | 'contract'
  | 'timesheet'
  | 'payroll'
  | 'supplier_payment'
  | 'other';

export interface ApprovalSummary {
  id: string;
  company_id: string;
  subject_type: SubjectType;
  title: string;
  amount: number | null;
  currency: string;
  amount_text: string;
  status: ApprovalStatus;
  step: number;
  step_name: string | null;
  steps_total: number;
  requested_by: { id: string; name: string | null };
  job_id: string | null;
  /** What asked for it (a quote, a purchase request), to link back. */
  source?: { module: string; id: string } | null;
  waiting_for_me: boolean;
  created_at: string;
  decided_at: string | null;
}

export interface ApprovalPerson {
  id: string;
  name: string | null;
  status: 'waiting' | 'approved' | 'rejected' | 'skipped';
  channel: 'app' | 'email' | 'whatsapp' | null;
  comment: string | null;
  escalated_to: boolean;
  /** The away approver this person decides for (ADR-0171). */
  covering_for?: string | null;
  decided_at: string | null;
}

export interface ApprovalDetail extends ApprovalSummary {
  details: string | null;
  job: { id: string; reference: string; title: string } | null;
  steps: {
    name: string;
    mode: 'any' | 'all';
    state: 'approved' | 'rejected' | 'waiting' | 'later';
    people: ApprovalPerson[];
  }[];
  can_cancel: boolean;
}

export interface Who {
  kind: 'role' | 'user' | 'owner';
  role?: string;
  id?: string;
  name?: string | null;
}

export interface RuleStep {
  name: string;
  approvers: Who[];
  mode: 'any' | 'all';
  remind_after_minutes: number;
  escalate_after_minutes: number;
  escalate_to: Who[];
}

export interface ApprovalRule {
  id: string;
  company_id: string | null;
  name: string;
  subject_type: SubjectType | null;
  min_amount: number | null;
  currency: string;
  steps: RuleStep[];
  quick_approve_limit: number | null;
  active: boolean;
}

export const subjectLabel: Record<SubjectType, string> = {
  quote: 'Quote',
  purchase: 'Purchase',
  expense: 'Expense',
  discount: 'Discount',
  leave: 'Leave',
  contract: 'Contract',
  timesheet: 'Timesheet',
  payroll: 'Pay run',
  supplier_payment: 'Supplier payment',
  other: 'Other',
};

export const statusText: Record<ApprovalStatus, string> = {
  pending: 'Waiting',
  approved: 'Approved',
  rejected: 'Not approved',
  cancelled: 'Cancelled',
};

/** Roles people can pick for approvers and escalation (group roles apply across companies). */
export const roleLabel: Record<string, string> = {
  supervisor: 'Supervisor',
  company_owner: 'Company owner',
  company_admin: 'Company admin',
  finance: 'Finance',
  hr: 'HR',
  group_owner: 'Group owner',
  group_admin: 'Group admin',
  group_finance: 'Group finance',
  job_lead: 'Job lead',
  staff: 'Staff member',
};

export function whoText(w: Who): string {
  if (w.kind === 'owner') return 'The job owner';
  if (w.kind === 'user') return w.name ?? 'A person';
  return roleLabel[w.role ?? ''] ?? w.role ?? '';
}

/** "R185 000,00" (en-ZA), matching the API's amount_text. */
export function formatMoney(minor: number | null, currency = 'ZAR'): string {
  if (minor === null) return '';
  return new Intl.NumberFormat('en-ZA', { style: 'currency', currency })
    .format(minor / 100)
    .replace(/[\u00a0\u202f]/g, ' ')
    .replace(/^R\s/, 'R');
}

/** "185 000,50" or "185000.50" typed by a person → cents. */
export function toMinor(typed: string): number | null {
  const clean = typed.replace(/[^\d,.]/g, '').replace(/\s/g, '');
  if (clean === '') return null;
  const lastSep = Math.max(clean.lastIndexOf(','), clean.lastIndexOf('.'));
  const hasCents = lastSep !== -1 && clean.length - lastSep - 1 <= 2;
  const whole = hasCents
    ? clean.slice(0, lastSep).replace(/[,.]/g, '')
    : clean.replace(/[,.]/g, '');
  const cents = hasCents ? clean.slice(lastSep + 1).padEnd(2, '0') : '00';
  const value = Number(whole || '0') * 100 + Number(cents);
  return Number.isFinite(value) ? value : null;
}

export function hoursText(minutes: number): string {
  const h = Math.floor(minutes / 60);
  const m = minutes % 60;
  if (h === 0) return `${m} min`;
  return m === 0 ? `${h} h` : `${h} h ${m} min`;
}

/** Where the thing that asked for approval lives in the app, if it has a page. */
export function sourceLink(
  source: ApprovalSummary['source'],
): { to: string; label: string } | null {
  if (!source) return null;
  if (source.module === 'purchasing')
    return { to: `/purchases/requests/${source.id}`, label: 'Open the request and its photos' };
  if (source.module === 'supplier_payment')
    return { to: `/purchases/invoices/${source.id}`, label: 'Open the supplier invoice' };
  if (source.module === 'billing') return { to: `/quotes/${source.id}`, label: 'Open the quote' };
  if (source.module === 'expenses')
    return { to: `/expenses/${source.id}`, label: 'Open the claim and its slip' };
  return null;
}

/** "While I'm away, send my approvals to…" (Batch C, ADR-0171). */
export interface CoverRow {
  id: string;
  user_id: string;
  cover_user_id: string;
  name: string | null;
  starts_on: string;
  ends_on: string;
  note: string | null;
  active: boolean;
}

export interface MyCover {
  covers: CoverRow[];
  covering: CoverRow[];
  is_approver: boolean;
  colleagues: { id: string; name: string }[];
}

export function useMyCover() {
  return useQuery({
    queryKey: ['approval-cover'],
    queryFn: async () => (await getJson<{ data: MyCover }>('approvals/cover')).data,
  });
}

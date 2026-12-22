/** Request routing (ADR-0031): rules, settings, the triage queue and skills. */

export type Strategy = 'none' | 'workload' | 'turns' | 'skill';
export type Pick = 'all' | 'turns' | 'workload';

export interface RoutingTarget {
  company_id: string;
  assign: { strategy: Strategy; role?: string | null; skill?: string | null };
}

export interface RoutingRule {
  id: string;
  name: string;
  position: number;
  active: boolean;
  channels: ('email' | 'whatsapp')[];
  mailbox_ids: string[];
  words: string[];
  targets: RoutingTarget[];
  pick: Pick;
}

export interface RoutingSettings {
  auto_route: boolean;
  known_clients_first: boolean;
  triage_minutes: number;
}

export interface RoutedRequest {
  id: string;
  status: 'routed' | 'split' | 'triage' | 'sorted' | 'dismissed';
  reason: string;
  conversation: {
    id: string;
    channel: string;
    subject: string;
    snippet: string;
    contact: string | null;
  } | null;
  suggested: { id: string; name: string | null }[];
  companies: { id: string; name: string | null }[];
  jobs: { id: string; reference: string; company: string | null; status: string }[];
  due_at: string | null;
  late: boolean;
  escalated: boolean;
  decided_by: string | null;
  created_at: string | null;
}

export const strategyLabel: Record<Strategy, string> = {
  workload: 'The least busy person',
  turns: 'Take turns',
  skill: 'Someone with a skill',
  none: 'Nobody yet (their team picks it up)',
};

export const pickLabel: Record<Pick, string> = {
  all: 'Every company (one linked job each)',
  turns: 'One company, taking turns',
  workload: 'The company with the least open work',
};

export const roleLabel: Record<string, string> = {
  staff: 'Staff',
  job_lead: 'Job leads',
  supervisor: 'Supervisors',
  company_admin: 'Company admins',
  company_owner: 'Company owners',
  finance: 'Finance',
  hr: 'HR',
};

export const statusLabel: Record<RoutedRequest['status'], string> = {
  routed: 'Sent',
  split: 'Split',
  triage: 'To sort',
  sorted: 'Sorted by hand',
  dismissed: 'Not work',
};

/** "In 25 min" / "12 min late" for a triage time limit. */
export function timeLeft(dueAt: string | null, now = Date.now()): string {
  if (!dueAt) return '';
  const mins = Math.round((new Date(dueAt).getTime() - now) / 60000);
  if (mins >= 0) return mins >= 60 ? `${Math.round(mins / 60)} h left` : `${mins} min left`;
  return -mins >= 60 ? `${Math.round(-mins / 60)} h late` : `${-mins} min late`;
}

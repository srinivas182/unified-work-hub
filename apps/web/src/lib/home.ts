export type DashboardView = 'me' | 'team' | 'company' | 'group';

export interface JobLine {
  id: string;
  reference: string;
  title: string;
  status_name: string;
  status_category: string;
  company_id: string;
  due_at: string | null;
  owner_id: string | null;
  owner_name: string | null;
}

export interface JobCounts {
  open: number;
  overdue: number;
  due_today: number;
  unassigned: number;
  created_7d: number;
  done_7d: number;
}

export interface TargetCounts {
  late: number;
  at_risk: number;
  met_30d: number;
  missed_30d: number;
  met_rate?: number | null;
}

export interface Dashboard {
  view: DashboardView;
  views: DashboardView[];
  company_id: string | null;
  companies: { id: string; name: string }[];
  jobs: JobCounts;
  /** New and finished per day, last 14 days (Sprint 20B). */
  trend?: { date: string; created: number; done: number }[];
  time_targets: TargetCounts;
  late?: JobLine[];
  overdue?: JobLine[];
  due_today?: JobLine[];
  unassigned?: JobLine[];
  people?: { owner_id: string | null; name: string; open: number; overdue: number }[];
  approvals?: {
    count?: number;
    items?: { id: string; title: string; amount_text: string; requested_by: string | null }[];
    pending?: number;
    oldest_since?: string | null;
  };
  approvals_for_me?: {
    count: number;
    items: { id: string; title: string; amount_text: string; requested_by: string | null }[];
  };
  inbox?: { open: number; unassigned: number; mine: number; waiting_over_day: number };
  documents?: { out_for_signature: number; signed_7d: number };
  companies_table?: {
    company_id: string;
    name: string;
    open: number;
    overdue: number;
    due_today: number;
    done_7d: number;
    late: number;
    at_risk: number;
    met_rate: number | null;
    approvals_pending: number;
  }[];
}

export const viewLabel: Record<DashboardView, string> = {
  me: 'My day',
  team: 'Team',
  company: 'Company',
  group: 'Group',
};

export interface SearchResults {
  jobs: { id: string; reference: string; title: string; status_name: string }[];
  conversations: {
    id: string;
    subject: string;
    contact: string | null;
    channel: string;
    status: string;
    last_message_at: string | null;
  }[];
  documents: {
    id: string;
    title: string;
    status: string;
    job_id: string | null;
    updated_at: string | null;
  }[];
}

import { useQuery } from '@tanstack/react-query';
import { getJson } from './jobs';

export interface LeaveType {
  id: string;
  kind: 'annual' | 'sick' | 'family' | 'parental' | 'unpaid' | 'custom';
  name: string;
  color: string;
  paid: boolean;
  weeks_per_cycle: number | null;
  days_per_cycle: number | null;
  cycle_months: number;
  accrual: 'upfront' | 'monthly';
  carry_over: boolean;
  carry_max: number | null;
  carry_months: number;
  note_after_days: number | null;
  min_service_months: number | null;
  counts: 'working' | 'calendar';
  active: boolean;
  legal: boolean;
  rule: string;
}

export interface Balance {
  type_id: string;
  kind: LeaveType['kind'];
  name: string;
  color: string;
  paid: boolean;
  tracked: boolean;
  available?: number;
  entitlement?: number;
  earned?: number;
  carried?: number;
  carried_use_by?: string | null;
  adjusted?: number;
  taken: number;
  booked?: number;
  cycle?: [string, string];
  next_earning?: { date: string; days: number } | null;
  note: string | null;
}

export interface LeavePerson {
  id: string;
  company_id: string;
  company: string | null;
  name: string;
  job_title: string;
  start_date: string;
  work_days: number[];
  is_me: boolean;
  balances?: Balance[];
}

export interface MyLeave {
  record: LeavePerson | null;
  balances: Balance[];
  types: LeaveType[];
  holidays: { date: string; name: string; company: boolean }[];
  can_manage: boolean;
}

export interface LeaveCount {
  days: number;
  excluded: { date: string; reason: string }[];
  after: number | null;
  enough: boolean;
  note_needed: boolean;
  summary: string;
}

export interface LeaveSettings {
  company_id: string;
  work_days: number[];
  max_away: number | null;
  types: LeaveType[];
  closed_days: { id: string; date: string; name: string }[];
  holidays: { date: string; name: string }[];
}

export function useMyLeave() {
  return useQuery({
    queryKey: ['leave-me'],
    queryFn: async () => (await getJson<{ data: MyLeave }>('leave/me')).data,
  });
}

export function useTeamLeave(companyId: string | undefined) {
  return useQuery({
    queryKey: ['leave-team', companyId],
    enabled: Boolean(companyId),
    retry: false,
    queryFn: async () =>
      (
        await getJson<{ data: { can_manage: boolean; types: LeaveType[]; people: LeavePerson[] } }>(
          `leave/team?company_id=${companyId}`,
        )
      ).data,
  });
}

export function useLeaveSettings(companyId: string | undefined) {
  return useQuery({
    queryKey: ['leave-settings', companyId],
    enabled: Boolean(companyId),
    queryFn: async () =>
      (await getJson<{ data: LeaveSettings }>(`leave/settings?company_id=${companyId}`)).data,
  });
}

export const weekdays = [
  { n: 1, short: 'Mon', long: 'Monday' },
  { n: 2, short: 'Tue', long: 'Tuesday' },
  { n: 3, short: 'Wed', long: 'Wednesday' },
  { n: 4, short: 'Thu', long: 'Thursday' },
  { n: 5, short: 'Fri', long: 'Friday' },
  { n: 6, short: 'Sat', long: 'Saturday' },
  { n: 7, short: 'Sun', long: 'Sunday' },
];

/** "11.25" / "1" without trailing zeros. */
export function num(n: number | undefined | null): string {
  return String(Math.round((n ?? 0) * 100) / 100);
}

/** "11.25 days" / "1 day". */
export function daysText(n: number | undefined | null): string {
  const v = num(n);
  return `${v} ${v === '1' ? 'day' : 'days'}`;
}

/** "Mon 11 Jan" in South African English, from a date. */
export function dayLabel(iso: string): string {
  const d = new Date(`${iso}T12:00:00`);
  const weekday = d.toLocaleDateString('en-ZA', { weekday: 'short' }).replace(/[,.]/g, '');
  const month = d.toLocaleDateString('en-ZA', { month: 'short' }).replace(/\./g, '');
  return `${weekday} ${d.getDate()} ${month}`;
}

/** The small line under a balance: what comes next, or what was carried. */
export function balanceHint(b: Balance): string | null {
  if (!b.tracked) return b.note;
  if (b.note) return b.note;
  const parts: string[] = [];
  if (b.carried && b.carried_use_by)
    parts.push(`${daysText(b.carried)} from last year, use by ${dayLabel(b.carried_use_by)}`);
  if (b.next_earning)
    parts.push(`+${num(b.next_earning.days)} on ${dayLabel(b.next_earning.date)}`);
  if (b.booked) parts.push(`${daysText(b.booked)} waiting for approval`);
  return parts.join(' · ') || (b.taken ? `${daysText(b.taken)} taken this cycle` : null);
}

export interface LeaveRequest {
  id: string;
  company_id: string;
  staff_record_id: string;
  person: string | null;
  is_me: boolean;
  type: { id: string; name: string; color: string; kind: LeaveType['kind'] } | null;
  from: string;
  to: string;
  start_half: boolean;
  end_half: boolean;
  days: number;
  status: 'pending' | 'approved' | 'declined' | 'cancelled';
  reason: string | null;
  cover: { id: string; name: string | null } | null;
  hand_over: boolean;
  has_note: boolean;
  note_needed: boolean;
  approval_id: string | null;
  decided_at: string | null;
  created_at: string;
  can_cancel: boolean;
  /** Approved leave that hasn't ended: shorter at once, longer asks again for the extra days. */
  can_change_last_day?: boolean;
  clashes?: {
    people: { name: string; from: string; to: string }[];
    limit: number | null;
    over_limit: boolean;
  };
}

export interface LeaveMonth {
  month: string;
  work_days: number[];
  people: { id: string; name: string; is_me: boolean }[];
  entries: {
    id: string;
    staff_record_id: string;
    from: string;
    to: string;
    status: 'pending' | 'approved';
    type: string;
    color: string;
  }[];
  days_off: { date: string; name: string }[];
}

export function useLeaveRequests(companyId: string | undefined, scope: 'mine' | 'team') {
  return useQuery({
    queryKey: ['leave-requests', companyId, scope],
    enabled: Boolean(companyId),
    retry: false,
    queryFn: async () =>
      (
        await getJson<{ data: { can_manage: boolean; requests: LeaveRequest[] } }>(
          `leave/requests?company_id=${companyId}&scope=${scope}`,
        )
      ).data,
  });
}

export function useLeaveMonth(companyId: string | undefined, month: string) {
  return useQuery({
    queryKey: ['leave-month', companyId, month],
    enabled: Boolean(companyId),
    retry: false,
    queryFn: async () =>
      (await getJson<{ data: LeaveMonth }>(`leave/month?company_id=${companyId}&month=${month}`))
        .data,
  });
}

/** "Mon 11 Jan – Fri 15 Jan", or one day. */
export function rangeLabel(from: string, to: string): string {
  return from === to ? dayLabel(from) : `${dayLabel(from)} – ${dayLabel(to)}`;
}

export const statusWords: Record<LeaveRequest['status'], { label: string; tone: string }> = {
  pending: { label: 'Waiting for approval', tone: 'bg-amber-100 text-amber-900' },
  approved: { label: 'Approved', tone: 'bg-emerald-100 text-emerald-900' },
  declined: { label: 'Not approved', tone: 'bg-red-100 text-red-900' },
  cancelled: { label: 'Cancelled', tone: 'bg-slate-100 text-slate-600' },
};

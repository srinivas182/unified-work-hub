import { useQuery } from '@tanstack/react-query';
import { getJson } from './jobs';

export type StaffStatus = 'starting' | 'onboarding' | 'active' | 'leaving' | 'left';

export interface ChecklistProgress {
  job_id: string;
  reference: string;
  open: boolean;
  done: number;
  total: number;
  overdue: number;
}

export interface StaffRecord {
  id: string;
  company_id: string;
  company: string | null;
  full_name: string;
  job_title: string;
  department: string | null;
  manager: { id: string; name: string | null } | null;
  employment_type: 'permanent' | 'fixed_term' | 'part_time' | 'contractor';
  start_date: string;
  end_date: string | null;
  work_email: string | null;
  work_phone: string | null;
  first_day_note: string | null;
  status: StaffStatus;
  joined: boolean;
  invited: boolean;
  onboarding: ChecklistProgress | null;
  leaving: ChecklistProgress | null;
  can_manage: boolean;
  checklists?: Checklist[];
  managers?: { id: string; name: string }[];
}

export interface Checklist {
  id: string;
  name: string;
  tasks: number;
}

export interface StaffList {
  can_manage: boolean;
  manage_companies: string[];
  checklists: Checklist[];
  managers: { id: string; name: string }[];
  counts: { joining: number; leaving: number; total: number };
  records: StaffRecord[];
}

export type StaffFilter = 'current' | 'joining' | 'leaving' | 'left';

export function useStaff(companyId: string | undefined, filter: StaffFilter, q: string) {
  const params = new URLSearchParams({ filter });
  if (companyId) params.set('company_id', companyId);
  if (q) params.set('q', q);
  return useQuery({
    queryKey: ['staff', companyId, filter, q],
    queryFn: async () => (await getJson<{ data: StaffList }>(`staff?${params.toString()}`)).data,
  });
}

export function useStaffRecord(id: string | undefined) {
  return useQuery({
    queryKey: ['staff-record', id],
    enabled: Boolean(id),
    queryFn: async () => (await getJson<{ data: StaffRecord }>(`staff/${id}`)).data,
  });
}

export const typeWords: Record<StaffRecord['employment_type'], string> = {
  permanent: 'Permanent',
  fixed_term: 'Fixed term',
  part_time: 'Part time',
  contractor: 'Contractor',
};

const day = 86_400_000;

/** "Mon 11 Jan" in South African English. */
export function dayText(iso: string): string {
  const d = new Date(`${iso}T12:00:00`);
  const weekday = d.toLocaleDateString('en-ZA', { weekday: 'short' }).replace(/[,.]/g, '');
  const month = d.toLocaleDateString('en-ZA', { month: 'short' }).replace(/\./g, '');
  return `${weekday} ${d.getDate()} ${month}`;
}

/** Whole days from today to a date (negative when past). */
export function daysUntil(iso: string, today = new Date()): number {
  const t = new Date(today.getFullYear(), today.getMonth(), today.getDate()).getTime();
  return Math.round((new Date(`${iso}T00:00:00`).getTime() - t) / day);
}

/** A plain status line for a record, e.g. "Starts Mon 11 Jan · in 6 days". */
export function statusText(r: StaffRecord, today = new Date()): { label: string; tone: string } {
  switch (r.status) {
    case 'starting': {
      const n = daysUntil(r.start_date, today);
      return {
        label: `Starts ${dayText(r.start_date)} · ${n === 1 ? 'tomorrow' : `in ${n} days`}`,
        tone: 'bg-sky-100 text-sky-900',
      };
    }
    case 'onboarding':
      return {
        label: `Settling in · ${r.onboarding?.done ?? 0} of ${r.onboarding?.total ?? 0} done`,
        tone: 'bg-violet-100 text-violet-900',
      };
    case 'leaving':
      return {
        label: r.end_date ? `Leaving · last day ${dayText(r.end_date)}` : 'Leaving',
        tone: 'bg-amber-100 text-amber-900',
      };
    case 'left':
      return {
        label: r.end_date ? `Left ${dayText(r.end_date)}` : 'Left',
        tone: 'bg-slate-100 text-slate-600',
      };
    default:
      return { label: 'Working here', tone: 'bg-emerald-100 text-emerald-900' };
  }
}

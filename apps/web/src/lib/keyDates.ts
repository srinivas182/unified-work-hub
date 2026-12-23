import { useQuery } from '@tanstack/react-query';
import { getJson } from './jobs';

/** A date that mustn't be missed on a job (Sprint 27A). */
export interface KeyDate {
  id: string;
  job_id: string;
  company_id: string;
  label: string;
  kind: KeyDateKind;
  due_on: string;
  days: number;
  remind_days: number[];
  done: boolean;
  job: {
    id: string;
    reference: string;
    title: string;
    owner: { id: string; name: string | null } | null;
  } | null;
}

export type KeyDateKind = 'sars' | 'prescription' | 'court' | 'filing' | 'other';

export const kindWords: Record<KeyDateKind, { label: string; tone: string }> = {
  sars: { label: 'SARS', tone: 'bg-sky-100 text-sky-900' },
  prescription: { label: 'Prescription', tone: 'bg-rose-100 text-rose-900' },
  court: { label: 'Court', tone: 'bg-violet-100 text-violet-900' },
  filing: { label: 'Filing', tone: 'bg-amber-100 text-amber-900' },
  other: { label: 'Other', tone: 'bg-slate-100 text-slate-700' },
};

export function useJobKeyDates(jobId: string) {
  return useQuery({
    queryKey: ['key-dates', jobId],
    queryFn: async () => (await getJson<{ data: KeyDate[] }>(`jobs/${jobId}/key-dates`)).data,
  });
}

export function useUpcomingKeyDates(params: {
  from: string;
  to: string;
  mine: boolean;
  companyId?: string;
}) {
  const q = new URLSearchParams({
    from: params.from,
    to: params.to,
    mine: params.mine ? '1' : '0',
  });
  if (params.companyId) q.set('company_id', params.companyId);
  return useQuery({
    queryKey: ['key-dates-upcoming', params],
    queryFn: async () =>
      (await getJson<{ data: { dates: KeyDate[]; overdue: number } }>(`key-dates?${q.toString()}`))
        .data,
  });
}

/** "in 3 days", "tomorrow", "today", "2 days ago". */
export function whenWords(days: number): string {
  if (days === 0) return 'today';
  if (days === 1) return 'tomorrow';
  if (days === -1) return 'yesterday';
  return days > 0 ? `in ${days} days` : `${-days} days ago`;
}

export function isoDay(d: Date): string {
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}

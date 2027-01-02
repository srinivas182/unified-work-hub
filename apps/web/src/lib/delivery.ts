import { useQuery } from '@tanstack/react-query';
import { getJson } from './jobs';

/** Deliveries (Sprint 28B, ADR-0071): stops, the dispatch board and proof. */
export interface Stop {
  id: string;
  job_id: string;
  reference: string | null;
  title: string | null;
  kind: 'collect' | 'deliver';
  address: string;
  place: string | null;
  contact_name: string | null;
  contact_phone: string | null;
  window_from: string | null;
  window_to: string | null;
  run_date: string;
  driver_id: string | null;
  driver: string | null;
  sequence: number;
  status: 'pending' | 'arrived' | 'done' | 'failed';
  code: string | null;
  proof: {
    photos: string[];
    signature: string | null;
    signed_by: string | null;
    code_ok: boolean | null;
    note: string | null;
    failed_reason: string | null;
    at: string | null;
    where: { lat: number; lng: number } | null;
  } | null;
}

export interface ProofRules {
  photo: boolean;
  signature: boolean;
  code: boolean;
}

export interface Board {
  date: string;
  rules: ProofRules;
  unassigned: Stop[];
  drivers: { id: string; name: string; stops: Stop[]; done: number }[];
}

export const stopStatus: Record<Stop['status'], { label: string; tone: string }> = {
  pending: { label: 'To do', tone: 'bg-slate-100 text-slate-700' },
  arrived: { label: 'Driver is there', tone: 'bg-sky-100 text-sky-900' },
  done: { label: 'Done', tone: 'bg-emerald-100 text-emerald-900' },
  failed: { label: 'Couldn’t do', tone: 'bg-red-100 text-red-900' },
};

export function useBoard(companyId: string, date: string) {
  return useQuery({
    enabled: companyId !== '',
    queryKey: ['delivery', 'board', companyId, date],
    queryFn: async () =>
      (await getJson<{ data: Board }>(`delivery/board?company_id=${companyId}&date=${date}`)).data,
  });
}

export function useJobStops(jobId: string) {
  return useQuery({
    throwOnError: false, // a small extra: it stays hidden if this fails
    queryKey: ['delivery', 'job', jobId],
    queryFn: async () =>
      (
        await getJson<{
          data: {
            can_dispatch: boolean;
            rules: ProofRules;
            drivers: { id: string; name: string }[];
            suggested: { collect: string | null; deliver: string | null };
            stops: Stop[];
          };
        }>(`jobs/${jobId}/stops`)
      ).data,
  });
}

/** "10:00–12:00" in South African time, or "" when there's no window. */
export function windowWords(s: Pick<Stop, 'window_from' | 'window_to'>): string {
  const t = (iso: string) =>
    new Date(iso).toLocaleTimeString('en-ZA', {
      hour: '2-digit',
      minute: '2-digit',
      hour12: false,
      timeZone: 'Africa/Johannesburg',
    });
  if (s.window_from && s.window_to) return `${t(s.window_from)}–${t(s.window_to)}`;
  if (s.window_from) return `from ${t(s.window_from)}`;
  if (s.window_to) return `by ${t(s.window_to)}`;
  return '';
}

export function todayIso(offsetDays = 0): string {
  const d = new Date(Date.now() + offsetDays * 86_400_000);
  return d.toLocaleDateString('en-CA', { timeZone: 'Africa/Johannesburg' });
}

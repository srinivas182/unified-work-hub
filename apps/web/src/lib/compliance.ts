import { useQuery } from '@tanstack/react-query';
import { getJson } from './jobs';
import { sendForm } from './quotes';

/* Compliance checks and certificates (Sprint 44A, ADR-0124). */

export type Every = 'day' | 'week' | 'month' | 'quarter' | 'year';

export interface Item {
  key: string;
  label: string;
  type: 'yes_no' | 'number' | 'text';
  min?: number | null;
  max?: number | null;
  unit?: string | null;
  photo?: boolean;
}

export interface Checklist {
  id: string;
  company_id: string;
  name: string;
  place: string | null;
  items: Item[];
  every: Every;
  assignee_id: string | null;
  assignee: string | null;
  owner_id: string | null;
  owner: string | null;
  next_due_on: string;
  active: boolean;
  last: { status: 'done' | 'missed'; due_on: string; failed: number } | null;
}

export interface DueCheck extends Checklist {
  late: boolean;
  until: string;
}

export interface LibraryCheck {
  key: string;
  name: string;
  place: string | null;
  every: Every;
  why: string;
  items: Item[];
}

export interface RunRow {
  id: string;
  checklist_id: string;
  checklist: string;
  due_on: string;
  status: 'done' | 'missed';
  failed: number;
  done_by: string | null;
  done_at: string | null;
}

export interface RunDetail extends RunRow {
  jobs: { id: string; reference: string; title: string; open: boolean }[];
  results: {
    key: string;
    label: string;
    type: Item['type'];
    answer: string | number | null;
    unit: string | null;
    ok: boolean;
    note: string | null;
    photo: string | null;
  }[];
}

export interface Certificate {
  id: string;
  company_id: string;
  name: string;
  kind: string;
  kind_label: string;
  reference: string | null;
  issued_by: string | null;
  issued_on: string | null;
  expires_on: string | null;
  days_left: number | null;
  state: 'ok' | 'renew' | 'expired' | 'no_expiry';
  alert_days: number;
  owner_id: string | null;
  owner: string | null;
  job_id: string | null;
  file: { name: string | null; url: string } | null;
}

export interface Overview {
  on_time_pct: number | null;
  missed_30: number;
  due_now: number;
  open_fixes: number;
  certificates_expiring: number;
  certificates_expired: number;
}

export const KINDS: Record<string, string> = {
  electrical_coc: 'Electrical certificate of compliance',
  gas_coc: 'Gas certificate of conformity',
  fire: 'Fire certificate or equipment service',
  health: 'Certificate of acceptability (food premises)',
  liquor: 'Liquor licence',
  business: 'Business licence or trading permit',
  bbbee: 'B-BBEE certificate or affidavit',
  tax: 'SARS tax compliance status',
  coida: 'COIDA letter of good standing',
  insurance: 'Insurance policy',
  professional: 'Professional registration (HPCSA, SACE and others)',
  other: 'Other',
};

export const everyWords: Record<Every, string> = {
  day: 'Every day',
  week: 'Every week',
  month: 'Every month',
  quarter: 'Every 3 months',
  year: 'Every year',
};

const q = (companyId: string) => new URLSearchParams({ company_id: companyId });

export function useOverview(companyId: string) {
  return useQuery({
    queryKey: ['compliance', companyId, 'overview'],
    enabled: companyId !== '',
    retry: false,
    queryFn: async () =>
      (await getJson<{ data: Overview }>(`compliance/overview?${q(companyId)}`)).data,
  });
}

export function useDue(companyId: string) {
  return useQuery({
    queryKey: ['compliance', companyId, 'due'],
    enabled: companyId !== '',
    queryFn: async () =>
      (await getJson<{ data: DueCheck[] }>(`compliance/due?${q(companyId)}`)).data,
  });
}

export function useChecklists(companyId: string, enabled = true) {
  return useQuery({
    queryKey: ['compliance', companyId, 'checklists'],
    enabled: companyId !== '' && enabled,
    queryFn: async () =>
      (await getJson<{ data: Checklist[] }>(`compliance/checklists?${q(companyId)}`)).data,
  });
}

export function useLibrary() {
  return useQuery({
    queryKey: ['compliance', 'library'],
    staleTime: 3_600_000,
    queryFn: async () => (await getJson<{ data: LibraryCheck[] }>('compliance/library')).data,
  });
}

export function useRuns(companyId: string, enabled = true) {
  return useQuery({
    queryKey: ['compliance', companyId, 'runs'],
    enabled: companyId !== '' && enabled,
    queryFn: async () =>
      (await getJson<{ data: RunRow[] }>(`compliance/runs?${q(companyId)}`)).data,
  });
}

export function useRun(id: string | null) {
  return useQuery({
    queryKey: ['compliance', 'run', id],
    enabled: id !== null,
    queryFn: async () => (await getJson<{ data: RunDetail }>(`compliance/runs/${id}`)).data,
  });
}

export function useCertificates(companyId: string, enabled = true) {
  return useQuery({
    queryKey: ['compliance', companyId, 'certificates'],
    enabled: companyId !== '' && enabled,
    queryFn: async () =>
      (await getJson<{ data: Certificate[] }>(`compliance/certificates?${q(companyId)}`)).data,
  });
}

export async function sendPhoto(companyId: string, file: File): Promise<string> {
  const body = new FormData();
  body.append('company_id', companyId);
  body.append('file', file, file.name || 'photo.jpg');
  return (await sendForm<{ data: { photo: string } }>('compliance/photos', body)).data.photo;
}

export async function sendCertificateFile(id: string, file: File): Promise<Certificate> {
  const body = new FormData();
  body.append('file', file, file.name || 'certificate.pdf');
  return (await sendForm<{ data: Certificate }>(`compliance/certificates/${id}/file`, body)).data;
}

/** Whether an answer passes, the way the server decides it. */
export function passes(item: Item, answer: string | number | undefined): boolean | null {
  if (answer === undefined || answer === '') return null;
  if (item.type === 'yes_no') return answer !== 'no';
  if (item.type === 'number') {
    const n = Number(answer);
    if (Number.isNaN(n)) return null;
    return (item.min == null || n >= item.min) && (item.max == null || n <= item.max);
  }
  return true;
}

export function range(item: Item): string {
  const u = item.unit ? ` ${item.unit}` : '';
  if (item.min != null && item.max != null) return `${item.min} to ${item.max}${u}`;
  if (item.min != null) return `at least ${item.min}${u}`;
  if (item.max != null) return `at most ${item.max}${u}`;
  return '';
}

const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
export function day(ymd: string | null): string {
  if (!ymd) return '';
  const [y, m, d] = ymd.split('-').map(Number);
  return `${d} ${MONTHS[(m ?? 1) - 1]} ${y}`;
}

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
  psira: 'PSIRA registration',
  electrical_wireman: 'Electrician’s licence (wireman’s) or PV GreenCard',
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

/* POPIA records (Sprint 44B, ADR-0125). */

export interface PopiaOverview {
  profile: {
    officer_id: string | null;
    officer: string | null;
    deputies: { id: string; name: string }[];
    registered_on: string | null;
    registration_ref: string | null;
    paia_manual_on: string | null;
    paia_manual_url: string | null;
  };
  activities: number;
  requests_open: number;
  requests_late: number;
  breaches_open: number;
  todo: string[];
  portal: string;
}

export interface Activity {
  id: string;
  name: string;
  purpose: string;
  people: string;
  kinds: string[];
  kind_labels: string[];
  special: boolean;
  basis: string;
  basis_label: string;
  shared_with: string | null;
  outside_sa: string | null;
  kept_for: string | null;
  safeguards: string | null;
  owner: string | null;
  reviewed_on: string | null;
}

export interface PopiaRequest {
  id: string;
  kind: string;
  kind_label: string;
  requester: string;
  contact: string | null;
  details: string | null;
  received_on: string;
  due_on: string;
  days_left: number | null;
  extended: boolean;
  extended_reason: string | null;
  can_extend: boolean;
  status: 'open' | 'done' | 'refused';
  outcome: string | null;
  job_id: string | null;
}

export interface Breach {
  id: string;
  found_at: string;
  what_happened: string;
  kind_labels: string[];
  people_affected: number | null;
  contained: string | null;
  regulator_at: string | null;
  regulator_ref: string | null;
  people_told_at: string | null;
  people_told_how: string | null;
  job_id: string | null;
  done: boolean;
  portal: string;
}

export const PERSONAL_KINDS: Record<string, string> = {
  contact: 'Contact details',
  identity: 'ID numbers',
  financial: 'Bank and pay details',
  employment: 'Employment records',
  health: 'Health information',
  children: 'Information about children',
  biometric: 'Fingerprints or photos for access',
  location: 'Location',
  criminal: 'Criminal records',
  beliefs: 'Religion, beliefs or union membership',
  other: 'Other',
};

export const BASES: Record<string, string> = {
  consent: 'They agreed',
  contract: 'Needed for a contract with them',
  legal: 'The law requires it',
  legitimate: 'A legitimate interest of the business',
  vital: 'To protect their life or health',
  public: 'A public duty',
};

export const REQUEST_KINDS: Record<string, string> = {
  access: 'See what we hold',
  correction: 'Correct it',
  deletion: 'Delete it',
  objection: 'Stop using it',
  paia: 'Records under PAIA',
};

export function usePopia(companyId: string, enabled: boolean) {
  return useQuery({
    queryKey: ['compliance', companyId, 'popia'],
    enabled: companyId !== '' && enabled,
    queryFn: async () =>
      (await getJson<{ data: PopiaOverview }>(`compliance/popia?${q(companyId)}`)).data,
  });
}

export function usePopiaRegister(companyId: string) {
  return useQuery({
    queryKey: ['compliance', companyId, 'popia', 'register'],
    enabled: companyId !== '',
    queryFn: async () =>
      (
        await getJson<{
          data: {
            activities: Activity[];
            suggestions: { key: string; name: string; purpose: string; people: string }[];
          };
        }>(`compliance/popia/register?${q(companyId)}`)
      ).data,
  });
}

export function usePopiaRequests(companyId: string) {
  return useQuery({
    queryKey: ['compliance', companyId, 'popia', 'requests'],
    enabled: companyId !== '',
    queryFn: async () =>
      (await getJson<{ data: PopiaRequest[] }>(`compliance/popia/requests?${q(companyId)}`)).data,
  });
}

export function useBreaches(companyId: string) {
  return useQuery({
    queryKey: ['compliance', companyId, 'popia', 'breaches'],
    enabled: companyId !== '',
    queryFn: async () =>
      (await getJson<{ data: Breach[] }>(`compliance/popia/breaches?${q(companyId)}`)).data,
  });
}

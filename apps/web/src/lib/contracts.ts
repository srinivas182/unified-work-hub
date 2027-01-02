import { useQuery } from '@tanstack/react-query';
import { getJson } from './jobs';
import { sendForm } from './quotes';

/* Contracts and renewal alerts (Sprint 43B, ADR-0122). */

export type PartyKind = 'client' | 'supplier' | 'other';
export type Renewal = 'auto' | 'manual' | 'none';
export type ContractState = 'ok' | 'decide' | 'overdue' | 'open' | 'ending' | 'ended';

export interface ContractRow {
  id: string;
  company_id: string;
  title: string;
  party_kind: PartyKind;
  client_id: string | null;
  party_name: string;
  reference: string | null;
  starts_on: string;
  ends_on: string | null;
  notice_days: number;
  alert_days: number;
  decide_by: string | null;
  decide_left: number | null;
  renewal: Renewal;
  renew_months: number;
  value_minor: number | null;
  value_period: 'once' | 'month' | 'year';
  yearly_minor: number | null;
  owner_id: string | null;
  owner: string | null;
  status: 'active' | 'ending' | 'ended';
  job_id: string | null;
  has_file: boolean;
  state: ContractState;
}

export interface ContractDetail extends ContractRow {
  notes: string | null;
  file: { name: string; url: string } | null;
  events: { kind: string; note: string | null; at: string; by: string }[];
  can_manage: boolean;
}

/** The API answers `{ data: [...], summary }` (ContractController::index). */
export interface ContractList {
  data: ContractRow[];
  summary: { active: number; decide_90: number; overdue: number; yearly_minor: number };
}

export function useContracts(companyId: string) {
  return useQuery({
    queryKey: ['contracts', companyId],
    enabled: companyId !== '',
    queryFn: () =>
      getJson<ContractList>(`contracts?${new URLSearchParams({ company_id: companyId })}`),
  });
}

export function useContract(id: string) {
  return useQuery({
    throwOnError: false, // shows its own message when this fails
    queryKey: ['contracts', 'one', id],
    enabled: id !== '',
    queryFn: async () => (await getJson<{ data: ContractDetail }>(`contracts/${id}`)).data,
  });
}

export async function attachFile(id: string, file: File): Promise<ContractDetail> {
  const body = new FormData();
  body.append('file', file, file.name || 'contract.pdf');
  return (await sendForm<{ data: ContractDetail }>(`contracts/${id}/file`, body)).data;
}

const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

/** "31 May 2027" from "2027-05-31", without time-zone surprises. */
export function niceDate(ymd: string | null): string {
  if (!ymd) return '';
  const [y, m, d] = ymd.split('-').map(Number);
  return `${d} ${MONTHS[(m ?? 1) - 1]} ${y}`;
}

export const kindLabel: Record<PartyKind, string> = {
  client: 'Client',
  supplier: 'Supplier',
  other: 'Other',
};

/** How early the owner hears, before the notice date. */
export const ALERT_CHOICES = [14, 30, 60, 90] as const;

export const renewalLabel: Record<Renewal, string> = {
  auto: 'Renews on its own',
  manual: 'We decide each time',
  none: 'Fixed term, then ends',
};

/** The one line that says what needs doing, in plain words. */
export function stateLine(c: ContractRow): { text: string; tone: 'ok' | 'warn' | 'bad' | 'muted' } {
  if (c.state === 'ended') return { text: `Ended ${niceDate(c.ends_on)}`, tone: 'muted' };
  if (c.state === 'ending')
    return { text: `Not renewing, ends ${niceDate(c.ends_on)}`, tone: 'muted' };
  if (c.state === 'open') return { text: 'No end date', tone: 'muted' };
  const left = c.decide_left ?? 0;
  if (c.renewal === 'auto' && c.notice_days === 0)
    return {
      text: `Renews on its own on ${niceDate(c.ends_on)}`,
      tone: c.state === 'ok' ? 'ok' : 'warn',
    };
  if (c.state === 'overdue')
    return {
      text:
        c.renewal === 'auto'
          ? `Notice date passed, renews on its own ${niceDate(c.ends_on)}`
          : `Decide now: notice date was ${niceDate(c.decide_by)}`,
      tone: 'bad',
    };
  const when = left === 0 ? 'today' : left === 1 ? 'tomorrow' : `in ${left} days`;
  if (c.state === 'decide')
    return { text: `Decide by ${niceDate(c.decide_by)} (${when})`, tone: 'warn' };
  return { text: `Decide by ${niceDate(c.decide_by)}`, tone: 'ok' };
}

/** Quick starts so the form fills itself for the contracts most firms have. */
export interface Starter {
  title: string;
  party_kind: PartyKind;
  notice_days: number;
  renewal: Renewal;
  value_period: 'month' | 'year';
}

export const STARTERS: Starter[] = [
  {
    title: 'Office lease',
    party_kind: 'supplier',
    notice_days: 60,
    renewal: 'manual',
    value_period: 'month',
  },
  {
    title: 'Software subscription',
    party_kind: 'supplier',
    notice_days: 30,
    renewal: 'auto',
    value_period: 'year',
  },
  {
    title: 'Client retainer',
    party_kind: 'client',
    notice_days: 30,
    renewal: 'manual',
    value_period: 'month',
  },
  {
    title: 'Insurance policy',
    party_kind: 'supplier',
    notice_days: 30,
    renewal: 'auto',
    value_period: 'month',
  },
];

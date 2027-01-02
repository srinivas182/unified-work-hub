import { useQuery } from '@tanstack/react-query';
import { getJson } from './jobs';

/** Paying suppliers (Sprint R3, ADR-0169). The hub never moves money: people upload a file to their bank. */

export type PayState = 'new' | 'waiting' | 'ready' | 'in_batch' | 'paid';
export type BatchStatus = 'open' | 'sent' | 'paid' | 'cancelled';

export interface PayRow {
  id: string;
  reference: string;
  company_id: string;
  supplier: { id: string | null; name: string };
  invoice_number: string | null;
  invoice_date: string | null;
  due_date: string;
  due_date_given: boolean;
  total_minor: number;
  paid_minor: number;
  owed_minor: number;
  currency: string;
  state: PayState;
  state_words: string;
  overdue: boolean;
  days_late: number;
  due_in_days: number | null;
  on_hold: boolean;
  hold_words: string | null;
  has_bank_details: boolean;
  needs_approval: boolean;
  note: string | null;
  copy_of?: string | null;
  batch: { id: string; number: string; status: BatchStatus } | null;
  paid_on: string | null;
}

export interface BatchSummary {
  id: string;
  number: string;
  company_id: string;
  status: BatchStatus;
  status_words: string;
  invoice_count: number;
  total_minor: number;
  currency: string;
  downloaded: boolean;
  created_at: string;
  sent_at: string | null;
  paid_on: string | null;
  bank_reference: string | null;
}

export interface ToPay {
  company_id: string;
  currency: string;
  totals: {
    owed_minor: number;
    overdue_minor: number;
    overdue_count: number;
    due_week_minor: number;
    due_week_count: number;
    ready_minor: number;
    on_hold_count: number;
  };
  counts: Record<PayState, number>;
  invoices: PayRow[];
  paid: PayRow[];
  batches: BatchSummary[];
  has_approval_rule: boolean;
  can_manage: boolean;
  companies: { id: string; name: string }[];
}

export type Bucket = 'current' | 'days_1_30' | 'days_31_60' | 'days_61_90' | 'days_90_plus';

export interface OwedBySupplier {
  company_id: string;
  as_at: string;
  buckets: Record<Bucket, number>;
  total_minor: number;
  suppliers: {
    supplier_id: string | null;
    name: string;
    total_minor: number;
    buckets: Record<Bucket, number>;
    invoices: number;
    oldest_days_late: number;
  }[];
}

export interface BatchDetail extends BatchSummary {
  invoices: {
    invoice_id: string;
    supplier: { id: string; name: string };
    invoice_number: string | null;
    due_date: string | null;
    amount_minor: number;
    paid: boolean;
    bank: { bank: string; account_ending: string } | null;
    problem: string | null;
  }[];
  problems: string[];
  created_by: string | null;
  sent_by: string | null;
  paid_by: string | null;
  can_manage: boolean;
  can_download: boolean;
  can_change: boolean;
  can_send: boolean;
  can_mark_paid: boolean;
  file_columns: string[];
}

export interface SupplierBalance {
  owed_minor: number;
  overdue_minor: number;
  invoices: number;
  currency: string;
  companies: { company_id: string; company: string; owed_minor: number; overdue_minor: number }[];
}

export const bucketWords: Record<Bucket, string> = {
  current: 'Not due yet',
  days_1_30: '1–30 days late',
  days_31_60: '31–60 days late',
  days_61_90: '61–90 days late',
  days_90_plus: 'Over 90 days late',
};

/** Colours for the state chips (always with words). */
export const payTone: Record<string, string> = {
  new: 'bg-slate-100 text-slate-700',
  waiting: 'bg-amber-100 text-amber-900',
  ready: 'bg-emerald-100 text-emerald-800',
  in_batch: 'bg-sky-100 text-sky-800',
  paid: 'bg-emerald-100 text-emerald-800',
  open: 'bg-slate-100 text-slate-700',
  sent: 'bg-sky-100 text-sky-800',
  cancelled: 'bg-slate-100 text-slate-500',
};

/** "Due today", "Due in 3 days", "12 days late". */
export function dueWords(
  r: Pick<PayRow, 'overdue' | 'days_late' | 'due_in_days' | 'state'>,
): string {
  if (r.state === 'paid') return 'Paid';
  if (r.overdue) return r.days_late === 1 ? '1 day late' : `${r.days_late} days late`;
  if (r.due_in_days === 0) return 'Due today';
  if (r.due_in_days === 1) return 'Due tomorrow';
  return `Due in ${r.due_in_days ?? 0} days`;
}

export function shortDate(iso: string | null): string {
  if (!iso) return '';
  return new Date(`${iso}T12:00:00`).toLocaleDateString('en-ZA', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
  });
}

/** Today in the person's own time, as yyyy-mm-dd. */
export function today(): string {
  const d = new Date();
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}

export function useToPay(companyId: string | undefined, showPaid: boolean, enabled = true) {
  const query = new URLSearchParams();
  if (companyId) query.set('company_id', companyId);
  if (showPaid) query.set('show', 'paid');
  return useQuery({
    throwOnError: false, // shows its own message when this fails
    queryKey: ['purchasing', 'to-pay', companyId ?? null, showPaid],
    queryFn: () => getJson<{ data: ToPay }>(`purchasing/to-pay?${query.toString()}`),
    select: (r) => r.data,
    enabled,
  });
}

export function useOwedBySupplier(companyId: string | undefined, enabled: boolean) {
  return useQuery({
    queryKey: ['purchasing', 'to-pay', 'suppliers', companyId ?? null],
    queryFn: () =>
      getJson<{ data: OwedBySupplier }>(
        `purchasing/to-pay/suppliers${companyId ? `?company_id=${companyId}` : ''}`,
      ),
    select: (r) => r.data,
    enabled,
  });
}

export function usePaymentBatch(id: string | undefined) {
  return useQuery({
    throwOnError: false, // shows its own message when this fails
    queryKey: ['purchasing', 'batch', id],
    queryFn: () => getJson<{ data: BatchDetail }>(`purchasing/payment-batches/${id}`),
    select: (r) => r.data,
    enabled: Boolean(id),
  });
}

/**
 * Downloads the bank file. Fetched first so a problem (say, bank details that changed) shows as
 * words on the page instead of a broken download.
 */
export async function downloadBankFile(batchId: string): Promise<void> {
  const origin: string = import.meta.env.VITE_API_URL ?? globalThis.location?.origin ?? '';
  const response = await fetch(
    `${origin}/api/v1/purchasing/payment-batches/${batchId}/bank-file.csv`,
    { credentials: 'include', headers: { Accept: 'text/csv, application/problem+json' } },
  );
  if (!response.ok) throw await response.json().catch(() => ({ status: response.status }));
  const blob = await response.blob();
  const name =
    /filename="([^"]+)"/.exec(response.headers.get('Content-Disposition') ?? '')?.[1] ??
    'Bank payments.csv';
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = url;
  a.download = name;
  document.body.append(a);
  a.click();
  a.remove();
  URL.revokeObjectURL(url);
}

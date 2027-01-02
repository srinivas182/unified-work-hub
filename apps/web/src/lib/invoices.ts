import { useQuery } from '@tanstack/react-query';
import { getJson } from './jobs';
import type { BillTo, CompanyBilling, QuoteLine, Totals } from './quotes';

export type InvoiceKind = 'invoice' | 'credit_note';

export interface Invoice {
  id: string;
  company_id: string;
  kind: InvoiceKind;
  number: string | null;
  status: 'draft' | 'issued';
  client_id: string | null;
  client_name: string | null;
  deal_id: string | null;
  quote_id: string | null;
  quote_number: string | null;
  bill_to: BillTo;
  title: string | null;
  issued_on: string;
  due_on: string | null;
  prices_include_vat: boolean;
  vat_registered: boolean;
  currency: string;
  notes: string | null;
  terms: string | null;
  credit_reason: string | null;
  /** Batch C (ADR-0171): a deposit on a quote, one made by a repeat, and the repeat set up from this one. */
  is_deposit?: boolean;
  recurring_id?: string | null;
  repeat?: { id: string; frequency: string; status: string; next_on: string | null } | null;
  credited_invoice: { id: string; number: string | null; total_minor: number } | null;
  credit_notes: { id: string; number: string | null; status: string; total_minor: number }[];
  credited_minor: number;
  balance_minor: number;
  paid_minor: number;
  overpaid_minor?: number;
  to_check?: {
    provider: string;
    asked_minor: number;
    reference: string | null;
    at: string | null;
  }[];
  payments: {
    id: string;
    amount_minor: number;
    method: string;
    reference: string | null;
    received_on: string;
    online: boolean;
    note: string | null;
  }[];
  reminders: { channel: string; sent_at: string; by_hand: boolean }[];
  next_reminder_at: string | null;
  full_tax_invoice: boolean;
  lines: (Omit<QuoteLine, 'key'> & {
    id: string;
    net_minor: number;
    vat_minor: number;
    total_minor: number;
    /** On a "Less deposit paid" line: the deposit invoice it takes off. */
    deposit_invoice_id?: string | null;
  })[];
  totals: Totals;
  lock_version: number;
  issued_at: string | null;
  updated_at: string | null;
  company: CompanyBilling;
  can_manage: boolean;
}

export interface InvoiceRow {
  id: string;
  kind: InvoiceKind;
  number: string | null;
  status: 'draft' | 'issued';
  title: string | null;
  bill_to_name: string | null;
  client_id: string | null;
  issued_on: string;
  due_on: string | null;
  total_minor: number;
  credited_minor: number;
  paid_minor?: number;
  overdue: boolean;
  is_deposit?: boolean;
  recurring_id?: string | null;
}

export interface VatSummary {
  from: string;
  to: string;
  by_code: { vat_code: string; net_minor: number; vat_minor: number }[];
  totals: { net_minor: number; vat_minor: number; total_minor: number };
  documents: {
    id: string;
    kind: InvoiceKind;
    number: string;
    issued_on: string;
    client: string | null;
    client_vat_number: string | null;
    net_minor: number;
    vat_minor: number;
    total_minor: number;
  }[];
  /** VAT paid on confirmed supplier invoices (Sprint 23C). */
  input?: {
    totals: { net_minor: number; vat_minor: number; total_minor: number };
    documents: {
      id: string;
      supplier: string | null;
      supplier_vat_number: string | null;
      invoice_number: string | null;
      invoice_date: string;
      net_minor: number;
      vat_minor: number;
      total_minor: number;
    }[];
  };
  vat_to_pay_minor?: number;
}

export function useInvoices(companyId: string | undefined, q: string) {
  return useQuery({
    queryKey: ['invoices', companyId, q],
    queryFn: async () =>
      (
        await getJson<{ data: { invoices: InvoiceRow[]; can_manage: boolean } }>(
          `billing/invoices?company_id=${companyId}${q.trim() ? `&q=${encodeURIComponent(q.trim())}` : ''}`,
        )
      ).data,
    enabled: Boolean(companyId),
  });
}

export function useInvoice(id: string | undefined) {
  return useQuery({
    queryKey: ['invoice', id],
    queryFn: async () => (await getJson<{ data: Invoice }>(`billing/invoices/${id}`)).data,
    enabled: Boolean(id),
    staleTime: Infinity,
  });
}

export function useVatSummary(companyId: string | undefined, from: string, to: string) {
  return useQuery({
    queryKey: ['vat-summary', companyId, from, to],
    queryFn: async () =>
      (
        await getJson<{ data: VatSummary }>(
          `billing/vat-summary?company_id=${companyId}&from=${from}&to=${to}`,
        )
      ).data,
    enabled: Boolean(companyId && from && to),
  });
}

/** What an invoice row is called in lists and chips. */
export function invoiceLabel(
  r: Pick<InvoiceRow, 'kind' | 'status' | 'overdue' | 'total_minor' | 'credited_minor'> & {
    paid_minor?: number;
  },
): string {
  if (r.status === 'draft') return 'Draft';
  if (r.kind === 'credit_note') return 'Credit note';
  const paid = r.paid_minor ?? 0;
  if (r.credited_minor >= r.total_minor && r.total_minor > 0) return 'Credited';
  if (paid > 0 && paid + r.credited_minor >= r.total_minor) return 'Paid';
  if (r.overdue) return 'Overdue';
  if (paid > 0) return 'Part paid';
  return r.credited_minor > 0 ? 'Partly credited' : 'Issued';
}

export const invoiceTone: Record<string, string> = {
  Draft: 'bg-slate-100 text-slate-700',
  Issued: 'bg-indigo-100 text-indigo-800',
  Overdue: 'bg-rose-100 text-rose-800',
  Credited: 'bg-slate-200 text-slate-600',
  'Partly credited': 'bg-amber-100 text-amber-800',
  'Credit note': 'bg-sky-100 text-sky-800',
  Paid: 'bg-emerald-100 text-emerald-800',
  'Part paid': 'bg-teal-100 text-teal-800',
};

export type Bucket = 'not_due' | 'days_1_30' | 'days_31_60' | 'days_61_90' | 'days_90_plus';

export const bucketNames: Record<Bucket, string> = {
  not_due: 'Not due yet',
  days_1_30: '1–30 days late',
  days_31_60: '31–60 days late',
  days_61_90: '61–90 days late',
  days_90_plus: 'Over 90 days late',
};

export interface Receivables {
  buckets: Record<Bucket, number>;
  total_minor: number;
  clients: {
    key: string;
    client_id: string | null;
    name: string;
    owed_minor: number;
    late_minor: number;
    invoices: number;
    oldest_days_late: number;
  }[];
  invoices: {
    id: string;
    number: string;
    client_key: string;
    client: string;
    due_on: string | null;
    days_late: number;
    bucket: Bucket;
    owed_minor: number;
    total_minor: number;
    last_reminder_at: string | null;
    can_remind: boolean;
  }[];
  can_manage: boolean;
}

export function useReceivables(companyId: string | undefined) {
  return useQuery({
    queryKey: ['receivables', companyId],
    queryFn: async () =>
      (await getJson<{ data: Receivables }>(`billing/receivables?company_id=${companyId}`)).data,
    enabled: Boolean(companyId),
  });
}

export interface PublicInvoice {
  number: string;
  title: string | null;
  issued_on: string;
  due_on: string | null;
  overdue: boolean;
  company: {
    name: string;
    logo_url: string | null;
    color: string;
    address: string | null;
    vat_number: string | null;
    email: string | null;
    phone: string | null;
  };
  bill_to: BillTo;
  vat_registered: boolean;
  vat_rate_bp: number;
  prices_include_vat: boolean;
  lines: (QuoteLine & { id: string; net_minor: number; vat_minor: number; total_minor: number })[];
  totals: { subtotal_minor: number; vat_minor: number; total_minor: number };
  owed_minor: number;
  paid_minor: number;
  overpaid_minor?: number;
  part_payments?: { min_minor: number } | null;
  pay_with: string[];
  bank_details: string | null;
  reference: string;
  notes: string | null;
  terms: string | null;
  attempt?: string | null;
}

export const methodNames: Record<string, string> = {
  stripe: 'card (Stripe)',
  paystack: 'Paystack',
  payfast: 'Payfast',
  yoco: 'card (Yoco)',
  ozow: 'instant EFT (Ozow)',
  peach: 'Peach Payments',
  ikhokha: 'iKhokha',
  netcash: 'Netcash',
  paypal: 'PayPal',
  eft: 'EFT',
  cash: 'Cash',
  card: 'Card',
  other: 'Other',
};

/** The document's heading: SARS wants "Tax invoice" from VAT vendors. */
export function documentTitle(kind: InvoiceKind, vatRegistered: boolean): string {
  if (kind === 'credit_note') return 'CREDIT NOTE';
  return vatRegistered ? 'TAX INVOICE' : 'INVOICE';
}

/** The last two whole months, the usual SA VAT period, as ISO dates. */
export function lastTwoMonths(today = new Date()): { from: string; to: string } {
  const start = new Date(Date.UTC(today.getFullYear(), today.getMonth() - 2, 1));
  const end = new Date(Date.UTC(today.getFullYear(), today.getMonth(), 0));
  return { from: start.toISOString().slice(0, 10), to: end.toISOString().slice(0, 10) };
}

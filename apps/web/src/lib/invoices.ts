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
  credited_invoice: { id: string; number: string | null; total_minor: number } | null;
  credit_notes: { id: string; number: string | null; status: string; total_minor: number }[];
  credited_minor: number;
  balance_minor: number;
  full_tax_invoice: boolean;
  lines: (Omit<QuoteLine, 'key'> & {
    id: string;
    net_minor: number;
    vat_minor: number;
    total_minor: number;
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
  overdue: boolean;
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
  r: Pick<InvoiceRow, 'kind' | 'status' | 'overdue' | 'total_minor' | 'credited_minor'>,
): string {
  if (r.status === 'draft') return 'Draft';
  if (r.kind === 'credit_note') return 'Credit note';
  if (r.credited_minor >= r.total_minor && r.total_minor > 0) return 'Credited';
  if (r.overdue) return 'Overdue';
  return r.credited_minor > 0 ? 'Partly credited' : 'Issued';
}

export const invoiceTone: Record<string, string> = {
  Draft: 'bg-slate-100 text-slate-700',
  Issued: 'bg-indigo-100 text-indigo-800',
  Overdue: 'bg-rose-100 text-rose-800',
  Credited: 'bg-slate-200 text-slate-600',
  'Partly credited': 'bg-amber-100 text-amber-800',
  'Credit note': 'bg-sky-100 text-sky-800',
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

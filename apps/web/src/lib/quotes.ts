import { useQuery } from '@tanstack/react-query';
import { sendConfirming } from './confirmItIsYou';
import { apiOrigin } from './api';
import { currentViewAs } from './viewAs';
import { getJson } from './jobs';

export type VatCode = 'standard' | 'zero' | 'exempt';

export interface CompanyBilling {
  company_id: string;
  company_name: string;
  logo_url: string | null;
  color: string;
  legal_name: string | null;
  registration_number: string | null;
  vat_registered: boolean | null;
  vat_number: string | null;
  vat_rate_bp: number;
  address: string | null;
  email: string | null;
  phone: string | null;
  quote_prefix: string;
  quote_valid_days: number;
  quote_terms: string | null;
  prices_include_vat: boolean;
  quote_approval_from_minor: number | null;
  invoice_prefix: string;
  credit_prefix: string;
  invoice_due_days: number;
  invoice_terms: string | null;
  bank_details: string | null;
  reminders_on: boolean;
  reminder_days: number[];
  part_payments_on?: boolean;
  part_payment_min_minor?: number;
  can_change: boolean;
}

export type QuoteStatus =
  'draft' | 'awaiting_approval' | 'approved' | 'sent' | 'accepted' | 'declined';

export interface QuoteEvent {
  kind: string;
  at: string;
  detail: Record<string, unknown>;
  by: string | null;
}

export interface BillTo {
  name: string | null;
  email: string | null;
  phone: string | null;
  address: string | null;
  vat_number: string | null;
  /** Their order number or reference (Sprint 32D: e-invoices route on it). */
  reference?: string | null;
}

export interface QuoteLine {
  /** Local key for React; the server gives new ids on each save. */
  key: string;
  kind: 'item' | 'heading';
  description: string;
  item_id: string | null;
  quantity_milli: number;
  unit: string | null;
  unit_price_minor: number;
  discount_bp: number;
  vat_code: VatCode | 'none';
  needs_price?: boolean;
  /** The client may leave it out; it counts only once chosen. */
  optional?: boolean;
  selected?: boolean;
}

export interface Quote {
  id: string;
  company_id: string;
  number: string;
  status: QuoteStatus;
  client_id: string | null;
  client_name: string | null;
  deal_id: string | null;
  bill_to: BillTo;
  title: string | null;
  issued_on: string;
  valid_until: string | null;
  prices_include_vat: boolean;
  vat_registered: boolean;
  currency: string;
  notes: string | null;
  terms: string | null;
  lines: (Omit<QuoteLine, 'key'> & {
    id: string;
    net_minor: number;
    vat_minor: number;
    total_minor: number;
  })[];
  totals: Totals;
  lock_version: number;
  updated_at: string | null;
  expired: boolean;
  needs_approval: boolean;
  sent_at: string | null;
  sent_via: string | null;
  viewed_at: string | null;
  answered_at: string | null;
  answered_by: string | null;
  answered_via: string | null;
  decline_reason: string | null;
  signed: boolean;
  invoice_id?: string | null;
  /** Deposits asked for on the quote, and what's left to invoice (ADR-0171). */
  deposits?: {
    id: string;
    number: string | null;
    status: 'draft' | 'issued';
    total_minor: number;
    credited_minor: number;
    paid_minor: number;
  }[];
  left_to_invoice_minor?: number;
  events: QuoteEvent[];
  /** Questions and answers with the client (Sprint 23C). */
  messages?: { from: 'staff' | 'client'; author: string; body: string; at: string }[];
  company: CompanyBilling;
  can_manage: boolean;
}

export interface QuoteRow {
  id: string;
  number: string;
  status: QuoteStatus;
  expired: boolean;
  title: string | null;
  client_id: string | null;
  client_name: string | null;
  bill_to_name: string | null;
  total_minor: number;
  currency: string;
  issued_on: string;
  valid_until: string | null;
  updated_at: string | null;
}

export interface SavedItem {
  id: string;
  company_id: string;
  name: string;
  unit: string | null;
  unit_price_minor: number;
  vat_code: VatCode;
  archived: boolean;
  used_count: number;
}

export interface Totals {
  subtotal_minor: number;
  vat_minor: number;
  total_minor: number;
  by_code: { vat_code: string; net_minor: number; vat_minor: number }[];
}

export function useQuotes(companyId: string | undefined, q: string) {
  return useQuery({
    queryKey: ['quotes', companyId, q],
    queryFn: async () =>
      (
        await getJson<{ data: { quotes: QuoteRow[]; can_manage: boolean } }>(
          `billing/quotes?company_id=${companyId}${q.trim() ? `&q=${encodeURIComponent(q.trim())}` : ''}`,
        )
      ).data,
    enabled: Boolean(companyId),
  });
}

export function useQuote(id: string | undefined) {
  return useQuery({
    queryKey: ['quote', id],
    queryFn: async () => (await getJson<{ data: Quote }>(`billing/quotes/${id}`)).data,
    enabled: Boolean(id),
    staleTime: Infinity,
  });
}

export function useBillingSettings(companyId: string | undefined) {
  return useQuery({
    queryKey: ['billing-settings', companyId],
    queryFn: async () =>
      (await getJson<{ data: CompanyBilling }>(`billing/settings?company_id=${companyId}`)).data,
    enabled: Boolean(companyId),
  });
}

export async function searchItems(companyId: string, q: string): Promise<SavedItem[]> {
  return (
    await getJson<{ data: SavedItem[] }>(
      `billing/items?company_id=${companyId}&q=${encodeURIComponent(q)}`,
    )
  ).data;
}

function readXsrf(): string {
  const match = (globalThis.document?.cookie ?? '').match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
  return match?.[1] ? decodeURIComponent(match[1]) : '';
}

/**
 * Sends JSON the way the shared API client does (ADR-0014): the session
 * cookie, Laravel's CSRF token as X-XSRF-TOKEN (fetched first if missing),
 * and no changes while seeing the app as someone else. Throws the problem
 * details on failure.
 */
export async function sendJson<T>(
  method: 'POST' | 'PUT' | 'PATCH' | 'DELETE',
  path: string,
  body?: unknown,
): Promise<T> {
  const viewAs = currentViewAs();
  if (viewAs) {
    throw {
      type: 'https://docs.unifiedworkhub.app/problems/viewing-as',
      title: 'Changes are off',
      status: 409,
      detail: `You’re seeing the app as ${viewAs.name}. Stop to make changes.`,
    };
  }
  if (!readXsrf()) {
    await fetch(`${apiOrigin}/sanctum/csrf-cookie`, { credentials: 'include' });
  }
  const response = await sendConfirming(() =>
    fetch(`${apiOrigin}/api/v1/${path}`, {
      method,
      credentials: 'include',
      headers: {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-XSRF-TOKEN': readXsrf(),
      },
      body: body === undefined ? undefined : JSON.stringify(body),
    }),
  );
  if (!response.ok) throw await response.json().catch(() => ({ status: response.status }));
  return (response.status === 204 ? undefined : await response.json()) as T;
}

/** Sends a form with files (photos) the same way as sendJson. */
export async function sendForm<T>(path: string, body: FormData): Promise<T> {
  const viewAs = currentViewAs();
  if (viewAs) {
    throw {
      title: 'Changes are off',
      status: 409,
      detail: `You’re seeing the app as ${viewAs.name}. Stop to make changes.`,
    };
  }
  if (!readXsrf()) {
    await fetch(`${apiOrigin}/sanctum/csrf-cookie`, { credentials: 'include' });
  }
  const response = await sendConfirming(() =>
    fetch(`${apiOrigin}/api/v1/${path}`, {
      method: 'POST',
      credentials: 'include',
      headers: { Accept: 'application/json', 'X-XSRF-TOKEN': readXsrf() },
      body,
    }),
  );
  if (!response.ok) throw await response.json().catch(() => ({ status: response.status }));
  return (await response.json()) as T;
}

/** R 1 899.00: quotes show cents. */
export function money(minor: number): string {
  const sign = minor < 0 ? '-' : '';
  const abs = Math.abs(minor);
  const whole = Math.floor(abs / 100)
    .toString()
    .replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
  return `${sign}R ${whole}.${String(abs % 100).padStart(2, '0')}`;
}

/** "1.5" or "1,5" → 1500 thousandths; nothing sensible → null. */
export function parseQuantity(typed: string): number | null {
  const clean = typed.trim().replace(/\s/g, '').replace(/,/g, '.');
  if (clean === '' || !/^\d*\.?\d{0,3}$/.test(clean)) return null;
  const value = Math.round(Number(clean) * 1000);
  return Number.isFinite(value) ? value : null;
}

export function formatQuantity(milli: number): string {
  return (milli / 1000).toString();
}

function divRound(a: number, b: number): number {
  return Math.floor((2 * a + b) / (2 * b));
}

/**
 * The same sums the server does (Vat.php), so totals move as you type. The
 * server's answer replaces these on every save.
 */
export function workOut(
  line: Pick<
    QuoteLine,
    'kind' | 'quantity_milli' | 'unit_price_minor' | 'discount_bp' | 'vat_code'
  >,
  registered: boolean,
  pricesIncludeVat: boolean,
  standardRateBp = 1500,
): { vat_code: string; net_minor: number; vat_minor: number; total_minor: number } {
  if (line.kind !== 'item') return { vat_code: 'none', net_minor: 0, vat_minor: 0, total_minor: 0 };
  const code = registered ? (line.vat_code === 'none' ? 'standard' : line.vat_code) : 'none';
  const rate = registered && code === 'standard' ? standardRateBp : 0;
  let amount = divRound(line.quantity_milli * line.unit_price_minor, 1000);
  amount -= divRound(amount * line.discount_bp, 10000);
  if (pricesIncludeVat) {
    const vat = divRound(amount * rate, 10000 + rate);
    return { vat_code: code, net_minor: amount - vat, vat_minor: vat, total_minor: amount };
  }
  const vat = divRound(amount * rate, 10000);
  return { vat_code: code, net_minor: amount, vat_minor: vat, total_minor: amount + vat };
}

export function totalsFor(
  lines: QuoteLine[],
  registered: boolean,
  pricesIncludeVat: boolean,
  standardRateBp = 1500,
): Totals {
  const by = new Map<string, { vat_code: string; net_minor: number; vat_minor: number }>();
  let net = 0;
  let vat = 0;
  let total = 0;
  for (const l of lines) {
    if (l.optional && !l.selected) continue;
    const w = workOut(l, registered, pricesIncludeVat, standardRateBp);
    net += w.net_minor;
    vat += w.vat_minor;
    total += w.total_minor;
    if (w.vat_code === 'none' && w.total_minor === 0) continue;
    const row = by.get(w.vat_code) ?? { vat_code: w.vat_code, net_minor: 0, vat_minor: 0 };
    row.net_minor += w.net_minor;
    row.vat_minor += w.vat_minor;
    by.set(w.vat_code, row);
  }
  return { subtotal_minor: net, vat_minor: vat, total_minor: total, by_code: [...by.values()] };
}

let counter = 0;
export function newKey(): string {
  counter += 1;
  return `l${Date.now().toString(36)}${counter}`;
}

export function blankLine(): QuoteLine {
  return {
    key: newKey(),
    kind: 'item',
    description: '',
    item_id: null,
    quantity_milli: 1000,
    unit: null,
    unit_price_minor: 0,
    discount_bp: 0,
    vat_code: 'standard',
  };
}

/** What the editor sends on save: the whole draft. */
export function toSave(
  q: Pick<
    Quote,
    | 'client_id'
    | 'bill_to'
    | 'title'
    | 'issued_on'
    | 'valid_until'
    | 'prices_include_vat'
    | 'notes'
    | 'terms'
  >,
  lines: QuoteLine[],
  lockVersion: number,
) {
  return {
    lock_version: lockVersion,
    client_id: q.client_id,
    bill_to: q.bill_to,
    title: q.title,
    issued_on: q.issued_on,
    valid_until: q.valid_until,
    prices_include_vat: q.prices_include_vat,
    notes: q.notes,
    terms: q.terms,
    lines: lines
      .filter((l) => l.kind === 'heading' || l.description.trim() !== '' || l.unit_price_minor > 0)
      .map((l) => ({
        kind: l.kind,
        description: l.description,
        item_id: l.item_id,
        quantity_milli: l.quantity_milli,
        unit: l.unit,
        unit_price_minor: l.unit_price_minor,
        discount_bp: l.discount_bp,
        vat_code: l.vat_code === 'none' ? 'standard' : l.vat_code,
        optional: l.optional === true,
      })),
  };
}

export const vatLabels: Record<string, string> = {
  standard: '15%',
  zero: '0%',
  exempt: 'Exempt',
  none: 'No VAT',
};

/** What a status is called, for chips and lists. */
export function statusLabel(status: QuoteStatus, expired = false, viewed = false): string {
  if (expired) return 'Expired';
  if (status === 'sent') return viewed ? 'Opened' : 'Sent';
  return {
    draft: 'Draft',
    awaiting_approval: 'Waiting for approval',
    approved: 'Approved',
    accepted: 'Accepted',
    declined: 'Declined',
  }[status];
}

export const statusTone: Record<string, string> = {
  Draft: 'bg-slate-100 text-slate-700',
  'Waiting for approval': 'bg-amber-100 text-amber-800',
  Approved: 'bg-sky-100 text-sky-800',
  Sent: 'bg-indigo-100 text-indigo-800',
  Opened: 'bg-violet-100 text-violet-800',
  Accepted: 'bg-emerald-100 text-emerald-800',
  Declined: 'bg-rose-100 text-rose-800',
  Expired: 'bg-slate-200 text-slate-600',
};

/** One line in the quote's history, in plain words. */
export function eventWords(e: QuoteEvent): string {
  const to = typeof e.detail.to === 'string' ? ` to ${e.detail.to}` : '';
  const via =
    e.detail.channel === 'whatsapp'
      ? ' on WhatsApp'
      : e.detail.channel === 'email'
        ? ' by email'
        : '';
  const by = e.by ? `${e.by} ` : '';
  switch (e.kind) {
    case 'submitted':
      return `${by}sent it for approval`;
    case 'approved':
      return 'Approved';
    case 'changes_requested':
      return 'Sent back for changes';
    case 'sent':
      return `${by}sent it${via}${to}`;
    case 'link_made':
      return `${by}made a link to share`;
    case 'viewed':
      return `${e.by ?? 'The client'} opened it`;
    case 'accepted':
      return `${e.by ?? 'The client'} accepted it${e.detail.via === 'whatsapp' ? ' on WhatsApp' : ' online'}`;
    case 'declined':
      return `${e.by ?? 'The client'} declined it${typeof e.detail.reason === 'string' && e.detail.reason ? `: “${e.detail.reason}”` : ''}`;
    case 'call_me':
      return `${e.by ?? 'The client'} asked you to call`;
    default:
      return e.kind;
  }
}

export interface PublicQuote {
  messages?: { from: 'staff' | 'client'; author: string; body: string; at: string }[];
  number: string;
  status: QuoteStatus;
  expired: boolean;
  title: string | null;
  issued_on: string;
  valid_until: string | null;
  company: {
    name: string;
    logo_url: string | null;
    color: string;
    address: string | null;
    vat_number: string | null;
    registration_number: string | null;
    email: string | null;
    phone: string | null;
  };
  bill_to: BillTo;
  vat_registered: boolean;
  vat_rate_bp: number;
  prices_include_vat: boolean;
  lines: (QuoteLine & { id: string; net_minor: number; vat_minor: number; total_minor: number })[];
  totals: { subtotal_minor: number; vat_minor: number; total_minor: number };
  notes: string | null;
  terms: string | null;
  answered: { at: string; by: string | null; via: string | null; reason: string | null } | null;
  notice: string;
}

import { useQuery } from '@tanstack/react-query';
import { getJson } from './jobs';
import { newKey, sendForm, workOut, type VatCode } from './quotes';
import type { SupplierBalance } from './payables';

export type RequestStatus =
  'draft' | 'awaiting_approval' | 'approved' | 'declined' | 'ordered' | 'cancelled';
export type OrderStatus = 'draft' | 'sent' | 'part_received' | 'received' | 'closed' | 'cancelled';

export interface PurchasePhoto {
  id: string;
  name: string;
  mime: string;
  size: number;
  url: string;
  shows_inline: boolean;
}

export interface PurchaseLine {
  id: string;
  description: string;
  quantity_milli: number;
  unit: string | null;
  unit_price_minor: number;
  vat_code: string;
  net_minor: number;
  vat_minor: number;
  total_minor: number;
  /** The stock item this line buys (Sprint 40B): its delivery goes into stock. */
  stock_item_id?: string | null;
}

export interface PurchaseTotals {
  subtotal_minor: number;
  vat_minor: number;
  total_minor: number;
}

export interface HistoryItem {
  kind: string;
  at: string;
  by: string | null;
}

export interface JobLink {
  id: string;
  reference: string;
  title: string;
}

export interface PurchaseRequest {
  id: string;
  company_id: string;
  number: string;
  status: RequestStatus;
  title: string;
  reason: string | null;
  needed_by: string | null;
  supplier: { id?: string | null; name: string | null; email: string | null; phone: string | null };
  job: JobLink | null;
  prices_include_vat: boolean;
  vat_registered: boolean;
  lines: PurchaseLine[];
  totals: PurchaseTotals;
  photos: PurchasePhoto[];
  requested_by: { id: string; name: string };
  requested_at: string;
  decided_at: string | null;
  order: { id: string; number: string; status: OrderStatus } | null;
  history: HistoryItem[];
  can_edit: boolean;
  can_cancel: boolean;
  can_order: boolean;
  lock_version: number;
}

export interface RequestRow {
  id: string;
  number: string;
  status: RequestStatus;
  title: string;
  total_minor: number;
  supplier_name: string | null;
  needed_by: string | null;
  requested_by_name: string;
  requested_at: string;
  photo_count: number;
  order_id: string | null;
  order_number: string | null;
}

export interface Supplier {
  name?: string;
  email?: string | null;
  phone?: string | null;
  address?: string | null;
  vat_number?: string | null;
}

export interface Receipt {
  id: string;
  number: string;
  received_on: string;
  note: string | null;
  value_minor: number;
  received_by: string;
  photos: PurchasePhoto[];
  lines: { description: string; quantity_milli: number; problem: string | null }[];
}

export interface PurchaseOrder {
  id: string;
  company_id: string;
  number: string;
  status: OrderStatus;
  title: string | null;
  supplier: Supplier;
  job: JobLink | null;
  deliver_to: string | null;
  expected_on: string | null;
  late: boolean;
  notes: string | null;
  terms: string | null;
  prices_include_vat: boolean;
  vat_registered: boolean;
  lines: (PurchaseLine & { received_milli: number })[];
  totals: PurchaseTotals;
  received_minor: number;
  request: { id: string; number: string; requested_by: string | null } | null;
  receipts: Receipt[];
  sent_at: string | null;
  sent_via: string | null;
  closed_reason: string | null;
  supplier_id?: string | null;
  supplier_answer?: {
    answer: 'accepted' | 'declined';
    at: string | null;
    promised_on: string | null;
    note: string | null;
  } | null;
  messages?: OrderMessage[];
  can_message?: boolean;
  history: HistoryItem[];
  can_edit: boolean;
  can_send: boolean;
  can_receive: boolean;
  can_cancel: boolean;
  can_close: boolean;
  lock_version: number;
}

export interface OrderRow {
  id: string;
  number: string;
  status: OrderStatus;
  title: string | null;
  supplier_name: string | null;
  total_minor: number;
  received_minor: number;
  expected_on: string | null;
  late: boolean;
  sent_at: string | null;
  job_id: string | null;
}

export interface PurchasingSettings {
  request_prefix: string;
  order_prefix: string;
  receipt_prefix: string;
  deliver_to: string | null;
  order_terms: string | null;
  approve_below_minor: number | null;
  can_manage: boolean;
}

export interface PhotoSuggestion {
  title: string | null;
  supplier_name: string | null;
  prices_include_vat: boolean;
  lines: { description: string; quantity_milli: number; unit_price_minor: number | null }[];
}

/** A line being typed: price as the person typed it, worked out as they go. */
export interface DraftLine {
  key: string;
  description: string;
  quantity_milli: number;
  unit_price_minor: number;
  vat_code: VatCode;
  stock_item_id?: string | null;
}

export type RequestShow = 'mine' | 'all' | 'to_order';

export function usePurchaseRequests(companyId: string | undefined, show: RequestShow) {
  return useQuery({
    queryKey: ['purchasing', 'requests', companyId, show],
    enabled: Boolean(companyId),
    queryFn: async () =>
      (
        await getJson<{
          data: {
            requests: RequestRow[];
            to_order_count: number;
            can_see_all: boolean;
            can_order: boolean;
          };
        }>(`purchasing/requests?company_id=${companyId}&show=${show}`)
      ).data,
  });
}

export function usePurchaseRequest(id: string | undefined) {
  return useQuery({
    queryKey: ['purchasing', 'request', id],
    enabled: Boolean(id),
    queryFn: async () =>
      (await getJson<{ data: PurchaseRequest }>(`purchasing/requests/${id}`)).data,
  });
}

export function usePurchaseOrders(companyId: string | undefined, enabled = true) {
  return useQuery({
    queryKey: ['purchasing', 'orders', companyId],
    enabled: Boolean(companyId) && enabled,
    queryFn: async () =>
      (
        await getJson<{ data: { orders: OrderRow[]; can_order: boolean } }>(
          `purchasing/orders?company_id=${companyId}`,
        )
      ).data,
  });
}

export function usePurchaseOrder(id: string | undefined) {
  return useQuery({
    queryKey: ['purchasing', 'order', id],
    enabled: Boolean(id),
    queryFn: async () => (await getJson<{ data: PurchaseOrder }>(`purchasing/orders/${id}`)).data,
  });
}

export function usePurchasingSettings(companyId: string | undefined) {
  return useQuery({
    queryKey: ['purchasing', 'settings', companyId],
    enabled: Boolean(companyId),
    queryFn: async () =>
      (await getJson<{ data: PurchasingSettings }>(`purchasing/settings?company_id=${companyId}`))
        .data,
  });
}

/** Sends a photo from the phone's camera or a file, to attach on save. */
export async function uploadPhoto(
  companyId: string,
  forWhat: 'request' | 'receipt',
  file: File,
): Promise<PurchasePhoto> {
  const body = new FormData();
  body.append('company_id', companyId);
  body.append('for', forWhat);
  body.append('file', file, file.name || 'photo.jpg');
  const result = await sendForm<{ data: PurchasePhoto }>('purchasing/photos', body);
  return result.data;
}

export const requestLabel: Record<RequestStatus, string> = {
  draft: 'Not sent yet',
  awaiting_approval: 'Waiting for approval',
  approved: 'Approved',
  declined: 'Not approved',
  ordered: 'Ordered',
  cancelled: 'Cancelled',
};

export const orderLabel: Record<OrderStatus, string> = {
  draft: 'Draft',
  sent: 'Sent to supplier',
  part_received: 'Part arrived',
  received: 'All arrived',
  closed: 'Closed',
  cancelled: 'Cancelled',
};

export const tone: Record<string, string> = {
  draft: 'bg-slate-100 text-slate-700',
  awaiting_approval: 'bg-amber-100 text-amber-900',
  approved: 'bg-emerald-100 text-emerald-800',
  declined: 'bg-red-100 text-red-800',
  ordered: 'bg-sky-100 text-sky-800',
  cancelled: 'bg-slate-100 text-slate-500',
  sent: 'bg-sky-100 text-sky-800',
  part_received: 'bg-amber-100 text-amber-900',
  received: 'bg-emerald-100 text-emerald-800',
  closed: 'bg-slate-100 text-slate-600',
};

/** Plain words for a history line. */
export function historyWords(kind: string): string {
  return (
    {
      created: 'Started',
      submitted: 'Sent for approval',
      approved: 'Approved',
      approved_automatically: 'Approved straight away (under the limit)',
      declined: 'Not approved',
      approval_cancelled: 'Approval was cancelled',
      ordered: 'Ordered',
      cancelled: 'Cancelled',
      sent: 'Sent to the supplier',
      resent: 'Sent to the supplier again',
      part_received: 'Part of it arrived',
      received: 'Everything arrived',
      closed: 'Closed: the rest isn’t coming',
      supplier_accepted: 'The supplier accepted it',
      supplier_declined: 'The supplier can’t fill it',
    }[kind] ?? kind
  );
}

/** The four steps a request goes through, and how far it got. */
export function requestSteps(
  status: RequestStatus,
  orderStatus: OrderStatus | null,
): { label: string; state: 'done' | 'now' | 'later' | 'stopped' }[] {
  const asked = status !== 'draft';
  const approved = ['approved', 'ordered'].includes(status);
  const ordered = status === 'ordered' && orderStatus !== 'draft';
  const arrived = orderStatus === 'received' || orderStatus === 'closed';
  const stopped = status === 'declined' || status === 'cancelled';
  return [
    { label: 'Asked', state: asked ? 'done' : 'now' },
    {
      label: status === 'declined' ? 'Not approved' : 'Approved',
      state: stopped ? 'stopped' : approved ? 'done' : asked ? 'now' : 'later',
    },
    { label: 'Ordered', state: ordered ? 'done' : approved && !stopped ? 'now' : 'later' },
    {
      label: orderStatus === 'part_received' ? 'Part arrived' : 'Arrived',
      state: arrived ? 'done' : ordered ? 'now' : 'later',
    },
  ];
}

export function draftTotals(lines: DraftLine[], registered: boolean, inclusive: boolean) {
  let net = 0;
  let vat = 0;
  let total = 0;
  for (const l of lines) {
    if (!l.description.trim()) continue;
    const w = workOut({ kind: 'item', discount_bp: 0, ...l }, registered, inclusive);
    net += w.net_minor;
    vat += w.vat_minor;
    total += w.total_minor;
  }
  return { subtotal_minor: net, vat_minor: vat, total_minor: total };
}

/** "R 1 899" in typed rand ("1899", "1 899.50", "1899,5") → cents; nothing sensible → null. */
export function parseRand(typed: string): number | null {
  const clean = typed.replace(/[R\s]/gi, '').replace(/,/g, '.');
  if (clean === '' || !/^\d*\.?\d{0,2}$/.test(clean)) return null;
  return Math.round(Number(clean) * 100);
}

export function randInput(minor: number): string {
  return minor === 0 ? '' : (minor / 100).toFixed(2).replace(/\.00$/, '');
}

export function blankDraftLine(): DraftLine {
  return {
    key: newKey(),
    description: '',
    quantity_milli: 1000,
    unit_price_minor: 0,
    vat_code: 'standard',
  };
}

/** A saved line, back into the editor. */
export function toDraftLine(l: PurchaseLine): DraftLine {
  return {
    key: newKey(),
    description: l.description,
    quantity_milli: l.quantity_milli,
    unit_price_minor: l.unit_price_minor,
    vat_code: (l.vat_code === 'none' ? 'standard' : l.vat_code) as VatCode,
    stock_item_id: l.stock_item_id ?? null,
  };
}

export type DocState = 'valid' | 'expiring' | 'expired' | 'missing';

export interface SupplierRow {
  id: string;
  name: string;
  email: string | null;
  phone: string | null;
  contact_name: string | null;
  vat_number: string | null;
  registration_number: string | null;
  address: string | null;
  bbbee_level: number | null;
  notes: string | null;
  archived: boolean;
  company_ids: string[];
  companies: string[];
  open_orders: number;
  spend_12m_minor: number;
  documents: { bbbee: DocState; tax_clearance: DocState };
  bank_change_pending?: boolean;
}

export interface SupplierDocument {
  id: string;
  kind: string;
  name: string;
  mime: string;
  expires_on: string | null;
  state: DocState;
  from?: 'staff' | 'supplier';
  added_at: string;
  url: string;
}

export interface SupplierDetail extends Omit<
  SupplierRow,
  'companies' | 'documents' | 'open_orders' | 'spend_12m_minor'
> {
  companies: { id: string; name: string }[];
  documents: SupplierDocument[];
  document_status: { bbbee: DocState; tax_clearance: DocState };
  bank?: BankDetails;
  /** What we owe them (Sprint R3), for people who can see it. */
  balance?: SupplierBalance | null;
  orders: {
    id: string;
    number: string;
    company: string;
    status: OrderStatus;
    total_minor: number;
    sent_at: string | null;
    supplier_answer: string | null;
  }[];
  can_manage: boolean;
}

export interface OrderMessage {
  from: 'staff' | 'supplier';
  author: string;
  body: string;
  at: string;
}

export interface PortalHome {
  group: string | null;
  supplier: {
    name: string;
    contact_name: string | null;
    email: string | null;
    phone: string | null;
    address: string | null;
    vat_number: string | null;
    registration_number: string | null;
    bbbee_level: number | null;
  };
  orders: {
    id: string;
    number: string;
    company: string;
    status: OrderStatus;
    total_minor: number;
    sent_at: string | null;
    expected_on: string | null;
    answer: string | null;
    needs_answer: boolean;
  }[];
  documents: SupplierDocument[];
  document_status: { bbbee: DocState; tax_clearance: DocState };
  bank?: BankDetails;
}

export interface PortalOrder {
  id: string;
  number: string;
  company: string;
  status: OrderStatus;
  title: string | null;
  deliver_to: string | null;
  expected_on: string | null;
  terms: string | null;
  notes: string | null;
  prices_include_vat: boolean;
  vat_registered: boolean;
  lines: {
    description: string;
    quantity_milli: number;
    unit: string | null;
    unit_price_minor: number;
    total_minor: number;
    received_milli: number;
  }[];
  totals: PurchaseTotals;
  answer: 'accepted' | 'declined' | null;
  answered_at: string | null;
  promised_on: string | null;
  answer_note: string | null;
  can_answer: boolean;
  messages: OrderMessage[];
  invoices?: {
    reference: string;
    status: InvoiceStatus;
    invoice_number: string | null;
    total_minor: number;
    sent_at: string;
    rejected_reason: string | null;
  }[];
}

export const documentKinds: Record<string, string> = {
  bbbee: 'B-BBEE certificate',
  tax_clearance: 'Tax clearance (SARS)',
  company_registration: 'Company registration',
  bank_letter: 'Bank confirmation letter',
  other: 'Other document',
};

export const docStateWords: Record<DocState, string> = {
  valid: 'Valid',
  expiring: 'Runs out soon',
  expired: 'Expired',
  missing: 'Missing',
};

export const docStateTone: Record<DocState, string> = {
  valid: 'bg-emerald-100 text-emerald-800',
  expiring: 'bg-amber-100 text-amber-900',
  expired: 'bg-red-100 text-red-800',
  missing: 'bg-slate-100 text-slate-600',
};

export function useSuppliers(q: string, enabled = true) {
  return useQuery({
    queryKey: ['purchasing', 'suppliers', q],
    enabled,
    queryFn: async () =>
      (
        await getJson<{ data: { suppliers: SupplierRow[]; can_manage: boolean } }>(
          `purchasing/suppliers?q=${encodeURIComponent(q)}`,
        )
      ).data,
  });
}

export function useSupplier(id: string | undefined) {
  return useQuery({
    queryKey: ['purchasing', 'supplier', id],
    enabled: Boolean(id),
    queryFn: async () =>
      (await getJson<{ data: SupplierDetail }>(`purchasing/suppliers/${id}`)).data,
  });
}

export async function searchSuppliers(
  q: string,
): Promise<{ id: string; name: string; email: string | null; phone: string | null }[]> {
  if (q.trim().length < 2) return [];
  return (
    await getJson<{
      data: { id: string; name: string; email: string | null; phone: string | null }[];
    }>(`purchasing/suppliers/search?q=${encodeURIComponent(q.trim())}`)
  ).data;
}

export type InvoiceStatus = 'reading' | 'to_check' | 'confirmed' | 'rejected';

export interface InvoiceRow {
  id: string;
  reference: string;
  status: InvoiceStatus;
  source: 'email' | 'portal' | 'upload';
  company: string | null;
  company_id: string | null;
  supplier_name: string | null;
  invoice_number: string | null;
  invoice_date: string | null;
  due_date: string | null;
  total_minor: number;
  received_at: string;
  needs_company: boolean;
  has_order: boolean;
}

export interface InvoiceAddress {
  company_id: string | null;
  company: string;
  address: string;
}

export interface SupplierInvoice {
  id: string;
  reference: string;
  status: InvoiceStatus;
  source: 'email' | 'portal' | 'upload';
  company_id: string | null;
  company: string | null;
  routed_by: string | null;
  from: { email: string | null; name: string | null; subject: string | null };
  supplier: { id: string; name: string } | null;
  supplier_name: string | null;
  supplier_vat_number: string | null;
  invoice_number: string | null;
  invoice_date: string | null;
  due_date: string | null;
  order_number_seen: string | null;
  vat_charged: boolean;
  subtotal_minor: number;
  vat_minor: number;
  total_minor: number;
  read_by_ai: string[];
  looks_like_invoice: boolean;
  order: {
    id: string;
    number: string;
    total_minor: number;
    received_minor: number;
    status: OrderStatus;
  } | null;
  order_choices: { id: string; number: string; total_minor: number }[];
  file: { name: string; mime: string; url: string; shows_inline: boolean };
  messages: OrderMessage[];
  companies: { id: string; name: string }[];
  confirmed_at: string | null;
  rejected_reason: string | null;
  checks?: InvoiceCheck[];
  overrides?: { check: string; reason: string; by: string; at: string }[];
  payment_hold?: boolean;
  can_edit: boolean;
  can_write: boolean;
  received_at: string;
  lock_version: number;
}

export const invoiceStatusWords: Record<InvoiceStatus, string> = {
  reading: 'Reading…',
  to_check: 'To check',
  confirmed: 'Confirmed',
  rejected: 'Rejected',
};

export const routedWords: Record<string, string> = {
  order: 'from the order number on it',
  vat_number: 'from the VAT number it’s billed to',
  address: 'from the address it was sent to',
  supplier: 'because only this company buys from them',
  person: 'by a person',
};

export function useSupplierInvoices(enabled = true) {
  return useQuery({
    queryKey: ['purchasing', 'supplier-invoices'],
    enabled,
    queryFn: async () =>
      (
        await getJson<{
          data: {
            invoices: InvoiceRow[];
            counts: Record<string, number>;
            addresses: InvoiceAddress[];
          };
        }>('purchasing/supplier-invoices')
      ).data,
  });
}

export function useSupplierInvoice(id: string | undefined) {
  return useQuery({
    queryKey: ['purchasing', 'supplier-invoice', id],
    enabled: Boolean(id),
    queryFn: async () =>
      (await getJson<{ data: SupplierInvoice }>(`purchasing/supplier-invoices/${id}`)).data,
    refetchInterval: (q) => (q.state.data?.status === 'reading' ? 2000 : false),
  });
}

export interface InvoiceCheck {
  check: string;
  level: 'block' | 'warn' | 'ok' | 'info';
  words: string;
  other?: { id: string; reference: string };
}

export interface BankAccount {
  id?: string;
  status: 'pending' | 'verified' | 'rejected' | 'replaced';
  bank: string;
  account_holder: string;
  account_ending: string;
  branch_code?: string;
  account_type?: string;
  requested_via: 'staff' | 'portal';
  requested_by?: string;
  requested_at: string;
  number_to_phone?: string;
  decided_by?: string;
  decided_at?: string;
  note?: string;
  asked_by_me?: boolean;
}

export interface BankDetails {
  current: BankAccount | null;
  pending: BankAccount | null;
  history: BankAccount[];
}

export const banks = [
  'ABSA',
  'Capitec',
  'Discovery Bank',
  'FNB',
  'Investec',
  'Nedbank',
  'Standard Bank',
  'TymeBank',
  'African Bank',
  'Bidvest Bank',
  'Other',
];

export const checkNames: Record<string, string> = {
  duplicate: 'Same invoice twice',
  same_file: 'Same file twice',
  look_alike: 'Looks like another invoice',
  no_order: 'No purchase order',
  over_order: 'More than was ordered',
  not_received: 'More than has arrived',
  bank_change: 'Bank details not checked',
  matched: 'Matches the order',
};

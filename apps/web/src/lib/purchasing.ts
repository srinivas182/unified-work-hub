import { useQuery } from '@tanstack/react-query';
import { getJson } from './jobs';
import { newKey, sendForm, workOut, type VatCode } from './quotes';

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
  supplier: { name: string | null; email: string | null; phone: string | null };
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
  };
}

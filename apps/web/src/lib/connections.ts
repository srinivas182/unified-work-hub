import { useQuery } from '@tanstack/react-query';
import { getJson } from './jobs';

export type ConnectionStatus = 'requested' | 'active' | 'paused' | 'revoked';

export interface Connection {
  id: string;
  company_id: string;
  company?: string;
  supplier: { id: string; name: string };
  status: ConnectionStatus;
  webhook_url: string | null;
  contact_email: string | null;
  requested_via: 'portal' | 'staff';
  requested_by: string | null;
  key_prefix: string | null;
  /** Portal only: the key and secret are ready to be shown once. */
  key_waiting: boolean;
  last_used_at: string | null;
  failures: number;
  paused_reason: string | null;
  created_at: string;
  decided_at: string | null;
  last_update: { event: string; status: 'pending' | 'delivered' | 'failed'; at: string } | null;
}

export interface Delivery {
  id: string;
  event: string;
  status: 'pending' | 'delivered' | 'failed';
  attempts: number;
  last_code: number | null;
  last_error: string | null;
  created_at: string;
  delivered_at: string | null;
}

export interface PortalConnections {
  connections: Connection[];
  companies: { id: string; name: string }[];
  events: string[];
}

export function useConnections(companyId: string | null | undefined, enabled: boolean) {
  return useQuery({
    queryKey: ['supplier-connections', companyId],
    enabled: Boolean(companyId) && enabled,
    queryFn: async () =>
      (await getJson<{ data: Connection[] }>(`purchasing/connections?company_id=${companyId}`))
        .data,
  });
}

export const connectionWords: Record<ConnectionStatus, { label: string; tone: string }> = {
  requested: { label: 'Waiting for your approval', tone: 'bg-amber-100 text-amber-900' },
  active: { label: 'Connected', tone: 'bg-emerald-100 text-emerald-900' },
  paused: { label: 'Paused', tone: 'bg-slate-200 text-slate-700' },
  revoked: { label: 'Removed', tone: 'bg-slate-100 text-slate-500' },
};

export const eventWords: Record<string, string> = {
  'order.sent': 'New order',
  'order.cancelled': 'Order cancelled',
  'order.received': 'Goods received',
  'order.message': 'Message about an order',
  'invoice.confirmed': 'Invoice accepted',
  'invoice.rejected': 'Invoice not accepted',
  'invoice.message': 'Question about an invoice',
};

export function host(url: string | null): string {
  if (!url) return 'No update address';
  try {
    return new URL(url).host;
  } catch {
    return url;
  }
}

export function ago(iso: string | null): string {
  if (!iso) return 'never';
  const mins = Math.round((Date.now() - Date.parse(iso)) / 60_000);
  if (mins < 1) return 'just now';
  if (mins < 60) return `${mins} min ago`;
  const h = Math.round(mins / 60);
  if (h < 24) return `${h} h ago`;
  return new Date(iso).toLocaleDateString('en-ZA', { day: 'numeric', month: 'short' });
}

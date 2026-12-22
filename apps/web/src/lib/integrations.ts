import { useQuery } from '@tanstack/react-query';
import { getJson } from './jobs';

export type ConnectKind =
  'keys' | 'oauth' | 'imap' | 'forwarding' | 'whatsapp' | 'calendar' | 'soon';

export interface IntegrationField {
  key: string;
  label: string;
  kind: 'text' | 'secret' | 'select';
  public?: boolean;
  required?: boolean;
  help?: string;
  placeholder?: string;
  default?: string;
  advanced?: boolean;
  options?: { value: string; label: string }[];
}

export interface Preset {
  value: string;
  label: string;
  note?: string;
  [field: string]: string | undefined;
}

export interface IntegrationConnection {
  id: string;
  company_id: string | null;
  status: 'connected' | 'needs_attention' | 'paused';
  label: string;
  detail: string | null;
  mode: string | null;
  settings: Record<string, string>;
  last_tested_at: string | null;
}

export interface IntegrationEntry {
  key: string;
  category: string;
  connect: ConnectKind;
  name: string;
  summary: string;
  best_for: string;
  mark: { initials: string; color: string };
  steps?: string[];
  dashboard_url?: string | null;
  fields?: IntegrationField[];
  presets?: Preset[];
  tip?: string;
  soon?: string;
  personal?: boolean;
  available: boolean;
  unavailable_reason?: string | null;
  connections: IntegrationConnection[];
}

export interface IntegrationsPage {
  categories: { key: string; name: string; summary: string }[];
  entries: IntegrationEntry[];
  manage: { group: boolean; companies: string[] };
}

export function useIntegrations() {
  return useQuery({
    queryKey: ['integrations'],
    queryFn: async () => (await getJson<{ data: IntegrationsPage }>('integrations')).data,
    staleTime: 30_000,
  });
}

/** The connection that applies to a company: its own, else the group's. */
export function connectionFor(
  entry: IntegrationEntry,
  companyId: string | null,
): IntegrationConnection | undefined {
  return (
    entry.connections.find((c) => c.company_id === companyId) ??
    entry.connections.find((c) => c.company_id === null)
  );
}

/** Plain words for a connection's state, never colour alone. */
export function stateOf(entry: IntegrationEntry, companyId: string | null) {
  if (entry.connect === 'soon')
    return { tone: 'soon', label: entry.soon ?? 'Coming later' } as const;
  if (!entry.available) return { tone: 'off', label: 'Not switched on yet' } as const;
  const scoped = entry.personal
    ? entry.connections
    : entry.connections.filter((c) => c.company_id === companyId || c.company_id === null);
  if (scoped.some((c) => c.status === 'needs_attention'))
    return { tone: 'warn', label: 'Needs attention' } as const;
  if (scoped.length > 0) {
    return {
      tone: 'ok',
      label: scoped.length > 1 ? `${scoped.length} connected` : 'Connected',
    } as const;
  }
  return { tone: 'none', label: 'Not connected' } as const;
}

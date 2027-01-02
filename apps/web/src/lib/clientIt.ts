import { useQuery } from '@tanstack/react-query';
import { getJson } from './jobs';

/** Client IT (Sprint 28C, ADR-0073): devices, support contracts and maintenance visits. */
export type DeviceKind =
  'laptop' | 'desktop' | 'printer' | 'router' | 'switch' | 'server' | 'phone' | 'cctv' | 'other';

export interface Device {
  id: string;
  company_id: string;
  client_id: string;
  name: string;
  kind: DeviceKind;
  make_model: string | null;
  serial: string | null;
  site: string | null;
  used_by: string | null;
  purchased_on: string | null;
  warranty_ends_on: string | null;
  warranty: 'ok' | 'ending' | 'ended' | 'unknown';
  notes: string | null;
  tickets?: number;
  history?: { id: string; reference: string | null; title: string | null }[];
}

export interface SupportContract {
  id: string;
  company_id: string;
  client_id: string;
  plan: string;
  monthly_minutes: number;
  used_minutes: number;
  respond_minutes: number | null;
  resolve_minutes: number | null;
  after_hours: boolean;
  monthly_fee_minor: number;
  starts_on: string;
  ends_on: string | null;
  visit_every_months: number | null;
  next_visit_on: string | null;
  visit_owner_id: string | null;
  active: boolean;
  over: boolean;
}

export const kinds: { key: DeviceKind; label: string }[] = [
  { key: 'laptop', label: 'Laptop' },
  { key: 'desktop', label: 'Desktop' },
  { key: 'printer', label: 'Printer' },
  { key: 'router', label: 'Router or Wi-Fi' },
  { key: 'switch', label: 'Switch' },
  { key: 'server', label: 'Server' },
  { key: 'phone', label: 'Phone' },
  { key: 'cctv', label: 'CCTV' },
  { key: 'other', label: 'Other' },
];

export const kindLabel = (k: DeviceKind) => kinds.find((x) => x.key === k)?.label ?? 'Other';

/** "1 h 30 min", "45 min", "10 h". */
export function hoursWords(minutes: number): string {
  const h = Math.floor(minutes / 60);
  const m = minutes % 60;
  return h && m ? `${h} h ${m} min` : h ? `${h} h` : `${m} min`;
}

export function useClientIt(clientId: string) {
  return useQuery({
    throwOnError: false, // a small extra: it stays hidden if this fails
    queryKey: ['client-it', clientId],
    retry: false,
    queryFn: async () =>
      (
        await getJson<{
          data: {
            can_devices: string[];
            can_contracts: string[];
            devices: Device[];
            contracts: SupportContract[];
          };
        }>(`clients/${clientId}/it`)
      ).data,
  });
}

export function useJobDevices(jobId: string) {
  return useQuery({
    queryKey: ['job-devices', jobId],
    queryFn: async () =>
      (
        await getJson<{
          data: {
            can_link: boolean;
            has_client: boolean;
            linked: Device[];
            others: { id: string; name: string; kind: DeviceKind }[];
            contract: SupportContract | null;
          };
        }>(`jobs/${jobId}/devices`)
      ).data,
  });
}

/** "1.5" hours → 90 minutes. */
export function toMinutes(hours: string): number {
  const n = Number(hours.replace(',', '.'));
  return Number.isFinite(n) && n > 0 ? Math.round(n * 60) : 0;
}

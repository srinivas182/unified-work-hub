import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { getJson } from './jobs';
import { sendJson } from './quotes';

/* Assets, maintenance and fleet (Sprint 41, ADR-0115 to ADR-0117). */

export type AssetKind = 'equipment' | 'vehicle' | 'tool' | 'it';
export type AssetStatus = 'in_use' | 'in_repair' | 'spare' | 'retired';
export type DueState = 'ok' | 'due' | 'overdue';

export interface PlanState {
  plan_id: string;
  name: string;
  state: DueState;
  due_on: string | null;
  due_meter: number | null;
  left_days: number | null;
  left_meter: number | null;
  /** A vehicle paper (licence disc, roadworthy, insurance) rather than a plan. */
  paper?: boolean;
}

export interface Paper {
  key: 'disc_expires_on' | 'roadworthy_expires_on' | 'insurance_expires_on';
  label: string;
  expires_on: string;
  left_days: number;
  state: DueState;
}

export interface Trip {
  id: string;
  on: string;
  from: string;
  to: string;
  purpose: 'business' | 'private';
  reason: string | null;
  odometer_start: number;
  odometer_end: number;
  km: number;
  job_id: string | null;
  driver: string;
}

export interface Asset {
  id: string;
  company_id: string;
  tag: string;
  name: string;
  kind: AssetKind;
  category: string | null;
  make: string | null;
  model: string | null;
  serial: string | null;
  location: string | null;
  holder_id: string | null;
  holder: string | null;
  status: AssetStatus;
  bought_on: string | null;
  cost_minor: number | null;
  warranty_until: string | null;
  meter_unit: 'km' | 'hours' | null;
  meter_reading: number | null;
  meter_read_at: string | null;
  notes: string | null;
  registration: string | null;
  vin: string | null;
  year: number | null;
  disc_expires_on: string | null;
  roadworthy_expires_on: string | null;
  insurance_expires_on: string | null;
  insurer: string | null;
  maintenance?: DueState;
  next?: PlanState | null;
}

export interface Plan extends PlanState {
  id: string;
  asset_id: string;
  every_months: number | null;
  every_meter: number | null;
  every: string;
  last_done_on: string | null;
  last_done_meter: number | null;
  lead_days: number;
  lead_meter: number | null;
  make_job: boolean;
  owner_id: string | null;
  owner?: string | null;
  checklist: string | null;
  job_id: string | null;
  active: boolean;
  meter_unit: 'km' | 'hours' | null;
}

export interface AssetEvent {
  id: string;
  kind: string;
  on: string;
  meter: number | null;
  cost_minor: number | null;
  job_id: string | null;
  note: string | null;
  by: string;
}

export interface AssetShow extends Asset {
  plans: Plan[];
  events: AssetEvent[];
  papers: Paper[];
  can_manage: boolean;
  can_maintain: boolean;
  can_report: boolean;
}

export interface AssetSummary {
  assets: number;
  value_minor: number;
  due: number;
  overdue: number;
  in_repair: number;
  vans_to_move: number;
}

export function useAssets(
  companyId: string | undefined,
  filters: { q?: string; kind?: AssetKind },
) {
  const params = new URLSearchParams({ company_id: companyId ?? '' });
  if (filters.q) params.set('q', filters.q);
  if (filters.kind) params.set('kind', filters.kind);
  return useQuery({
    queryKey: ['assets', 'list', companyId, filters],
    queryFn: () => getJson<{ data: Asset[]; summary: AssetSummary }>(`assets?${params.toString()}`),
    enabled: !!companyId,
  });
}

export function useAsset(id: string | undefined) {
  return useQuery({
    throwOnError: false, // shows its own message when this fails
    queryKey: ['assets', 'one', id],
    queryFn: () => getJson<{ data: AssetShow }>(`assets/${id}`).then((r) => r.data),
    enabled: !!id,
  });
}

export function useMaintenance(companyId: string | undefined) {
  return useQuery({
    queryKey: ['assets', 'maintenance', companyId],
    queryFn: () =>
      getJson<{
        data: (Plan & { asset: { id: string; tag: string; name: string; kind: AssetKind } })[];
      }>(`assets/maintenance?company_id=${companyId}`).then((r) => r.data),
    enabled: !!companyId,
  });
}

export function useTrips(assetId: string | undefined, from: string, to: string) {
  return useQuery({
    queryKey: ['assets', 'trips', assetId, from, to],
    queryFn: () =>
      getJson<{ data: { trips: Trip[]; business_km: number; private_km: number } }>(
        `assets/${assetId}/trips?from=${from}&to=${to}`,
      ).then((r) => r.data),
    enabled: !!assetId,
  });
}

export function useMoveVans() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (companyId: string) =>
      sendJson<{ data: { moved: number } }>('POST', 'assets/move-delivery-vans', {
        company_id: companyId,
      }).then((r) => r.data),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['assets'] }),
  });
}

export const kindWords: Record<AssetKind, string> = {
  equipment: 'Equipment',
  vehicle: 'Vehicle',
  tool: 'Tool',
  it: 'IT',
};
export const statusWords: Record<AssetStatus, string> = {
  in_use: 'In use',
  in_repair: 'In for repair',
  spare: 'Spare',
  retired: 'Retired',
};

export function meter(n: number, unit: string | null): string {
  return `${n.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ' ')}${unit ? ` ${unit}` : ''}`;
}

/** "Service in 11 days", "Service 3 days late", "Service at 45 000 km (880 to go)". */
export function dueWords(s: PlanState, unit: string | null): string {
  if (s.paper && s.left_days !== null) {
    const d = Math.abs(s.left_days);
    return s.left_days < 0
      ? `${s.name} ran out ${d} ${d === 1 ? 'day' : 'days'} ago`
      : s.left_days === 0
        ? `${s.name} runs out today`
        : `${s.name} runs out in ${d} ${d === 1 ? 'day' : 'days'}`;
  }
  const parts: string[] = [];
  if (s.left_days !== null) {
    parts.push(
      s.left_days < 0
        ? `${-s.left_days} ${s.left_days === -1 ? 'day' : 'days'} late`
        : s.left_days === 0
          ? 'today'
          : `in ${s.left_days} ${s.left_days === 1 ? 'day' : 'days'}`,
    );
  }
  if (s.due_meter !== null) {
    parts.push(
      s.left_meter !== null && s.left_meter <= 0
        ? `${meter(-s.left_meter, unit)} past ${meter(s.due_meter, unit)}`
        : `at ${meter(s.due_meter, unit)}${s.left_meter !== null ? ` (${meter(s.left_meter, null)} to go)` : ''}`,
    );
  }
  return `${s.name} ${parts.join(' or ')}`;
}

export const eventWords: Record<string, string> = {
  service: 'Maintenance done',
  repair: 'Repaired',
  inspection: 'Inspected',
  reading: 'Reading',
  fault: 'Fault reported',
  job_made: 'Job made',
  status: 'Status',
  assigned: 'Handed over',
  note: 'Note',
  trip: 'Trip',
};

/** SA tax years run 1 March to the end of February; 2027 is 1 Mar 2026 to 28 Feb 2027. */
export function taxYearOf(d: Date): number {
  return d.getMonth() >= 2 ? d.getFullYear() + 1 : d.getFullYear();
}

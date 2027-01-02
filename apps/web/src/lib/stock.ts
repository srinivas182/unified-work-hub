import { useQuery } from '@tanstack/react-query';
import { getJson } from './jobs';

/* Stock (Sprint 40, ADR-0112 to ADR-0114). Quantities are thousandths: 2.5 m is 2500. */

export type PlaceKind = 'store' | 'van' | 'site';

export interface StockItem {
  id: string;
  company_id: string;
  sku: string;
  name: string;
  unit: string;
  barcode: string | null;
  category: string | null;
  cost_minor: number;
  sell_price_minor: number | null;
  supplier_id: string | null;
  supplier_name: string | null;
  reorder_level_milli: number | null;
  reorder_to_milli: number | null;
  notes: string | null;
  archived: boolean;
  on_hand_milli: number;
  here_milli: number | null;
  value_minor: number;
  low: boolean;
  low_places: number;
  below_zero: boolean;
}

export interface StockSummary {
  items: number;
  value_minor: number;
  low: number;
  below_zero: number;
}

export interface StockPlaceLevel {
  location_id: string;
  name: string;
  kind: PlaceKind;
  on_hand_milli: number;
  min_milli: number | null;
  max_milli: number | null;
  counted_at: string | null;
  low: boolean;
}

export type MovementKind =
  'received' | 'used' | 'returned' | 'moved_in' | 'moved_out' | 'adjusted' | 'counted';

export interface StockMovement {
  id: string;
  kind: MovementKind;
  location: string;
  quantity_milli: number;
  value_minor: number;
  on_hand_after_milli: number;
  job_id: string | null;
  order_id: string | null;
  reason: string | null;
  by: string;
  at: string;
}

export interface StockItemShow extends StockItem {
  places: StockPlaceLevel[];
  movements: StockMovement[];
  can_manage: boolean;
  can_move: boolean;
}

export interface StockPlace {
  id: string;
  name: string;
  kind: PlaceKind;
  holder_id: string | null;
  holder: string | null;
  archived: boolean;
  receives_deliveries: boolean;
  lines: number;
  value_minor: number;
  low: number;
}

export function useStock(
  companyId: string | undefined,
  filters: { q?: string; location?: string; low?: boolean },
) {
  const params = new URLSearchParams({ company_id: companyId ?? '' });
  if (filters.q) params.set('q', filters.q);
  if (filters.location) params.set('location_id', filters.location);
  if (filters.low) params.set('low', '1');
  return useQuery({
    queryKey: ['stock', 'items', companyId, filters],
    queryFn: () =>
      getJson<{ data: StockItem[]; summary: StockSummary }>(`stock/items?${params.toString()}`),
    enabled: !!companyId,
  });
}

export function useStockItem(id: string | undefined) {
  return useQuery({
    throwOnError: false, // shows its own message when this fails
    queryKey: ['stock', 'item', id],
    queryFn: () => getJson<{ data: StockItemShow }>(`stock/items/${id}`).then((r) => r.data),
    enabled: !!id,
  });
}

export function useStockPlaces(companyId: string | undefined) {
  return useQuery({
    queryKey: ['stock', 'places', companyId],
    queryFn: () =>
      getJson<{ data: StockPlace[] }>(`stock/locations?company_id=${companyId}`).then(
        (r) => r.data,
      ),
    enabled: !!companyId,
  });
}

/** 2500 → "2.5"; 1250000 → "1 250"; −1000 → "-1". */
export function qty(milli: number): string {
  const sign = milli < 0 ? '-' : '';
  const abs = Math.abs(milli);
  const whole = Math.floor(abs / 1000)
    .toString()
    .replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
  const fraction = (abs % 1000).toString().padStart(3, '0').replace(/0+$/, '');
  return `${sign}${whole}${fraction ? `.${fraction}` : ''}`;
}

/** "2.5" or "2,5" → 2500; empty or not a number → null. */
export function toMilli(text: string): number | null {
  const clean = text.trim().replace(/\s/g, '').replace(',', '.');
  if (clean === '' || !/^-?\d*\.?\d{0,3}$/.test(clean)) return null;
  const n = Number(clean);
  return Number.isFinite(n) ? Math.round(n * 1000) : null;
}

/** "R 1 800.00" → 180000. */
export function toMinor(text: string): number | null {
  const clean = text.trim().replace(/[R\s]/gi, '').replace(',', '.');
  if (clean === '' || !/^\d*\.?\d{0,2}$/.test(clean)) return null;
  return Math.round(Number(clean) * 100);
}

export const kindLabel: Record<PlaceKind, string> = { store: 'Store', van: 'Van', site: 'Site' };

export const movementLabel: Record<MovementKind, string> = {
  received: 'Received',
  used: 'Used on a job',
  returned: 'Returned from a job',
  moved_in: 'Moved in',
  moved_out: 'Moved out',
  adjusted: 'Corrected',
  counted: 'Counted',
};

export interface Reorder {
  id: string;
  kind: 'buy' | 'fill';
  state: 'open' | 'requested';
  item_id: string;
  sku: string;
  name: string;
  unit: string;
  place: string | null;
  location_id: string | null;
  on_hand_milli: number;
  suggested_milli: number;
  cost_minor: number;
  supplier_id: string | null;
  supplier: string | null;
  in_store_milli: number;
  request_id: string | null;
  request_number: string | null;
  raised_at: string;
}

export interface ReorderList {
  buy: Reorder[];
  fill: Reorder[];
  requested: Reorder[];
  from_place: { id: string; name: string } | null;
}

export function useReorders(companyId: string | undefined) {
  return useQuery({
    throwOnError: false, // shows its own message when this fails
    queryKey: ['stock', 'reorders', companyId],
    queryFn: () =>
      getJson<{ data: ReorderList }>(`stock/reorders?company_id=${companyId}`).then((r) => r.data),
    enabled: !!companyId,
  });
}

export interface JobPartLine {
  item_id: string;
  name: string;
  sku: string;
  unit: string;
  used_milli: number;
  value_minor: number;
  last_at: string | null;
}

export interface JobPartsData {
  job_id: string;
  company_id: string;
  lines: JobPartLine[];
  total_minor: number;
  my_place: { id: string; name: string; kind: PlaceKind } | null;
  places: { id: string; name: string; kind: PlaceKind }[];
  can_use: boolean;
}

export function useJobParts(jobId: string | undefined, enabled = true) {
  return useQuery({
    throwOnError: false, // a small extra: it stays hidden if this fails
    queryKey: ['stock', 'job', jobId],
    queryFn: () => getJson<{ data: JobPartsData }>(`stock/jobs/${jobId}/parts`).then((r) => r.data),
    enabled: !!jobId && enabled,
    retry: false,
  });
}

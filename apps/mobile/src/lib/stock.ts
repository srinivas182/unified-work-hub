import type { ApiClient } from '@uwh/api-client';

/* Parts on a job from the phone (Sprint 40C, ADR-0114). Quantities are thousandths. */

export interface PartLine {
  item_id: string;
  name: string;
  sku: string;
  unit: string;
  used_milli: number;
  value_minor: number;
}

export interface JobPartsData {
  job_id: string;
  company_id: string;
  lines: PartLine[];
  total_minor: number;
  my_place: { id: string; name: string; kind: string } | null;
  places: { id: string; name: string; kind: string }[];
  can_use: boolean;
}

export interface PlaceItem {
  id: string;
  sku: string;
  name: string;
  unit: string;
  barcode: string | null;
  here_milli: number | null;
}

export async function jobParts(api: ApiClient, jobId: string): Promise<JobPartsData | null> {
  const { data } = await api
    .GET(`/stock/jobs/${jobId}/parts` as never)
    .catch(() => ({ data: undefined }));
  return (data as unknown as { data?: JobPartsData } | undefined)?.data ?? null;
}

/** What's in one place (the van), for picking parts. */
export async function placeItems(
  api: ApiClient,
  companyId: string,
  locationId: string,
): Promise<PlaceItem[]> {
  const { data } = await api
    .GET(`/stock/items?company_id=${companyId}&location_id=${locationId}` as never)
    .catch(() => ({ data: undefined }));
  return (data as unknown as { data?: PlaceItem[] } | undefined)?.data ?? [];
}

/** Finds a part by a scanned barcode or a typed code. */
export function findByCode(items: PlaceItem[], code: string): PlaceItem | undefined {
  const c = code.trim();
  return items.find((i) => i.barcode === c || i.sku.toLowerCase() === c.toLowerCase());
}

/** Matches by name or code as someone types. */
export function search(items: PlaceItem[], text: string, limit = 6): PlaceItem[] {
  const t = text.trim().toLowerCase();
  if (t === '') return [];
  return items
    .filter(
      (i) =>
        i.name.toLowerCase().includes(t) ||
        i.sku.toLowerCase().includes(t) ||
        i.barcode === text.trim(),
    )
    .slice(0, limit);
}

/** 2500 → "2.5"; 1250000 → "1 250". */
export function qty(milli: number): string {
  const sign = milli < 0 ? '-' : '';
  const abs = Math.abs(milli);
  const whole = Math.floor(abs / 1000)
    .toString()
    .replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
  const fraction = (abs % 1000).toString().padStart(3, '0').replace(/0+$/, '');
  return `${sign}${whole}${fraction ? `.${fraction}` : ''}`;
}

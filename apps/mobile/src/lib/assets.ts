import type { ApiClient } from '@uwh/api-client';

/* Equipment and vehicles on the phone (Sprint 41C, ADR-0117). */

export type DueState = 'ok' | 'due' | 'overdue';

export interface Standing {
  name: string;
  state: DueState;
  due_on: string | null;
  due_meter: number | null;
  left_days: number | null;
  left_meter: number | null;
  paper?: boolean;
}

export interface MyAsset {
  id: string;
  tag: string;
  name: string;
  kind: 'equipment' | 'vehicle' | 'tool' | 'it';
  registration: string | null;
  meter_unit: 'km' | 'hours' | null;
  meter_reading: number | null;
  maintenance?: DueState;
  next?: Standing | null;
}

export interface AssetDetail extends MyAsset {
  holder: string | null;
  status: string;
  papers: { key: string; label: string; expires_on: string; left_days: number; state: DueState }[];
  plans: (Standing & { id: string; job_id: string | null })[];
  can_report: boolean;
}

/** 41 200 → "41 200". */
export function km(n: number, unit: string | null = null): string {
  return `${n.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ' ')}${unit ? ` ${unit}` : ''}`;
}

/** "Service in 11 days", "Licence disc runs out in 21 days", "Service at 45 000 km (880 to go)". */
export function standingWords(s: Standing, unit: string | null): string {
  if (s.paper && s.left_days !== null) {
    const d = Math.abs(s.left_days);
    return s.left_days < 0
      ? `${s.name} ran out ${d} ${d === 1 ? 'day' : 'days'} ago`
      : s.left_days === 0
        ? `${s.name} runs out today`
        : `${s.name} runs out in ${d} ${d === 1 ? 'day' : 'days'}`;
  }
  const parts: string[] = [];
  if (s.left_days !== null)
    parts.push(
      s.left_days < 0
        ? `${-s.left_days} ${s.left_days === -1 ? 'day' : 'days'} late`
        : s.left_days === 0
          ? 'today'
          : `in ${s.left_days} ${s.left_days === 1 ? 'day' : 'days'}`,
    );
  if (s.due_meter !== null)
    parts.push(
      s.left_meter !== null && s.left_meter <= 0
        ? `${km(-s.left_meter, unit)} past ${km(s.due_meter, unit)}`
        : `at ${km(s.due_meter, unit)}${s.left_meter !== null ? ` (${km(s.left_meter)} to go)` : ''}`,
    );
  return `${s.name} ${parts.join(' or ')}`;
}

/** Where the next trip starts: the last trip waiting on this phone, else the vehicle's odometer. */
export function startReading(
  odometer: number | null,
  waiting: { odometer_end: number }[],
): number | null {
  return waiting.reduce<number | null>(
    (m, t) => (m === null || t.odometer_end > m ? t.odometer_end : m),
    odometer,
  );
}

/** Digits only, as typed into an odometer field ("44 160" → 44160). */
export function readingOf(text: string): number | null {
  const s = text.replace(/[\s,]/g, '');
  return /^\d{1,9}$/.test(s) ? Number(s) : null;
}

async function get<T>(api: ApiClient, path: string): Promise<T | null> {
  const { data } = await api.GET(path as never).catch(() => ({ data: undefined }));
  return (data as unknown as { data?: T } | undefined)?.data ?? null;
}

export const myAssets = (api: ApiClient) => get<MyAsset[]>(api, '/assets/mine');
export const assetDetail = (api: ApiClient, id: string) => get<AssetDetail>(api, `/assets/${id}`);

/** The asset on a scanned label (its link), or a typed tag or registration. */
export async function findAsset(
  api: ApiClient,
  code: string,
): Promise<{ id: string } | { error: string }> {
  try {
    const { data, error } = await api.GET('/assets/lookup', {
      params: { query: { code } },
    } as never);
    const id = (data as unknown as { data?: { id: string } } | undefined)?.data?.id;
    if (id) return { id };
    return {
      error: (error as { detail?: string } | undefined)?.detail ?? 'Nothing matches that label.',
    };
  } catch {
    return { error: 'No signal. Try again when you’re back online.' };
  }
}

/** A reading (odometer or hour meter), or a fault that makes a repair job. */
export async function report(
  api: ApiClient,
  assetId: string,
  what: { reading: number } | { fault: string },
): Promise<string | null> {
  try {
    const { error } =
      'reading' in what
        ? await api.POST('/assets/{asset}/readings', {
            params: { path: { asset: assetId } },
            body: { reading: what.reading } as never,
          })
        : await api.POST('/assets/{asset}/log', {
            params: { path: { asset: assetId } },
            body: { kind: 'fault', note: what.fault, make_job: true } as never,
          });
    return error ? ((error as { detail?: string }).detail ?? 'That wasn’t saved.') : null;
  } catch {
    return 'No signal. Try again when you’re back online.';
  }
}

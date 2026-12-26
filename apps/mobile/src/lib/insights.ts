import type { ApiClient } from '@uwh/api-client';

/**
 * The numbers at the top of a screen (Sprint 53F, ADR-0146): the same answers the
 * web uses, from `GET insights/{module}` and `GET summary/{subject}/{id}`.
 */
export interface Kpi {
  key: string;
  label: string;
  value: number | null;
  format: 'count' | 'percent' | 'hours' | 'days' | 'rands';
  tone: 'good' | 'warn' | 'bad' | 'neutral';
  hint: string | null;
  link: string | null;
  spark?: number[];
  delta?: number | null;
  target?: number;
}

export interface Insights {
  kpis: Kpi[];
  series: {
    title: string;
    unit: string;
    kind?: 'bars' | 'line';
    points: { key: string; value: number }[];
  } | null;
  breakdown: {
    title: string;
    format?: 'rands';
    kind?: 'bars' | 'segments' | 'funnel' | 'ranked' | 'meters';
    people?: boolean;
    items: { label: string; value: number; tone?: Kpi['tone'] }[];
  } | null;
  timeline?: { title: string; items: { date: string; label: string; tone: Kpi['tone'] }[] } | null;
  heatmap?: { title: string; rows: string[]; cols: string[]; values: number[][] } | null;
}

function grouped(n: number): string {
  const [whole, part] = Math.abs(n).toString().split('.');
  const out = (whole ?? '0').replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
  return `${n < 0 ? '-' : ''}${out}${part ? `,${part}` : ''}`;
}

/** How a number reads on a phone. Money arrives in cents. */
export function formatKpi(value: number | null, format: Kpi['format']): string {
  if (value === null) return '—';
  switch (format) {
    case 'percent':
      return `${value}%`;
    case 'hours':
      return `${grouped(value)} h`;
    case 'days':
      return `${grouped(value)} ${value === 1 ? 'day' : 'days'}`;
    case 'rands':
      return `R ${grouped(Math.round(value / 100))}`;
    default:
      return grouped(value);
  }
}

/** Whole rands on a chart, for example "R 295 270". */
export function formatRands(value: number): string {
  return `R ${grouped(Math.round(value))}`;
}

async function get<T>(api: ApiClient, path: string): Promise<T | null> {
  const result = await api.GET(path as never).catch(() => null);
  if (!result || (result as { error?: unknown }).error) return null;
  return (result.data as unknown as { data?: T } | undefined)?.data ?? null;
}

/** A screen's numbers, or null when the person can't see them (the screen then shows none). */
export function loadInsights(
  api: ApiClient,
  module: string,
  companyId?: string | null,
): Promise<Insights | null> {
  const query = companyId ? `?company_id=${encodeURIComponent(companyId)}` : '';
  return get<Insights>(api, `/insights/${encodeURIComponent(module)}${query}`);
}

/** A record's summary figures, or null when it can't be seen. */
export async function loadSummary(
  api: ApiClient,
  subject: string,
  id: string,
): Promise<Kpi[] | null> {
  const answer = await get<{ figures: Kpi[] }>(
    api,
    `/summary/${encodeURIComponent(subject)}/${encodeURIComponent(id)}`,
  );
  return answer?.figures ?? null;
}

/** Day and short month for a week's Monday, for example "14 Dec". */
export function weekLabel(key: string): string {
  const months = [
    'Jan',
    'Feb',
    'Mar',
    'Apr',
    'May',
    'Jun',
    'Jul',
    'Aug',
    'Sep',
    'Oct',
    'Nov',
    'Dec',
  ];
  const [, m, d] = key.split('-').map(Number);
  return `${d} ${months[(m ?? 1) - 1]}`;
}

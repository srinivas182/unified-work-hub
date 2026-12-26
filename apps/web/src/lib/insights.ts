/**
 * The numbers at the top of a module's main page (Sprint 53A, ADR-0146).
 */
export interface InsightKpi {
  key: string;
  label: string;
  value: number | null;
  format: 'count' | 'percent' | 'hours' | 'days' | 'rands';
  tone: 'good' | 'warn' | 'bad' | 'neutral';
  hint: string | null;
  link: string | null;
}

export interface ModuleInsights {
  kpis: InsightKpi[];
  series: { title: string; unit: string; points: { key: string; value: number }[] } | null;
  breakdown: { title: string; format?: 'rands'; items: { label: string; value: number }[] } | null;
}

const rands = new Intl.NumberFormat('en-ZA', {
  style: 'currency',
  currency: 'ZAR',
  maximumFractionDigits: 0,
});

/** How a number reads on a tile. Money arrives in cents (minor units). */
export function formatKpi(value: number | null, format: InsightKpi['format']): string {
  if (value === null) return '—';
  switch (format) {
    case 'percent':
      return `${value}%`;
    case 'hours':
      return `${value.toLocaleString('en-ZA')} h`;
    case 'days':
      return `${value.toLocaleString('en-ZA')} ${value === 1 ? 'day' : 'days'}`;
    case 'rands':
      return rands.format(value / 100);
    default:
      return value.toLocaleString('en-ZA');
  }
}

/** Whole rands on a chart axis or bar, for example "R 295 270". */
export function formatRands(value: number): string {
  return `R ${Math.round(value).toLocaleString('en-ZA')}`;
}

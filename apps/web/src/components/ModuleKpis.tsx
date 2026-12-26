import { useQuery } from '@tanstack/react-query';
import { ArrowRight, ChevronDown, ChevronUp } from 'lucide-react';
import { useState } from 'react';
import { Link } from 'react-router';
import { BarList, SeriesBars } from './charts';
import { getJson } from '../lib/jobs';
import { formatKpi, formatRands, type InsightKpi, type ModuleInsights } from '../lib/insights';

/**
 * The numbers at the top of a module's main page (Sprint 53A, ADR-0146): a row of
 * tiles, an eight-week trend and a split. One API call, `GET insights/{module}`.
 */
const toneText: Record<InsightKpi['tone'], string> = {
  good: 'text-success',
  warn: 'text-warning',
  bad: 'text-danger',
  neutral: 'text-text',
};
const toneBar: Record<InsightKpi['tone'], string> = {
  good: 'bg-success',
  warn: 'bg-warning',
  bad: 'bg-danger',
  neutral: 'bg-slate-300',
};
const toneWord: Record<InsightKpi['tone'], string> = {
  good: 'looking good',
  warn: 'worth a look',
  bad: 'needs attention',
  neutral: '',
};

function KpiTile({ k }: { k: InsightKpi }) {
  const body = (
    <>
      <span aria-hidden className={`absolute inset-y-3 left-0 w-1 rounded-r ${toneBar[k.tone]}`} />
      <span className={`text-2xl font-bold tabular-nums ${toneText[k.tone]}`}>
        {formatKpi(k.value, k.format)}
      </span>
      <span className="text-sm text-text-muted">
        {k.label}
        {toneWord[k.tone] ? <span className="sr-only">, {toneWord[k.tone]}</span> : null}
      </span>
      {k.hint ? <span className="text-xs text-text-muted">{k.hint}</span> : null}
      {k.link ? (
        <ArrowRight
          aria-hidden
          className="absolute right-3 top-3 h-4 w-4 text-text-muted opacity-0 transition group-hover:opacity-100"
        />
      ) : null}
    </>
  );
  const cls =
    'group relative flex min-w-0 flex-col gap-0.5 rounded-lg border border-border bg-surface py-3 pl-4 pr-3 shadow-sm';
  return k.link ? (
    <Link to={k.link} className={`${cls} hover:border-brand focus-visible:border-brand`}>
      {body}
    </Link>
  ) : (
    <div className={cls}>{body}</div>
  );
}

function weekLabel(key: string): string {
  return new Date(`${key}T00:00:00`).toLocaleDateString('en-ZA', {
    day: 'numeric',
    month: 'short',
  });
}

/** Loading shapes the same size as the real thing, so the page doesn't jump. */
function Skeleton() {
  return (
    <div aria-hidden className="grid grid-cols-2 gap-3 md:grid-cols-4">
      {[0, 1, 2, 3].map((i) => (
        <div
          key={i}
          className="h-[84px] animate-pulse rounded-lg border border-border bg-surface"
        />
      ))}
    </div>
  );
}

export function ModuleKpis({
  module,
  companyId,
  title = 'At a glance',
  load,
  compact = false,
  tiles = true,
}: {
  /** The module key, for example `work` or `inbox`. */
  module: string;
  /** One company, or leave empty for every company the person can see. */
  companyId?: string;
  title?: string;
  /** Where the numbers come from, when not the workspace API (HQ uses its own). */
  load?: () => Promise<ModuleInsights>;
  /** Tiles only, with the trend one click away: for busy working screens like the inbox. */
  compact?: boolean;
  /** Leave the tiles out where the page already has its own number cards: the trend and split only. */
  tiles?: boolean;
}) {
  const storageKey = `uwh.kpis.${module}.open`;
  const [open, setOpen] = useState<boolean>(() => {
    try {
      return globalThis.localStorage?.getItem(storageKey) !== '0';
    } catch {
      return true;
    }
  });
  const q = useQuery({
    queryKey: ['insights', module, companyId ?? 'all'],
    queryFn: load
      ? load
      : () =>
          getJson<{ data: ModuleInsights }>(
            `insights/${module}${companyId ? `?company_id=${encodeURIComponent(companyId)}` : ''}`,
          ).then((r) => r.data),
    staleTime: 60_000,
    retry: false,
  });

  function toggle() {
    const next = !open;
    setOpen(next);
    try {
      globalThis.localStorage?.setItem(storageKey, next ? '1' : '0');
    } catch {
      /* private browsing: remember for this visit only */
    }
  }

  const [trends, setTrends] = useState(!compact);
  // No access, or the module is off: show nothing rather than an error over the page.
  if (q.isError) return null;
  const d = q.data;
  const hasSeries = !!d?.series && d.series.points.some((p) => p.value > 0);
  const hasSplit = !!d?.breakdown && d.breakdown.items.length > 0;
  if (d && !tiles && !hasSeries && !hasSplit) return null;

  return (
    <section aria-label={title} className="flex flex-col gap-3">
      <div className="flex items-center justify-between">
        <h2 className="text-sm font-semibold uppercase tracking-wide text-text-muted">{title}</h2>
        <button
          type="button"
          onClick={toggle}
          aria-expanded={open}
          className="flex items-center gap-1 rounded px-2 py-1 text-sm text-text-muted hover:bg-surface-muted hover:text-text"
        >
          {open ? (tiles ? 'Hide numbers' : 'Hide trends') : tiles ? 'Show numbers' : 'Show trends'}
          {open ? (
            <ChevronUp aria-hidden className="h-4 w-4" />
          ) : (
            <ChevronDown aria-hidden className="h-4 w-4" />
          )}
        </button>
      </div>
      {!open ? null : !d ? (
        <Skeleton />
      ) : (
        <>
          {tiles ? (
            <div
              className={`grid grid-cols-2 gap-3 ${d.kpis.length >= 5 ? 'md:grid-cols-3 xl:grid-cols-5' : 'md:grid-cols-4'}`}
            >
              {d.kpis.map((k) => (
                <KpiTile key={k.key} k={k} />
              ))}
            </div>
          ) : null}
          {compact && (hasSeries || hasSplit) ? (
            <button
              type="button"
              onClick={() => setTrends((t) => !t)}
              aria-expanded={trends}
              className="self-start text-sm font-medium text-brand underline"
            >
              {trends ? 'Hide trends' : 'Show trends'}
            </button>
          ) : null}
          {trends && (hasSeries || hasSplit) ? (
            <div className={`grid gap-3 ${hasSeries && hasSplit ? 'lg:grid-cols-3' : ''}`}>
              {hasSeries && d.series ? (
                <div
                  className={`rounded-lg border border-border bg-surface p-4 shadow-sm ${hasSplit ? 'lg:col-span-2' : ''}`}
                >
                  <SeriesBars
                    points={d.series.points}
                    title={d.series.title}
                    unit={d.series.unit}
                    label={weekLabel}
                    {...(d.series.unit === 'rands' ? { format: formatRands } : {})}
                  />
                </div>
              ) : null}
              {hasSplit && d.breakdown ? (
                <div className="rounded-lg border border-border bg-surface p-4 shadow-sm">
                  <BarList
                    title={d.breakdown.title}
                    unit=""
                    {...(d.breakdown.format === 'rands' ? { format: formatRands } : {})}
                    rows={d.breakdown.items.map((i) => ({
                      key: i.label,
                      label: i.label,
                      value: i.value,
                    }))}
                  />
                </div>
              ) : null}
            </div>
          ) : null}
        </>
      )}
    </section>
  );
}

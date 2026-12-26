import { Dumbbell } from '../../components/viz';
import { useState } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { ArrowDownRight, ArrowRight, ArrowUpRight, Download, Save, Trophy } from 'lucide-react';
import { Button, Card, EmptyState } from '../../components/ui';
import { apiOrigin } from '../../lib/api';
import { useSubmit } from '../../lib/forms';
import { getJson } from '../../lib/jobs';
import { sendJson } from '../../lib/quotes';
import { FormMessage } from '../auth/AuthLayout';

interface Compare {
  key: string;
  label: string;
  unit: string;
  before: number | null;
  now: number | null;
  source: 'measured' | 'answered' | null;
  better: boolean | null;
  change_percent: number | null;
}

interface Point {
  on: string;
  jobs_done_7d?: number;
  late_percent?: number | null;
  inbox_waiting_over_day?: number;
}

interface Result {
  company_id: string;
  company: string;
  go_live_on: string | null;
  latest_on: string | null;
  weeks: number;
  compare: Compare[];
  trend: Point[];
  after: Record<string, number | string | null> | null;
  improved: number;
  compared: number;
}

interface Page {
  data: Result[];
  questions: { key: string; label: string; max: number }[];
}

const fmt = (v: number | null, unit: string) =>
  v === null
    ? '—'
    : `${Number.isInteger(v) ? v : v.toFixed(1)}${unit === '%' ? '%' : ` ${v === 1 ? unit.replace(/^(\w+)s\b/, '$1') : unit}`}`;
const day = (d: string) =>
  new Date(`${d}T12:00:00`).toLocaleDateString('en-ZA', { day: 'numeric', month: 'short' });

/**
 * Settings → Pilot results (Sprint 50, ADR-0143): the starting point beside what was measured
 * and what the owner answers at the end, a weekly trend, and a PDF report to share.
 */
export function PilotResultsPage() {
  const page = useQuery({
    queryKey: ['pilot-results'],
    queryFn: () => getJson<Page>('setup/results'),
  });
  const results = page.data?.data ?? [];
  const [picked, setPicked] = useState<string>();
  const r = results.find((x) => x.company_id === picked) ?? results[0];

  return (
    <div className="mx-auto flex max-w-5xl flex-col gap-4 p-4">
      <header className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="flex items-center gap-2 text-2xl font-semibold">
            <Trophy aria-hidden className="h-6 w-6 text-brand" /> Pilot results
          </h1>
          <p className="text-text-muted">
            How each company works now, compared with how it started.
          </p>
        </div>
        {results.length > 0 ? (
          <a
            href={`${apiOrigin}/api/v1/setup/results/pdf`}
            className="inline-flex min-h-11 items-center gap-2 rounded-md border border-border bg-surface px-4 text-sm font-semibold"
          >
            <Download aria-hidden className="h-4 w-4" /> Download the report (PDF)
          </a>
        ) : null}
      </header>
      {page.isSuccess && results.length === 0 ? (
        <EmptyState
          icon={Trophy}
          title="No results to show"
          message="Company owners and admins see their pilot results here."
        />
      ) : null}
      {results.length > 1 ? (
        <div role="tablist" aria-label="Company" className="flex flex-wrap gap-2">
          {results.map((x) => (
            <button
              key={x.company_id}
              role="tab"
              type="button"
              aria-selected={r?.company_id === x.company_id}
              onClick={() => setPicked(x.company_id)}
              className={`min-h-10 rounded-full border px-4 text-sm font-medium ${r?.company_id === x.company_id ? 'border-brand bg-brand text-white' : 'border-border bg-surface'}`}
            >
              {x.company}
            </button>
          ))}
        </div>
      ) : null}
      {r && page.data ? (
        <CompanyResults key={r.company_id} r={r} questions={page.data.questions} />
      ) : null}
    </div>
  );
}

function CompanyResults({ r, questions }: { r: Result; questions: Page['questions'] }) {
  const queryClient = useQueryClient();
  const form = useSubmit();
  const [values, setValues] = useState<Record<string, number | string | null>>(r.after ?? {});
  const [saved, setSaved] = useState(false);

  async function save() {
    const ok = await form.run(async () => {
      await sendJson('PUT', `setup/results/${r.company_id}/after`, { values });
      return true;
    });
    if (ok) {
      setSaved(true);
      await queryClient.invalidateQueries({ queryKey: ['pilot-results'] });
    }
  }

  // Sprint 53H: the measures that are shares (percent) on one scale, as before-and-now dots.
  const shares = r.compare
    .filter((c) => c.unit === 'percent' && c.before !== null && c.now !== null)
    .map((c) => ({
      label: c.label,
      before: c.before ?? 0,
      after: c.now ?? 0,
      lowerIsBetter: c.better === null ? false : c.better === (c.now ?? 0) < (c.before ?? 0),
    }));
  return (
    <>
      <section
        aria-label="Summary"
        className="flex flex-wrap items-center gap-3 rounded-xl border border-border bg-surface p-4"
      >
        <div className="text-4xl font-bold text-emerald-600 dark:text-emerald-400">
          {r.improved}
          <span className="text-xl text-text-muted"> / {r.compared}</span>
        </div>
        <p className="flex-1 text-sm">
          <span className="font-semibold">
            Better on {r.improved} of {r.compared} measures
          </span>
          <span className="block text-text-muted">
            {r.go_live_on
              ? `Live since ${day(r.go_live_on)} · ${r.weeks} ${r.weeks === 1 ? 'week' : 'weeks'} measured`
              : 'Not measured yet: measure on the Starting point page.'}
          </span>
        </p>
      </section>

      <ul aria-label="Before and now" className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
        {r.compare.map((c) => {
          const Arrow =
            c.better === null
              ? ArrowRight
              : (c.now ?? 0) < (c.before ?? 0)
                ? ArrowDownRight
                : ArrowUpRight;
          const tone =
            c.better === true
              ? 'text-emerald-700 dark:text-emerald-300'
              : c.better === false
                ? 'text-red-700 dark:text-red-300'
                : 'text-text-muted';
          return (
            <li
              key={c.key}
              className="flex flex-col gap-2 rounded-xl border border-border bg-surface p-4 text-sm"
            >
              <span className="font-medium">{c.label}</span>
              <span className="flex items-baseline gap-2">
                <span className="text-text-muted line-through decoration-slate-300">
                  {fmt(c.before, c.unit)}
                </span>
                <ArrowRight aria-hidden className="h-4 w-4 text-text-muted" />
                <span className="text-2xl font-bold">{fmt(c.now, c.unit)}</span>
              </span>
              <span className={`flex items-center gap-1 text-xs font-semibold ${tone}`}>
                <Arrow aria-hidden className="h-3.5 w-3.5" />
                {c.change_percent !== null
                  ? `${c.change_percent > 0 ? '+' : ''}${c.change_percent}%`
                  : 'not compared yet'}
                <span className="font-normal text-text-muted">
                  {c.source === 'answered'
                    ? ' · your answer'
                    : c.source === 'measured'
                      ? ' · measured'
                      : ''}
                </span>
              </span>
            </li>
          );
        })}
      </ul>
      {shares.length > 0 ? (
        <section className="rounded-xl border border-border bg-surface p-4">
          <Dumbbell title="Shares, before and now" rows={shares} format={(v) => `${v}%`} />
        </section>
      ) : null}

      {r.trend.length > 1 ? (
        <div className="grid gap-3 md:grid-cols-2">
          <Trend
            title="Jobs finished a week"
            points={r.trend.map((p) => ({ on: p.on, v: p.jobs_done_7d ?? null }))}
            kind="bars"
          />
          <Trend
            title="Jobs finished late (%)"
            points={r.trend.map((p) => ({ on: p.on, v: p.late_percent ?? null }))}
            kind="line"
            suffix="%"
          />
        </div>
      ) : null}

      <Card title="At the end of the pilot">
        <form
          className="flex flex-col gap-3 text-sm"
          onSubmit={(e) => {
            e.preventDefault();
            void save();
          }}
        >
          <div className="grid gap-3 sm:grid-cols-2">
            {questions.map((q) => (
              <label key={q.key} className="flex flex-col gap-1">
                <span className="font-medium">{q.label}</span>
                <input
                  type="number"
                  min={0}
                  max={q.max}
                  step="any"
                  className="min-h-10 w-32 rounded-md border border-border bg-surface px-2"
                  value={
                    values[q.key] === null || values[q.key] === undefined
                      ? ''
                      : String(values[q.key])
                  }
                  onChange={(e) => {
                    setValues({
                      ...values,
                      [q.key]: e.target.value === '' ? null : Number(e.target.value),
                    });
                    setSaved(false);
                  }}
                />
              </label>
            ))}
          </div>
          <label className="flex flex-col gap-1">
            <span className="font-medium">What changed most?</span>
            <textarea
              rows={3}
              maxLength={500}
              className="rounded-md border border-border bg-surface p-2"
              value={(values.changed as string | null | undefined) ?? ''}
              onChange={(e) => {
                setValues({ ...values, changed: e.target.value });
                setSaved(false);
              }}
            />
          </label>
          <div className="flex items-center gap-3">
            <Button type="submit" loading={form.busy}>
              <Save aria-hidden className="h-4 w-4" /> Save answers
            </Button>
            {saved ? (
              <span role="status" className="text-emerald-700 dark:text-emerald-300">
                Saved
              </span>
            ) : null}
          </div>
          <FormMessage message={form.message} />
        </form>
      </Card>
    </>
  );
}

/** A small weekly chart with one measure (one axis), labelled at the first and last point. */
function Trend({
  title,
  points,
  kind,
  suffix = '',
}: {
  title: string;
  points: { on: string; v: number | null }[];
  kind: 'bars' | 'line';
  suffix?: string;
}) {
  const values = points.map((p) => p.v ?? 0);
  const max = Math.max(...values, 1);
  const w = 320;
  const h = 120;
  const step = w / Math.max(points.length, 1);
  const y = (v: number) => h - (v / max) * (h - 16);
  return (
    <figure className="rounded-xl border border-border bg-surface p-4">
      <figcaption className="mb-2 text-sm font-semibold">{title}</figcaption>
      <svg
        viewBox={`0 0 ${w} ${h + 18}`}
        role="img"
        aria-label={`${title}: ${points.map((p) => `${day(p.on)} ${p.v ?? '—'}${suffix}`).join(', ')}`}
        className="w-full"
      >
        <line x1="0" x2={w} y1={h} y2={h} className="stroke-slate-200 dark:stroke-slate-700" />
        {kind === 'bars' ? (
          points.map((p, i) => (
            <g key={p.on}>
              <rect
                x={i * step + step * 0.25}
                y={y(p.v ?? 0)}
                width={step * 0.5}
                height={h - y(p.v ?? 0)}
                rx="4"
                className="fill-brand"
              >
                <title>{`${day(p.on)}: ${p.v ?? '—'}`}</title>
              </rect>
            </g>
          ))
        ) : (
          <polyline
            fill="none"
            strokeWidth="2"
            className="stroke-brand"
            points={points.map((p, i) => `${i * step + step / 2},${y(p.v ?? 0)}`).join(' ')}
          />
        )}
        {kind === 'line'
          ? points.map((p, i) => (
              <circle
                key={p.on}
                cx={i * step + step / 2}
                cy={y(p.v ?? 0)}
                r="4"
                className="fill-brand stroke-white dark:stroke-slate-900"
                strokeWidth="2"
              >
                <title>{`${day(p.on)}: ${p.v ?? '—'}${suffix}`}</title>
              </circle>
            ))
          : null}
        {[0, points.length - 1].map((i) =>
          points[i] ? (
            <text
              key={i}
              x={i * step + step / 2}
              y={h + 14}
              textAnchor="middle"
              className="fill-slate-500 text-[10px]"
            >
              {day(points[i]!.on)}
            </text>
          ) : null,
        )}
        {[0, points.length - 1].map((i) =>
          points[i] ? (
            <text
              key={`v${i}`}
              x={i * step + step / 2}
              y={y(points[i]!.v ?? 0) - 8}
              textAnchor="middle"
              className="fill-slate-700 text-[11px] font-semibold dark:fill-slate-200"
            >
              {points[i]!.v ?? '—'}
              {suffix}
            </text>
          ) : null,
        )}
      </svg>
    </figure>
  );
}

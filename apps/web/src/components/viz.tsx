import { useState } from 'react';
import { Avatar } from './ui';
import { SLOTS, toneFill, type Tone } from '../lib/vizColours';

/**
 * The right visual for each kind of number (Sprint 53H, ADR-0147). Colour follows meaning:
 * status colours (with words) against a target, fixed categorical slots for named parts,
 * one-hue shades for "how much", and emphasis (the current week) against grey. Every
 * visual also says its values in text, so colour is never the only carrier.
 */

const toneWord: Record<Tone, string> = {
  good: 'on track',
  warn: 'worth a look',
  bad: 'needs attention',
  neutral: '',
};

/** A small trend line for a tile: grey history, the last point in the accent. */
export function Sparkline({ values, label }: { values: number[]; label: string }) {
  if (values.length < 2) return null;
  const w = 96;
  const h = 28;
  const max = Math.max(...values);
  const min = Math.min(...values);
  const span = max - min || 1;
  const x = (i: number) => (i / (values.length - 1)) * (w - 4) + 2;
  const y = (v: number) => h - 3 - ((v - min) / span) * (h - 6);
  const d = values
    .map((v, i) => `${i === 0 ? 'M' : 'L'}${x(i).toFixed(1)},${y(v).toFixed(1)}`)
    .join(' ');
  const last = values[values.length - 1] ?? 0;
  return (
    <svg
      width={w}
      height={h}
      viewBox={`0 0 ${w} ${h}`}
      role="img"
      aria-label={label}
      className="shrink-0"
    >
      <path
        d={d}
        fill="none"
        stroke="var(--uwh-color-text-muted)"
        strokeWidth={1.5}
        strokeLinejoin="round"
        opacity={0.6}
      />
      <circle
        cx={x(values.length - 1)}
        cy={y(last)}
        r={3}
        fill="var(--series-1)"
        stroke="var(--uwh-color-surface)"
        strokeWidth={1.5}
      />
    </svg>
  );
}

/** "▲ 12% vs last week", coloured by whether up is good for this number. */
export function Delta({
  delta,
  upIsGood = true,
}: {
  delta: number | null | undefined;
  upIsGood?: boolean;
}) {
  if (delta === null || delta === undefined) return null;
  if (delta === 0) return <span className="text-xs text-text-muted">Same as last week</span>;
  const up = delta > 0;
  const good = up === upIsGood;
  return (
    <span className={`text-xs font-semibold ${good ? 'text-success' : 'text-danger'}`}>
      <span aria-hidden>{up ? '▲' : '▼'}</span> {Math.abs(delta)}%{' '}
      <span className="font-normal text-text-muted">vs last week</span>
    </span>
  );
}

/** A share against a whole, with an optional target mark. */
export function Meter({
  value,
  target,
  tone,
  label,
}: {
  value: number;
  target?: number;
  tone: Tone;
  label: string;
}) {
  const pct = Math.max(0, Math.min(100, value));
  return (
    <div
      role="meter"
      aria-label={label}
      aria-valuemin={0}
      aria-valuemax={100}
      aria-valuenow={pct}
      aria-valuetext={`${pct}%${target !== undefined ? `, target ${target}%` : ''}${toneWord[tone] ? `, ${toneWord[tone]}` : ''}`}
      className="relative mt-1 h-2 w-full rounded-full bg-border/70"
    >
      <div className="h-2 rounded-full" style={{ width: `${pct}%`, background: toneFill[tone] }} />
      {target !== undefined ? (
        <div
          aria-hidden
          title={`Target ${target}%`}
          className="absolute -top-1 h-4 w-0.5 rounded bg-text"
          style={{ left: `calc(${Math.min(100, target)}% - 1px)` }}
        />
      ) : null}
    </div>
  );
}

export interface Part {
  label: string;
  value: number;
  tone?: Tone;
}

/** One whole in up to six parts, a block each, with a legend that carries the figures. */
export function SegmentedBar({
  title,
  parts,
  format = (v) => v.toLocaleString('en-ZA'),
}: {
  title: string;
  parts: Part[];
  format?: (v: number) => string;
}) {
  const shown = parts.slice(0, 6);
  const rest = parts.slice(6).reduce((t, p) => t + p.value, 0);
  const all = rest > 0 ? [...shown, { label: 'Other', value: rest }] : shown;
  const total = all.reduce((t, p) => t + p.value, 0) || 1;
  const fill = (p: Part, i: number) =>
    p.tone ? toneFill[p.tone] : (SLOTS[i] ?? 'var(--uwh-color-text-muted)');
  return (
    <figure className="flex flex-col gap-3">
      <figcaption className="text-sm font-semibold">{title}</figcaption>
      <div className="flex h-4 w-full gap-0.5 overflow-hidden rounded-md" aria-hidden>
        {all.map((p, i) =>
          p.value > 0 ? (
            <div
              key={p.label}
              // No text on the colours (Sprint 53G): white on the light slots failed
              // contrast; the legend below carries each figure and share.
              className="first:rounded-l-md last:rounded-r-md"
              style={{ flexGrow: p.value, flexBasis: 0, background: fill(p, i) }}
              title={`${p.label}: ${format(p.value)}`}
            />
          ) : null,
        )}
      </div>
      <ul className="grid gap-y-1.5 text-sm">
        {all.map((p, i) => (
          <li key={p.label} className="flex items-center gap-2">
            <span
              aria-hidden
              className="h-2.5 w-2.5 shrink-0 rounded-sm"
              style={{ background: fill(p, i) }}
            />
            <span className="min-w-0 flex-1 truncate">{p.label}</span>
            <span className="font-semibold tabular-nums">{format(p.value)}</span>
            <span className="w-9 text-right text-xs text-text-muted tabular-nums">
              {Math.round((p.value / total) * 100)}%
            </span>
          </li>
        ))}
      </ul>
    </figure>
  );
}

/** Steps in order, each bar against the first, with how many carried on from the step before. */
export function Funnel({
  title,
  steps,
  format = (v) => v.toLocaleString('en-ZA'),
}: {
  title: string;
  steps: Part[];
  format?: (v: number) => string;
}) {
  const first = steps[0]?.value || 1;
  const max = Math.max(1, ...steps.map((s) => s.value));
  return (
    <figure className="flex flex-col gap-2">
      <figcaption className="text-sm font-semibold">{title}</figcaption>
      <ol className="flex flex-col gap-1.5">
        {steps.map((s, i) => {
          const prev = i > 0 ? steps[i - 1]?.value : undefined;
          return (
            <li key={s.label} className="flex flex-col gap-0.5">
              <div className="flex items-baseline justify-between gap-2 text-sm">
                <span className="truncate">{s.label}</span>
                <span className="font-semibold tabular-nums">
                  {format(s.value)}
                  {prev ? (
                    <span className="ml-1.5 text-xs font-normal text-text-muted">
                      {Math.round((s.value / prev) * 100)}% of the step before
                    </span>
                  ) : null}
                </span>
              </div>
              <div className="flex justify-center">
                <div
                  aria-hidden
                  className="h-3 rounded"
                  style={{
                    width: `${Math.max(4, (s.value / max) * 100)}%`,
                    background: 'var(--series-1)',
                    opacity: 1 - (i / Math.max(1, steps.length)) * 0.45,
                  }}
                />
              </div>
            </li>
          );
        })}
      </ol>
      <p className="text-xs text-text-muted">
        {steps.length > 1 && steps[steps.length - 1]
          ? `${Math.round(((steps[steps.length - 1]?.value ?? 0) / first) * 100)}% from the first step to the last`
          : null}
      </p>
    </figure>
  );
}

/** Money over time: a line with a soft area, the current week marked, and a table view. */
export function LineArea({
  title,
  points,
  label,
  format,
}: {
  title: string;
  points: { key: string; value: number }[];
  label: (key: string) => string;
  format: (v: number) => string;
}) {
  const [hover, setHover] = useState<number | null>(null);
  const w = 640;
  const h = 170;
  const pad = {
    top: 14,
    right: 12,
    bottom: 26,
    left: 8 + 7 * format(Math.max(1, ...points.map((p) => p.value))).length,
  };
  const max = Math.max(1, ...points.map((p) => p.value));
  const plotW = w - pad.left - pad.right;
  const plotH = h - pad.top - pad.bottom;
  const x = (i: number) =>
    pad.left + (points.length > 1 ? (i / (points.length - 1)) * plotW : plotW / 2);
  const y = (v: number) => pad.top + plotH - (v / max) * plotH;
  const line = points.map((p, i) => `${i === 0 ? 'M' : 'L'}${x(i)},${y(p.value)}`).join(' ');
  const area = `${line} L${x(points.length - 1)},${pad.top + plotH} L${x(0)},${pad.top + plotH} Z`;
  const total = points.reduce((t, p) => t + p.value, 0);
  const hp = hover === null ? null : points[hover];
  return (
    <figure className="flex flex-col gap-2">
      <div className="flex items-baseline justify-between">
        <figcaption className="text-sm font-semibold">{title}</figcaption>
        <span className="text-xs text-text-muted">
          Total <strong className="text-text">{format(total)}</strong>
        </span>
      </div>
      <div className="relative">
        <svg
          viewBox={`0 0 ${w} ${h}`}
          className="w-full"
          role="group"
          aria-label={`${title}: ${points.map((p) => `${label(p.key)} ${format(p.value)}`).join(', ')}`}
        >
          {[0, 0.5, 1].map((f) => (
            <g key={f}>
              <line
                x1={pad.left}
                x2={w - pad.right}
                y1={y(max * f)}
                y2={y(max * f)}
                stroke="var(--uwh-color-border)"
                strokeWidth={1}
              />
              <text
                x={pad.left - 6}
                y={y(max * f) + 4}
                textAnchor="end"
                fontSize={11}
                fill="var(--uwh-color-text-muted)"
              >
                {format(max * f)}
              </text>
            </g>
          ))}
          <path d={area} fill="var(--series-1)" opacity={0.12} />
          <path
            d={line}
            fill="none"
            stroke="var(--series-1)"
            strokeWidth={2}
            strokeLinejoin="round"
          />
          {points.map((p, i) => (
            <g key={p.key}>
              <rect
                x={x(i) - plotW / Math.max(1, points.length) / 2}
                y={pad.top}
                width={plotW / Math.max(1, points.length)}
                height={plotH}
                fill="transparent"
                onMouseEnter={() => setHover(i)}
                onMouseLeave={() => setHover(null)}
                onFocus={() => setHover(i)}
                onBlur={() => setHover(null)}
                tabIndex={0}
                role="img"
                aria-label={`${label(p.key)}: ${format(p.value)}`}
              />
              {i === points.length - 1 || i === hover ? (
                <circle
                  cx={x(i)}
                  cy={y(p.value)}
                  r={i === hover ? 5 : 4}
                  fill="var(--series-1)"
                  stroke="var(--uwh-color-surface)"
                  strokeWidth={2}
                  pointerEvents="none"
                />
              ) : null}
              {i % 2 === 0 || i === points.length - 1 ? (
                <text
                  x={x(i)}
                  y={h - 6}
                  textAnchor="middle"
                  fontSize={11}
                  fill="var(--uwh-color-text-muted)"
                >
                  {label(p.key)}
                </text>
              ) : null}
            </g>
          ))}
          {hover !== null ? (
            <line
              x1={x(hover)}
              x2={x(hover)}
              y1={pad.top}
              y2={pad.top + plotH}
              stroke="var(--uwh-color-text-muted)"
              strokeDasharray="3 3"
              pointerEvents="none"
            />
          ) : null}
        </svg>
        {hp ? (
          <div
            className="pointer-events-none absolute top-0 rounded-md border border-border bg-surface px-2 py-1 text-xs shadow"
            style={{ left: `${(x(hover ?? 0) / w) * 100}%`, transform: 'translateX(-50%)' }}
          >
            {label(hp.key)}: <strong>{format(hp.value)}</strong>
          </div>
        ) : null}
      </div>
      <details className="text-xs text-text-muted">
        <summary className="cursor-pointer">See as a table</summary>
        <table className="mt-1 w-full text-left">
          <tbody>
            {points.map((p) => (
              <tr key={p.key}>
                <td className="py-0.5">{label(p.key)}</td>
                <td className="py-0.5 text-right tabular-nums">{format(p.value)}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </details>
    </figure>
  );
}

/** How busy each weekday and hour was: one hue, darker is busier, with the numbers on hover. */
export function Heatmap({
  title,
  rows,
  cols,
  values,
}: {
  title: string;
  rows: string[];
  cols: string[];
  values: number[][];
}) {
  const max = Math.max(1, ...values.flat());
  const step = (v: number) => (v === 0 ? 0 : Math.min(6, 1 + Math.floor((v / max) * 5.999)));
  const busiest = values
    .flatMap((r, i) => r.map((v, j) => ({ v, at: `${rows[i]} ${cols[j]}:00` })))
    .sort((a, b) => b.v - a.v)[0];
  return (
    <figure className="flex flex-col gap-2">
      <figcaption className="text-sm font-semibold">{title}</figcaption>
      <div className="overflow-x-auto">
        <table className="border-separate border-spacing-0.5 text-[11px]" aria-label={title}>
          <thead>
            <tr>
              <th />
              {cols.map((c) => (
                <th key={c} scope="col" className="px-0.5 font-normal text-text-muted">
                  {c}
                </th>
              ))}
            </tr>
          </thead>
          <tbody>
            {rows.map((r, i) => (
              <tr key={r}>
                <th scope="row" className="pr-1 text-left font-normal text-text-muted">
                  {r}
                </th>
                {cols.map((c, j) => {
                  const v = values[i]?.[j] ?? 0;
                  const s = step(v);
                  return (
                    <td
                      key={c}
                      title={`${r} ${c}:00 — ${v}`}
                      className="h-6 w-7 rounded-sm text-center tabular-nums"
                      style={{
                        background: s === 0 ? 'var(--uwh-color-background)' : `var(--seq-${s})`,
                        color: s >= 4 ? '#fff' : 'transparent',
                        outline: s === 0 ? '1px solid var(--uwh-color-border)' : undefined,
                      }}
                    >
                      <span className={s >= 4 ? '' : 'sr-only'}>{v}</span>
                    </td>
                  );
                })}
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      <div className="flex items-center gap-2 text-xs text-text-muted">
        <span>Quiet</span>
        {[1, 2, 3, 4, 5, 6].map((s) => (
          <span
            key={s}
            aria-hidden
            className="h-2.5 w-4 rounded-sm"
            style={{ background: `var(--seq-${s})` }}
          />
        ))}
        <span>Busy</span>
        {busiest && busiest.v > 0 ? <span className="ml-auto">Busiest: {busiest.at}</span> : null}
      </div>
    </figure>
  );
}

/** Dates coming up, soonest first, each with how far away it is. */
export function TimelineStrip({
  title,
  items,
}: {
  title: string;
  items: { date: string; label: string; tone: Tone }[];
}) {
  const [today] = useState(() => {
    const t = new Date();
    t.setHours(0, 0, 0, 0);
    return t;
  });
  const days = (d: string) =>
    Math.round((new Date(`${d}T00:00:00`).getTime() - today.getTime()) / 86_400_000);
  const when = (n: number) =>
    n < 0
      ? `${-n} ${n === -1 ? 'day' : 'days'} ago`
      : n === 0
        ? 'Today'
        : `in ${n} ${n === 1 ? 'day' : 'days'}`;
  return (
    <figure className="flex flex-col gap-2">
      <figcaption className="text-sm font-semibold">{title}</figcaption>
      {items.length === 0 ? (
        <p className="text-sm text-text-muted">Nothing coming up.</p>
      ) : (
        <ol className="relative flex flex-col gap-2.5 border-l-2 border-border pl-4">
          {items.map((it) => (
            <li
              key={`${it.date}-${it.label}`}
              className="relative flex items-baseline justify-between gap-3 text-sm"
            >
              <span
                aria-hidden
                className="absolute -left-[22px] top-1 h-3 w-3 rounded-full border-2 border-surface"
                style={{
                  background:
                    it.tone === 'neutral' ? 'var(--uwh-color-text-muted)' : toneFill[it.tone],
                }}
              />
              <span className="min-w-0 flex-1 truncate">{it.label}</span>
              <span
                className={`shrink-0 text-xs tabular-nums ${it.tone === 'bad' ? 'font-semibold text-danger' : it.tone === 'warn' ? 'font-semibold text-warning' : 'text-text-muted'}`}
              >
                {new Date(`${it.date}T00:00:00`).toLocaleDateString('en-ZA', {
                  day: 'numeric',
                  month: 'short',
                })}{' '}
                · {when(days(it.date))}
              </span>
            </li>
          ))}
        </ol>
      )}
    </figure>
  );
}

/** People compared: a face, a bar and a figure per row, the first in the accent. */
export function RankedList({
  title,
  rows,
  people = false,
  format = (v) => v.toLocaleString('en-ZA'),
}: {
  title: string;
  rows: Part[];
  people?: boolean;
  format?: (v: number) => string;
}) {
  const max = Math.max(1, ...rows.map((r) => r.value));
  return (
    <figure className="flex flex-col gap-2">
      <figcaption className="text-sm font-semibold">{title}</figcaption>
      <ol className="flex flex-col gap-2">
        {rows.slice(0, 8).map((r, i) => (
          <li key={r.label} className="flex items-center gap-2 text-sm">
            <span className="w-4 text-right text-xs text-text-muted tabular-nums">{i + 1}</span>
            {people ? <Avatar name={r.label} size="sm" /> : null}
            <div className="min-w-0 flex-1">
              <div className="flex justify-between gap-2">
                <span className="truncate">{r.label}</span>
                <span className="font-semibold tabular-nums">{format(r.value)}</span>
              </div>
              <div className="mt-0.5 h-1.5 rounded-full bg-border/70">
                <div
                  className="h-1.5 rounded-full"
                  style={{
                    width: `${(r.value / max) * 100}%`,
                    background: i === 0 ? 'var(--series-1)' : 'var(--uwh-color-text-muted)',
                    opacity: i === 0 ? 1 : 0.45,
                  }}
                />
              </div>
            </div>
          </li>
        ))}
      </ol>
    </figure>
  );
}

/** Each row a share of 100, for example how far each project is. */
export function MeterList({ title, rows }: { title: string; rows: Part[] }) {
  return (
    <figure className="flex flex-col gap-2.5">
      <figcaption className="text-sm font-semibold">{title}</figcaption>
      {rows.map((r) => (
        <div key={r.label} className="flex flex-col gap-0.5 text-sm">
          <div className="flex justify-between gap-2">
            <span className="truncate">{r.label}</span>
            <span className="font-semibold tabular-nums">{r.value}%</span>
          </div>
          <Meter
            value={r.value}
            tone={r.value >= 100 ? 'good' : 'neutral'}
            label={`${r.label}: ${r.value}% done`}
          />
        </div>
      ))}
    </figure>
  );
}

/** Before and after for each measure: two dots joined, the change in words. */
export function Dumbbell({
  title,
  rows,
  format = (v) => v.toLocaleString('en-ZA'),
}: {
  title: string;
  rows: { label: string; before: number; after: number; lowerIsBetter?: boolean }[];
  format?: (v: number) => string;
}) {
  const max = Math.max(1, ...rows.flatMap((r) => [r.before, r.after]));
  return (
    <figure className="flex flex-col gap-3">
      <figcaption className="flex items-center justify-between text-sm font-semibold">
        {title}
        <span className="flex items-center gap-3 text-xs font-normal text-text-muted">
          <span className="flex items-center gap-1">
            <span aria-hidden className="h-2.5 w-2.5 rounded-full bg-text-muted" /> Before
          </span>
          <span className="flex items-center gap-1">
            <span
              aria-hidden
              className="h-2.5 w-2.5 rounded-full"
              style={{ background: 'var(--series-1)' }}
            />{' '}
            Now
          </span>
        </span>
      </figcaption>
      {rows.map((r) => {
        const better = r.lowerIsBetter ? r.after < r.before : r.after > r.before;
        const a = (r.before / max) * 100;
        const b = (r.after / max) * 100;
        return (
          <div key={r.label} className="flex flex-col gap-1 text-sm">
            <div className="flex justify-between gap-2">
              <span>{r.label}</span>
              <span className="tabular-nums">
                {format(r.before)} → <strong>{format(r.after)}</strong>{' '}
                <span
                  className={`text-xs ${r.after === r.before ? 'text-text-muted' : better ? 'text-success' : 'text-danger'}`}
                >
                  {r.after === r.before ? 'no change' : better ? 'better' : 'worse'}
                </span>
              </span>
            </div>
            <div className="relative h-3" aria-hidden>
              <div className="absolute top-1.5 h-0.5 w-full bg-border" />
              <div
                className="absolute top-1 h-1 bg-text-muted/50"
                style={{ left: `${Math.min(a, b)}%`, width: `${Math.abs(b - a)}%` }}
              />
              <span
                className="absolute top-0 h-3 w-3 -translate-x-1/2 rounded-full bg-text-muted"
                style={{ left: `${a}%` }}
              />
              <span
                className="absolute top-0 h-3 w-3 -translate-x-1/2 rounded-full border-2 border-surface"
                style={{ left: `${b}%`, background: 'var(--series-1)' }}
              />
            </div>
          </div>
        );
      })}
    </figure>
  );
}

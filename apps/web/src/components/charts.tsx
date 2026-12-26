import { useState } from 'react';

/**
 * Small charts for dashboards (Sprint 20B), drawn in SVG with no library.
 * Thin marks with rounded ends, one axis, recessive grid, a legend for two
 * series, a tooltip on hover or focus, and a table view for screen readers.
 */

export interface TrendPoint {
  date: string;
  created: number;
  done: number;
}

const short = (iso: string) =>
  new Date(`${iso}T12:00:00`).toLocaleDateString('en-ZA', { day: 'numeric', month: 'short' });
const weekday = (iso: string) =>
  new Date(`${iso}T12:00:00`).toLocaleDateString('en-ZA', { weekday: 'short' });

/** Jobs started and finished per day: two bars per day. */
export function TrendChart({
  points,
  title = 'New and finished, last 14 days',
}: {
  points: TrendPoint[];
  title?: string;
}) {
  const [hover, setHover] = useState<number | null>(null);
  const width = 640;
  const height = 180;
  const pad = { top: 12, right: 8, bottom: 26, left: 28 };
  const max = Math.max(1, ...points.flatMap((p) => [p.created, p.done]));
  const nice = max <= 4 ? 4 : Math.ceil(max / 4) * 4;
  const plotW = width - pad.left - pad.right;
  const plotH = height - pad.top - pad.bottom;
  const slot = plotW / Math.max(1, points.length);
  const bar = Math.max(3, Math.min(12, slot / 2 - 3));
  const y = (v: number) => pad.top + plotH - (v / nice) * plotH;
  const totals = points.reduce(
    (t, p) => ({ created: t.created + p.created, done: t.done + p.done }),
    { created: 0, done: 0 },
  );
  const hp = hover === null ? null : points[hover];

  return (
    <figure className="flex flex-col gap-2">
      <figcaption className="flex flex-wrap items-center justify-between gap-2">
        <span className="text-sm font-semibold">{title}</span>
        <span className="flex gap-3 text-xs text-text-muted" aria-hidden>
          <span className="flex items-center gap-1.5">
            <span className="h-2.5 w-2.5 rounded-sm" style={{ background: 'var(--series-1)' }} />
            New <strong className="text-text">{totals.created}</strong>
          </span>
          <span className="flex items-center gap-1.5">
            <span className="h-2.5 w-2.5 rounded-sm" style={{ background: 'var(--series-2)' }} />
            Finished <strong className="text-text">{totals.done}</strong>
          </span>
        </span>
      </figcaption>
      <div className="relative">
        <svg
          viewBox={`0 0 ${width} ${height}`}
          className="w-full"
          role="group"
          aria-label={`${title}: ${totals.created} new, ${totals.done} finished`}
        >
          {[0, 0.5, 1].map((f) => (
            <g key={f}>
              <line
                x1={pad.left}
                x2={width - pad.right}
                y1={y(nice * f)}
                y2={y(nice * f)}
                stroke="currentColor"
                strokeOpacity={f === 0 ? 0.25 : 0.08}
              />
              <text
                x={pad.left - 6}
                y={y(nice * f) + 3}
                textAnchor="end"
                fontSize="10"
                fill="currentColor"
                fillOpacity={0.55}
              >
                {Math.round(nice * f)}
              </text>
            </g>
          ))}
          {points.map((p, i) => {
            const cx = pad.left + slot * i + slot / 2;
            const bars: [number, string][] = [
              [p.created, 'var(--series-1)'],
              [p.done, 'var(--series-2)'],
            ];
            return (
              <g key={p.date}>
                {hover === i ? (
                  <rect
                    x={cx - slot / 2}
                    y={pad.top}
                    width={slot}
                    height={plotH}
                    fill="currentColor"
                    fillOpacity={0.05}
                  />
                ) : null}
                {bars.map(([v, fill], k) =>
                  v > 0 ? (
                    <path
                      key={k}
                      d={roundedTop(cx + (k === 0 ? -bar - 1 : 1), y(v), bar, y(0) - y(v))}
                      fill={fill}
                    />
                  ) : null,
                )}
                {i % Math.ceil(points.length / 7) === 0 || i === points.length - 1 ? (
                  <text
                    x={cx}
                    y={height - 8}
                    textAnchor="middle"
                    fontSize="10"
                    fill="currentColor"
                    fillOpacity={0.6}
                  >
                    {i === points.length - 1 ? 'Today' : short(p.date)}
                  </text>
                ) : null}
                <rect
                  x={cx - slot / 2}
                  y={0}
                  width={slot}
                  height={height}
                  fill="transparent"
                  tabIndex={0}
                  role="img"
                  aria-label={`${weekday(p.date)} ${short(p.date)}: ${p.created} new, ${p.done} finished`}
                  onMouseEnter={() => setHover(i)}
                  onMouseLeave={() => setHover(null)}
                  onFocus={() => setHover(i)}
                  onBlur={() => setHover(null)}
                />
              </g>
            );
          })}
        </svg>
        {hp && hover !== null ? (
          <div
            role="status"
            className="pointer-events-none absolute top-0 rounded-md border border-border bg-surface px-2.5 py-1.5 text-xs shadow-lg"
            style={{
              left: `clamp(0px, calc(${((pad.left + slot * hover + slot / 2) / width) * 100}% - 60px), calc(100% - 130px))`,
            }}
          >
            <p className="font-semibold">
              {weekday(hp.date)} {short(hp.date)}
            </p>
            <p>
              <span
                className="mr-1 inline-block h-2 w-2 rounded-sm"
                style={{ background: 'var(--series-1)' }}
              />
              {hp.created} new
            </p>
            <p>
              <span
                className="mr-1 inline-block h-2 w-2 rounded-sm"
                style={{ background: 'var(--series-2)' }}
              />
              {hp.done} finished
            </p>
          </div>
        ) : null}
      </div>
      <details className="text-xs text-text-muted">
        <summary className="cursor-pointer">See as a table</summary>
        <table className="mt-1 w-full">
          <thead>
            <tr>
              <th className="text-left">Day</th>
              <th className="text-right">New</th>
              <th className="text-right">Finished</th>
            </tr>
          </thead>
          <tbody>
            {points.map((p) => (
              <tr key={p.date}>
                <td>
                  {weekday(p.date)} {short(p.date)}
                </td>
                <td className="text-right">{p.created}</td>
                <td className="text-right">{p.done}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </details>
    </figure>
  );
}

/**
 * One series of bars over time (for example new customers per week), with a
 * hover or focus tooltip and a table view. Use `onPick` to open what's behind a bar.
 */
export function SeriesBars({
  points,
  title,
  unit,
  label = short,
  format = String,
  onPick,
  emphasiseLast = false,
}: {
  points: { key: string; value: number }[];
  title: string;
  unit: string;
  /** Sprint 53H: the latest bar in full colour, earlier ones lighter (this week stands out). */
  emphasiseLast?: boolean;
  label?: (key: string) => string;
  /** How a value reads in text, for example as rands. */
  format?: (value: number) => string;
  onPick?: (key: string) => void;
}) {
  const [hover, setHover] = useState<number | null>(null);
  const width = 640;
  const height = 170;
  const pad = {
    top: 12,
    right: 8,
    bottom: 26,
    left: Math.max(28, 8 + 6 * format(Math.max(1, ...points.map((p) => p.value))).length),
  };
  const max = Math.max(1, ...points.map((p) => p.value));
  const nice = max <= 4 ? 4 : Math.ceil(max / 4) * 4;
  const plotW = width - pad.left - pad.right;
  const plotH = height - pad.top - pad.bottom;
  const slot = plotW / Math.max(1, points.length);
  const bar = Math.max(4, Math.min(24, slot - 8));
  const y = (v: number) => pad.top + plotH - (v / nice) * plotH;
  const hp = hover === null ? null : points[hover];
  const total = points.reduce((t, p) => t + p.value, 0);

  return (
    <figure className="flex flex-col gap-2">
      <figcaption className="flex items-center justify-between gap-2">
        <span className="text-sm font-semibold">{title}</span>
        <span className="text-xs text-text-muted">
          Total <strong className="text-text">{format(total)}</strong>
        </span>
      </figcaption>
      <div className="relative">
        <svg
          viewBox={`0 0 ${width} ${height}`}
          className="h-auto w-full"
          role="group"
          aria-label={`${title}: ${format(total)} ${unit}`}
        >
          {[0, nice / 2, nice].map((v) => (
            <g key={v}>
              <line
                x1={pad.left}
                x2={width - pad.right}
                y1={y(v)}
                y2={y(v)}
                stroke="currentColor"
                strokeOpacity={0.1}
              />
              <text
                x={pad.left - 6}
                y={y(v) + 3}
                textAnchor="end"
                fontSize="10"
                fill="currentColor"
                fillOpacity={0.6}
              >
                {format(v)}
              </text>
            </g>
          ))}
          {points.map((p, i) => {
            const cx = pad.left + slot * i + slot / 2;
            const h = Math.max(0, y(0) - y(p.value));
            return (
              <g key={p.key}>
                {p.value > 0 ? (
                  <path
                    d={roundedTop(cx - bar / 2, y(p.value), bar, h)}
                    fill="var(--series-1)"
                    opacity={
                      hover !== null
                        ? hover === i
                          ? 1
                          : 0.35
                        : emphasiseLast && i < points.length - 1
                          ? 0.55
                          : 1
                    }
                  />
                ) : null}
                {i % Math.ceil(points.length / 6) === 0 || i === points.length - 1 ? (
                  <text
                    x={cx}
                    y={height - 8}
                    textAnchor="middle"
                    fontSize="10"
                    fill="currentColor"
                    fillOpacity={0.6}
                  >
                    {label(p.key)}
                  </text>
                ) : null}
                <rect
                  x={cx - slot / 2}
                  y={0}
                  width={slot}
                  height={height}
                  fill="transparent"
                  tabIndex={0}
                  role={onPick ? 'button' : 'img'}
                  style={{ cursor: onPick ? 'pointer' : undefined }}
                  aria-label={`${label(p.key)}: ${format(p.value)} ${unit}`}
                  onMouseEnter={() => setHover(i)}
                  onMouseLeave={() => setHover(null)}
                  onFocus={() => setHover(i)}
                  onBlur={() => setHover(null)}
                  onClick={() => onPick?.(p.key)}
                  onKeyDown={(e) => {
                    if (onPick && (e.key === 'Enter' || e.key === ' ')) {
                      e.preventDefault();
                      onPick(p.key);
                    }
                  }}
                />
              </g>
            );
          })}
        </svg>
        {hp && hover !== null ? (
          <div
            role="status"
            className="pointer-events-none absolute top-0 rounded-md border border-border bg-surface px-2.5 py-1.5 text-xs shadow-lg"
            style={{
              left: `clamp(0px, calc(${((pad.left + slot * hover + slot / 2) / width) * 100}% - 50px), calc(100% - 110px))`,
            }}
          >
            <p className="font-semibold">{label(hp.key)}</p>
            <p>
              {format(hp.value)} {unit}
            </p>
            {onPick ? <p className="text-text-muted">Click to see them</p> : null}
          </div>
        ) : null}
      </div>
      <details className="text-xs text-text-muted">
        <summary className="cursor-pointer">See as a table</summary>
        <table className="mt-1 w-full">
          <tbody>
            {points.map((p) => (
              <tr key={p.key}>
                <td>{label(p.key)}</td>
                <td className="text-right">{format(p.value)}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </details>
    </figure>
  );
}

/** A bar with a 4px rounded top anchored to the baseline. */
function roundedTop(x: number, top: number, w: number, h: number): string {
  const r = Math.min(4, w / 2, h);
  const bottom = top + h;
  return `M${x},${bottom} V${top + r} Q${x},${top} ${x + r},${top} H${x + w - r} Q${x + w},${top} ${x + w},${top + r} V${bottom} Z`;
}

/** One horizontal bar per row, longest first, with the value in text beside it. */
export function BarList({
  rows,
  title,
  unit,
  format = String,
  onPick,
}: {
  rows: { key: string; label: string; value: number; alert?: string; note?: string }[];
  title: string;
  unit: string;
  /** How a value reads in text, for example as rands. */
  format?: (value: number) => string;
  onPick?: (key: string) => void;
}) {
  const max = Math.max(1, ...rows.map((r) => r.value));
  return (
    <figure className="flex flex-col gap-2">
      <figcaption className="text-sm font-semibold">{title}</figcaption>
      <ul className="flex flex-col gap-2.5">
        {rows.map((r) => (
          <li key={r.key}>
            <button
              type="button"
              disabled={!onPick}
              onClick={() => onPick?.(r.key)}
              title={`${r.label}: ${format(r.value)} ${unit}`}
              className="flex w-full flex-col gap-1 text-left text-sm enabled:hover:opacity-80"
            >
              <span className="flex items-baseline justify-between gap-2">
                <span className="font-medium">{r.label}</span>
                <span className="flex items-baseline gap-2">
                  {r.alert ? (
                    <span className="text-xs font-semibold text-danger">{r.alert}</span>
                  ) : null}
                  {r.note ? <span className="text-xs text-text-muted">{r.note}</span> : null}
                  <strong>{format(r.value)}</strong>
                </span>
              </span>
              <span className="h-2 w-full overflow-hidden rounded-full bg-slate-100">
                <span
                  className="block h-full rounded-full"
                  style={{ width: `${(r.value / max) * 100}%`, background: 'var(--series-1)' }}
                />
              </span>
            </button>
          </li>
        ))}
      </ul>
    </figure>
  );
}

/**
 * Two series side by side per period (Sprint 39A), e.g. income and costs per
 * month, with a legend carrying the totals, a tooltip that also shows the
 * difference, and a table view.
 */
export function PairBars({
  points,
  title,
  names,
  format,
  differenceName,
}: {
  points: { key: string; label: string; a: number; b: number }[];
  title: string;
  names: [string, string];
  format: (value: number) => string;
  differenceName?: string;
}) {
  const [hover, setHover] = useState<number | null>(null);
  const width = 640;
  const height = 190;
  const max = Math.max(1, ...points.flatMap((p) => [p.a, p.b]));
  const mag = 10 ** Math.floor(Math.log10(max));
  const nice = ([1, 1.5, 2, 2.5, 3, 4, 5, 6, 8, 10].find((f) => f * mag >= max) ?? 10) * mag;
  const pad = { top: 12, right: 8, bottom: 26, left: Math.max(36, 8 + 6 * format(nice).length) };
  const plotW = width - pad.left - pad.right;
  const plotH = height - pad.top - pad.bottom;
  const slot = plotW / Math.max(1, points.length);
  const bar = Math.max(3, Math.min(14, slot / 2 - 3));
  const y = (v: number) => pad.top + plotH - (Math.max(0, v) / nice) * plotH;
  const totals = points.reduce((t, p) => ({ a: t.a + p.a, b: t.b + p.b }), { a: 0, b: 0 });
  const hp = hover === null ? null : points[hover];
  const swatch = (n: 1 | 2) => (
    <span
      className="inline-block h-2.5 w-2.5 rounded-sm"
      style={{ background: `var(--series-${n})` }}
    />
  );

  return (
    <figure className="flex flex-col gap-2">
      <figcaption className="flex flex-wrap items-center justify-between gap-2">
        <span className="text-sm font-semibold">{title}</span>
        <span className="flex gap-3 text-xs text-text-muted" aria-hidden>
          <span className="flex items-center gap-1.5">
            {swatch(1)} {names[0]} <strong className="text-text">{format(totals.a)}</strong>
          </span>
          <span className="flex items-center gap-1.5">
            {swatch(2)} {names[1]} <strong className="text-text">{format(totals.b)}</strong>
          </span>
        </span>
      </figcaption>
      <div className="relative">
        <svg
          viewBox={`0 0 ${width} ${height}`}
          className="w-full"
          role="group"
          aria-label={`${title}: ${names[0]} ${format(totals.a)}, ${names[1]} ${format(totals.b)}`}
        >
          {[0, 0.5, 1].map((f) => (
            <g key={f}>
              <line
                x1={pad.left}
                x2={width - pad.right}
                y1={y(nice * f)}
                y2={y(nice * f)}
                stroke="currentColor"
                strokeOpacity={f === 0 ? 0.25 : 0.08}
              />
              <text
                x={pad.left - 6}
                y={y(nice * f) + 3}
                textAnchor="end"
                fontSize="10"
                fill="currentColor"
                fillOpacity={0.55}
              >
                {format(nice * f)}
              </text>
            </g>
          ))}
          {points.map((p, i) => {
            const cx = pad.left + slot * i + slot / 2;
            return (
              <g key={p.key}>
                {hover === i ? (
                  <rect
                    x={cx - slot / 2}
                    y={pad.top}
                    width={slot}
                    height={plotH}
                    fill="currentColor"
                    fillOpacity={0.05}
                  />
                ) : null}
                {p.a > 0 ? (
                  <path
                    d={roundedTop(cx - bar - 1, y(p.a), bar, y(0) - y(p.a))}
                    fill="var(--series-1)"
                  />
                ) : null}
                {p.b > 0 ? (
                  <path d={roundedTop(cx + 1, y(p.b), bar, y(0) - y(p.b))} fill="var(--series-2)" />
                ) : null}
                <text
                  x={cx}
                  y={height - 8}
                  textAnchor="middle"
                  fontSize="10"
                  fill="currentColor"
                  fillOpacity={0.6}
                >
                  {p.label}
                </text>
                <rect
                  x={cx - slot / 2}
                  y={0}
                  width={slot}
                  height={height}
                  fill="transparent"
                  tabIndex={0}
                  role="img"
                  aria-label={`${p.label}: ${names[0]} ${format(p.a)}, ${names[1]} ${format(p.b)}`}
                  onMouseEnter={() => setHover(i)}
                  onMouseLeave={() => setHover(null)}
                  onFocus={() => setHover(i)}
                  onBlur={() => setHover(null)}
                />
              </g>
            );
          })}
        </svg>
        {hp && hover !== null ? (
          <div
            role="status"
            className="pointer-events-none absolute top-0 rounded-md border border-border bg-surface px-2.5 py-1.5 text-xs shadow-lg"
            style={{
              left: `clamp(0px, calc(${((pad.left + slot * hover + slot / 2) / width) * 100}% - 70px), calc(100% - 160px))`,
            }}
          >
            <p className="font-semibold">{hp.label}</p>
            <p>
              <span
                className="mr-1 inline-block h-2 w-2 rounded-sm"
                style={{ background: 'var(--series-1)' }}
              />
              {names[0]} {format(hp.a)}
            </p>
            <p>
              <span
                className="mr-1 inline-block h-2 w-2 rounded-sm"
                style={{ background: 'var(--series-2)' }}
              />
              {names[1]} {format(hp.b)}
            </p>
            {differenceName ? (
              <p className="mt-0.5 border-t border-border pt-0.5 font-semibold">
                {differenceName} {format(hp.a - hp.b)}
              </p>
            ) : null}
          </div>
        ) : null}
      </div>
      <details className="text-xs text-text-muted">
        <summary className="cursor-pointer">See as a table</summary>
        <table className="mt-1 w-full">
          <thead>
            <tr>
              <th className="text-left">Month</th>
              <th className="text-right">{names[0]}</th>
              <th className="text-right">{names[1]}</th>
              {differenceName ? <th className="text-right">{differenceName}</th> : null}
            </tr>
          </thead>
          <tbody>
            {points.map((p) => (
              <tr key={p.key}>
                <td>{p.label}</td>
                <td className="text-right">{format(p.a)}</td>
                <td className="text-right">{format(p.b)}</td>
                {differenceName ? <td className="text-right">{format(p.a - p.b)}</td> : null}
              </tr>
            ))}
          </tbody>
        </table>
      </details>
    </figure>
  );
}

import { useState } from 'react';
import { ModuleKpis } from '../../components/ModuleKpis';
import { Link } from 'react-router';
import { AlertTriangle, CalendarClock } from 'lucide-react';
import {
  isoDay,
  kindWords,
  useUpcomingKeyDates,
  whenWords,
  type KeyDate,
} from '../../lib/keyDates';
import { dayLabel } from '../../lib/leave';

const ranges = [
  { key: '14', label: 'Next 2 weeks', days: 14 },
  { key: '30', label: 'Next 30 days', days: 30 },
  { key: '90', label: 'Next 3 months', days: 90 },
  { key: '365', label: 'Next year', days: 365 },
] as const;

/**
 * Every key date coming up across the jobs you can see (Sprint 27A): one
 * deadline list, grouped by week, with anything overdue called out first.
 */
export function KeyDatesPage() {
  const [range, setRange] = useState<(typeof ranges)[number]['key']>('30');
  const [mine, setMine] = useState(false);
  const days = ranges.find((r) => r.key === range)!.days;
  const [today] = useState(() => new Date());
  const from = new Date(today.getFullYear(), today.getMonth(), today.getDate() - 60);
  const to = new Date(today.getFullYear(), today.getMonth(), today.getDate() + days);
  const data = useUpcomingKeyDates({ from: isoDay(from), to: isoDay(to), mine }).data;
  const overdue = (data?.dates ?? []).filter((d) => d.days < 0);
  const coming = (data?.dates ?? []).filter((d) => d.days >= 0);
  const weeks = new Map<string, KeyDate[]>();
  for (const d of coming) {
    const label =
      d.days <= 6
        ? 'This week'
        : d.days <= 13
          ? 'Next week'
          : `Week of ${dayLabel(mondayOf(d.due_on))}`;
    weeks.set(label, [...(weeks.get(label) ?? []), d]);
  }
  return (
    <div className="flex max-w-4xl flex-col gap-4">
      <header className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="flex items-center gap-2 text-2xl font-bold">
            <CalendarClock aria-hidden className="h-6 w-6 text-brand" /> Key dates
          </h1>
          <p className="text-sm text-text-muted">
            Court dates, filings, SARS deadlines and prescription, across every job. Owners get
            reminders before each one.
          </p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <select
            aria-label="When"
            value={range}
            onChange={(e) => setRange(e.target.value as typeof range)}
            className="min-h-10 rounded-md border border-border bg-surface px-2 text-sm"
          >
            {ranges.map((r) => (
              <option key={r.key} value={r.key}>
                {r.label}
              </option>
            ))}
          </select>
          <label className="inline-flex items-center gap-2 text-sm">
            <input
              type="checkbox"
              checked={mine}
              onChange={(e) => setMine(e.target.checked)}
              className="h-4 w-4"
            />{' '}
            Only mine
          </label>
        </div>
      </header>
      <ModuleKpis module="keydates" />
      {overdue.length ? (
        <section aria-label="Overdue" className="rounded-xl border border-red-200 bg-red-50 p-4">
          <h2 className="mb-2 flex items-center gap-1.5 font-semibold text-red-900">
            <AlertTriangle aria-hidden className="h-4 w-4" /> Past and not marked done (
            {overdue.length})
          </h2>
          <Rows rows={overdue} />
        </section>
      ) : null}
      {coming.length === 0 && overdue.length === 0 && data ? (
        <p className="rounded-xl border border-dashed border-border p-6 text-center text-sm text-text-muted">
          Nothing due in this period. Add key dates on a job; they all show here.
        </p>
      ) : null}
      {[...weeks.entries()].map(([label, rows]) => (
        <section
          key={label}
          aria-label={label}
          className="rounded-xl border border-border bg-surface p-4 shadow-sm"
        >
          <h2 className="mb-2 font-semibold">{label}</h2>
          <Rows rows={rows} />
        </section>
      ))}
    </div>
  );
}

function Rows({ rows }: { rows: KeyDate[] }) {
  return (
    <ul className="flex flex-col divide-y divide-border">
      {rows.map((d) => (
        <li key={d.id} className="flex flex-wrap items-center gap-3 py-2 text-sm">
          <span className="w-24 shrink-0 font-semibold">{dayLabel(d.due_on)}</span>
          <span
            className={`rounded-full px-2 py-0.5 text-xs font-semibold ${kindWords[d.kind].tone}`}
          >
            {kindWords[d.kind].label}
          </span>
          <span className="min-w-0 flex-1">
            <span className="block font-medium">{d.label}</span>
            {d.job ? (
              <Link to={`/jobs/${d.job.id}`} className="block text-xs text-text-muted underline">
                {d.job.reference} {d.job.title}
                {d.job.owner?.name ? ` · ${d.job.owner.name}` : ''}
              </Link>
            ) : null}
          </span>
          <span
            className={`text-xs font-semibold ${d.days < 0 ? 'text-danger' : d.days <= 3 ? 'text-amber-800' : 'text-text-muted'}`}
          >
            {whenWords(d.days)}
          </span>
        </li>
      ))}
    </ul>
  );
}

function mondayOf(iso: string): string {
  const d = new Date(`${iso}T12:00:00`);
  d.setDate(d.getDate() - ((d.getDay() + 6) % 7));
  return isoDay(d);
}

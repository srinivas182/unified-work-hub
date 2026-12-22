import { createElement } from 'react';
import { Link } from 'react-router';
import { useQuery } from '@tanstack/react-query';
import {
  AlertTriangle,
  Banknote,
  Building2,
  CheckCircle2,
  Lightbulb,
  Server,
  Timer,
  Users,
  type LucideIcon,
} from 'lucide-react';
import { SeriesBars } from '../components/charts';
import { hq, money } from './client';

interface Overview {
  customers: Record<string, number> & { total: number };
  new_per_week: { week: string; count: number }[];
  monthly_revenue: { currency: string; minor: number }[];
  seats: { sold: number; used: number; guests: number };
  attention: { over_seats: number; trials_ending: number; feedback_waiting: number };
  cells: {
    key: string;
    region: string;
    status: string;
    customers: number;
    not_reporting: number;
  }[];
}

const statusWords: Record<string, { label: string; tone: string }> = {
  active: { label: 'Active', tone: 'bg-emerald-500' },
  trial: { label: 'Trial', tone: 'bg-sky-500' },
  suspended: { label: 'Paused', tone: 'bg-amber-500' },
  quarantined: { label: 'Quarantined', tone: 'bg-red-600' },
};

function Tile({
  icon,
  label,
  value,
  note,
  to,
}: {
  icon: LucideIcon;
  label: string;
  value: string;
  note?: string;
  to?: string;
}) {
  const body = (
    <>
      <span className="grid h-10 w-10 place-items-center rounded-lg bg-brand/10 text-brand">
        {createElement(icon, { 'aria-hidden': true, className: 'h-5 w-5' })}
      </span>
      <span className="min-w-0">
        <span className="block text-xs text-text-muted">{label}</span>
        <span className="block text-2xl font-bold tabular-nums">{value}</span>
        {note ? <span className="block text-xs text-text-muted">{note}</span> : null}
      </span>
    </>
  );
  const cls = 'flex items-center gap-3 rounded-lg border border-border bg-surface p-4';
  return to ? (
    <Link to={to} className={`${cls} hover:border-brand`}>
      {body}
    </Link>
  ) : (
    <div className={cls}>{body}</div>
  );
}

/** HQ's front page: the business at a glance (Sprint 20E). */
export function OverviewPage() {
  const data = useQuery({
    queryKey: ['hq-overview'],
    queryFn: async () => (await hq<{ data: Overview }>('GET', 'overview')).data,
    refetchInterval: 60_000,
  });
  const o = data.data;
  if (!o) return <p className="text-sm text-text-muted">Loading…</p>;

  const revenue =
    o.monthly_revenue.map((r) => money(r.minor, r.currency)).join(' + ') || money(0, 'ZAR');
  const usedShare =
    o.seats.sold > 0 ? Math.min(100, Math.round((o.seats.used / o.seats.sold) * 100)) : 0;
  const attention = [
    {
      n: o.attention.over_seats,
      icon: AlertTriangle,
      text: 'using more seats than they pay for',
      to: '/customers',
    },
    {
      n: o.attention.trials_ending,
      icon: Timer,
      text: 'trials ending in the next 7 days',
      to: '/customers?status=trial',
    },
    {
      n: o.attention.feedback_waiting,
      icon: Lightbulb,
      text: 'new ideas and issues to answer',
      to: '/feedback',
    },
  ].filter((a) => a.n > 0);

  return (
    <div className="mx-auto flex max-w-6xl flex-col gap-6">
      <h1 className="text-2xl font-bold">Overview</h1>

      <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <Tile
          icon={Building2}
          label="Customers"
          value={String(o.customers.total)}
          note={`${o.customers.active ?? 0} active · ${o.customers.trial ?? 0} on trial`}
          to="/customers"
        />
        <Tile icon={Banknote} label="Monthly revenue" value={revenue} note="Active subscriptions" />
        <Tile
          icon={Users}
          label="Seats in use"
          value={`${o.seats.used} / ${o.seats.sold}`}
          note={`${o.seats.guests} guests (free)`}
        />
        <Tile
          icon={Server}
          label="Cells"
          value={String(o.cells.length)}
          note={o.cells.every((c) => c.not_reporting === 0) ? 'All reporting' : 'Some need a look'}
        />
      </div>

      <div className="grid gap-4 lg:grid-cols-[2fr_1fr]">
        <section className="rounded-lg border border-border bg-surface p-4">
          <SeriesBars
            title="New customers per week"
            unit="new customers"
            points={o.new_per_week.map((w) => ({ key: w.week, value: w.count }))}
            label={(iso) =>
              new Date(`${iso}T12:00:00`).toLocaleDateString('en-ZA', {
                day: 'numeric',
                month: 'short',
              })
            }
          />
        </section>
        <section className="flex flex-col gap-4 rounded-lg border border-border bg-surface p-4">
          <h2 className="text-sm font-semibold">Customers by status</h2>
          <div className="flex h-3 overflow-hidden rounded-full bg-slate-100" aria-hidden>
            {Object.entries(statusWords).map(([key, s]) =>
              (o.customers[key] ?? 0) > 0 ? (
                <span
                  key={key}
                  className={`${s.tone} border-r-2 border-surface last:border-r-0`}
                  style={{
                    width: `${((o.customers[key] ?? 0) / Math.max(1, o.customers.total)) * 100}%`,
                  }}
                />
              ) : null,
            )}
          </div>
          <ul className="grid grid-cols-2 gap-2 text-sm">
            {Object.entries(statusWords).map(([key, s]) => (
              <li key={key} className="flex items-center gap-2">
                <span className={`h-2.5 w-2.5 rounded-sm ${s.tone}`} />
                {s.label} <strong className="ml-auto tabular-nums">{o.customers[key] ?? 0}</strong>
              </li>
            ))}
          </ul>
          <div>
            <p className="mb-1 flex justify-between text-sm font-semibold">
              Seats used <span className="tabular-nums">{usedShare}%</span>
            </p>
            <div
              className="h-2 overflow-hidden rounded-full bg-slate-100"
              role="meter"
              aria-valuemin={0}
              aria-valuemax={100}
              aria-valuenow={usedShare}
              aria-label="Seats used"
            >
              <span
                className="block h-full rounded-full"
                style={{ width: `${usedShare}%`, background: 'var(--series-1)' }}
              />
            </div>
          </div>
        </section>
      </div>

      <section className="rounded-lg border border-border bg-surface p-4">
        <h2 className="mb-3 text-sm font-semibold">Needs your attention</h2>
        {attention.length === 0 ? (
          <p className="flex items-center gap-2 text-sm text-text-muted">
            <CheckCircle2 aria-hidden className="h-5 w-5 text-emerald-600" /> Nothing waiting. All
            good.
          </p>
        ) : (
          <ul className="grid gap-2 sm:grid-cols-3">
            {attention.map((a) => (
              <li key={a.text}>
                <Link
                  to={a.to}
                  className="flex items-center gap-3 rounded-lg bg-amber-50 p-3 text-sm text-amber-900 hover:bg-amber-100"
                >
                  {createElement(a.icon, { 'aria-hidden': true, className: 'h-5 w-5 shrink-0' })}
                  <span>
                    <strong className="text-lg tabular-nums">{a.n}</strong> {a.text}
                  </span>
                </Link>
              </li>
            ))}
          </ul>
        )}
      </section>

      <section>
        <h2 className="mb-3 text-sm font-semibold">Cells</h2>
        <ul className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
          {o.cells.map((c) => {
            const healthy = c.not_reporting === 0 && c.status === 'active';
            return (
              <li
                key={c.key}
                className="flex flex-col gap-2 rounded-lg border border-border bg-surface p-4"
              >
                <div className="flex items-center gap-2">
                  <Server aria-hidden className="h-5 w-5 text-text-muted" />
                  <span className="font-semibold">{c.key}</span>
                  <span className="text-xs text-text-muted">{c.region}</span>
                  <span
                    className={`ml-auto flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-semibold ${healthy ? 'bg-emerald-50 text-emerald-800' : 'bg-amber-50 text-amber-900'}`}
                  >
                    {healthy ? (
                      <CheckCircle2 aria-hidden className="h-3.5 w-3.5" />
                    ) : (
                      <AlertTriangle aria-hidden className="h-3.5 w-3.5" />
                    )}
                    {healthy ? 'Healthy' : c.status !== 'active' ? c.status : 'Needs a look'}
                  </span>
                </div>
                <p className="text-sm">
                  <strong className="tabular-nums">{c.customers}</strong> customers
                  {c.not_reporting > 0 ? (
                    <span className="text-amber-800"> · {c.not_reporting} not reporting usage</span>
                  ) : null}
                </p>
              </li>
            );
          })}
        </ul>
      </section>
    </div>
  );
}

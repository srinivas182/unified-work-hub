import { createElement } from 'react';
import { Link } from 'react-router';
import { useQuery } from '@tanstack/react-query';
import { Banknote, Building2, CheckCircle2, Server, Users, type LucideIcon } from 'lucide-react';
import { SeriesBars } from '../components/charts';
import { hq, money, type Package } from './client';
import { useHqCan, useHqMe } from './hooks';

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

interface Todo {
  key: string;
  urgent: boolean;
  title: string;
  why: string;
  to: string;
  action: string;
}

function greeting(): string {
  const h = new Date().getHours();
  return h < 12 ? 'Good morning' : h < 17 ? 'Good afternoon' : 'Good evening';
}

/** Quiet extra lookups for the to-do list: a page the person can't open just adds nothing. */
function useQuiet<T>(key: string, path: string, enabled = true) {
  return useQuery({
    queryKey: [key],
    queryFn: async () => (await hq<{ data: T }>('GET', path)).data,
    enabled,
    retry: false,
  });
}

/** HQ's front page (Sprint 20E; Dashboard with a to-do list in Sprint 57A). */
export function OverviewPage() {
  const me = useHqMe().data?.data;
  const canPlatform = useHqCan('platform.manage');
  const data = useQuery({
    queryKey: ['hq-overview'],
    queryFn: async () => (await hq<{ data: Overview }>('GET', 'overview')).data,
    refetchInterval: 60_000,
  });
  const platform = useQuiet<{ key: string; name: string; status: string }[]>(
    'hq-platform',
    'platform',
    canPlatform,
  );
  const packages = useQuiet<Package[]>('hq-packages-list', 'packages');
  const readiness = useQuiet<{ done: number; total: number; ready: boolean }>(
    'hq-readiness-summary',
    'launch-readiness',
  );
  const passkeys = useQuiet<unknown[]>('hq-passkeys', 'passkeys');
  const o = data.data;
  if (!o) return <p className="text-sm text-text-muted">Loading…</p>;

  const revenue =
    o.monthly_revenue.map((r) => money(r.minor, r.currency)).join(' + ') || money(0, 'ZAR');
  const healthy = o.cells.every((c) => c.not_reporting === 0 && c.status === 'active');

  const todos: Todo[] = [];
  for (const g of platform.data ?? []) {
    if ((g.key === 'email' || g.key === 'paystack') && g.status !== 'connected') {
      todos.push({
        key: g.key,
        urgent: true,
        title: `Set up ${g.name.toLowerCase().startsWith('card') ? 'card payments' : g.name.toLowerCase()}`,
        why:
          g.key === 'email'
            ? 'Sign-up, invitations and password reset emails don’t send yet'
            : 'Customers can’t pay for a package by card yet',
        to: '/integrations',
        action: 'Set up',
      });
    }
  }
  if (packages.data && !packages.data.some((p) => p.status === 'published')) {
    todos.push({
      key: 'package',
      urgent: true,
      title: 'Put a package on sale',
      why: 'New sign-ups have nothing to move to when the trial ends',
      to: '/packages',
      action: 'Packages',
    });
  }
  if (o.attention.trials_ending > 0)
    todos.push({
      key: 'trials',
      urgent: false,
      title: `${o.attention.trials_ending} trial${o.attention.trials_ending === 1 ? '' : 's'} ending this week`,
      why: 'A quick call now helps them choose a package',
      to: '/customers?status=trial',
      action: 'See them',
    });
  if (o.attention.over_seats > 0)
    todos.push({
      key: 'seats',
      urgent: false,
      title: `${o.attention.over_seats} using more seats than they pay for`,
      why: 'Their next invoice should match what they use',
      to: '/customers',
      action: 'See them',
    });
  if (o.attention.feedback_waiting > 0)
    todos.push({
      key: 'feedback',
      urgent: false,
      title: `${o.attention.feedback_waiting} ideas and issues to answer`,
      why: 'People are waiting for a reply',
      to: '/feedback',
      action: 'Answer',
    });
  if (readiness.data && !readiness.data.ready)
    todos.push({
      key: 'readiness',
      urgent: false,
      title: `Launch checks: ${readiness.data.done} of ${readiness.data.total} done`,
      why: 'Everything on this list must pass before the public launch',
      to: '/launch-readiness',
      action: 'Open',
    });
  if (passkeys.data && passkeys.data.length === 0)
    todos.push({
      key: 'passkey',
      urgent: false,
      title: 'Add a passkey to your sign-in',
      why: 'The safest way into HQ',
      to: '/my-sign-in',
      action: 'My sign-in',
    });

  return (
    <div className="mx-auto flex max-w-6xl flex-col gap-5">
      <header>
        <h1 className="text-2xl font-bold">
          {greeting()}
          {me?.name ? `, ${me.name.split(' ')[0]}` : ''}
        </h1>
        <p className="text-sm text-text-muted">
          <span className="sr-only">Dashboard. </span>Everything at a glance.
        </p>
      </header>

      <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <Tile
          icon={Building2}
          label="Customers"
          value={String(o.customers.total)}
          note={`${o.customers.active ?? 0} paying · ${o.customers.trial ?? 0} on a free trial`}
          to="/customers"
        />
        <Tile icon={Banknote} label="Monthly revenue" value={revenue} note="From paid packages" />
        <Tile
          icon={Users}
          label="Seats in use"
          value={`${o.seats.used}`}
          note={`${o.seats.guests} guests (free)`}
        />
        <Tile
          icon={Server}
          label="Servers"
          value={healthy ? 'Healthy' : 'Need a look'}
          note={`${o.cells.length} server${o.cells.length === 1 ? '' : 's'}`}
          to="/cells"
        />
      </div>

      <div className="grid gap-4 lg:grid-cols-[1.3fr_1fr]">
        <section className="rounded-lg border border-border bg-surface p-4">
          <h2 className="mb-2 flex justify-between text-sm font-semibold">
            To do{' '}
            <span className="font-normal text-text-muted">
              {todos.length === 0 ? '' : `${todos.length} thing${todos.length === 1 ? '' : 's'}`}
            </span>
          </h2>
          {todos.length === 0 ? (
            <p className="flex items-center gap-2 text-sm text-text-muted">
              <CheckCircle2 aria-hidden className="h-5 w-5 text-emerald-600" /> Nothing waiting. All
              good.
            </p>
          ) : (
            <ul className="divide-y divide-border">
              {todos.map((t) => (
                <li key={t.key} className="flex items-center gap-3 py-3">
                  <span
                    aria-hidden
                    className={`h-2.5 w-2.5 shrink-0 rounded-full ${t.urgent ? 'bg-red-600' : 'bg-amber-500'}`}
                  />
                  <span className="min-w-0 flex-1">
                    <span className="block text-sm font-semibold">
                      {t.urgent ? <span className="sr-only">Needed: </span> : null}
                      {t.title}
                    </span>
                    <span className="block text-xs text-text-muted">{t.why}</span>
                  </span>
                  <Link
                    to={t.to}
                    className={`shrink-0 rounded-md px-3 py-1.5 text-sm font-semibold ${t.urgent ? 'bg-brand text-white hover:opacity-90' : 'border border-border hover:bg-background'}`}
                  >
                    {t.action}
                  </Link>
                </li>
              ))}
            </ul>
          )}
        </section>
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
      </div>

      <section className="flex flex-col gap-3 rounded-lg border border-border bg-surface p-4">
        <h2 className="text-sm font-semibold">Customers by status</h2>
        <ul className="grid grid-cols-2 gap-2 text-sm sm:grid-cols-4">
          {Object.entries(statusWords).map(([key, s]) => (
            <li key={key} className="flex items-center gap-2">
              <span className={`h-2.5 w-2.5 rounded-sm ${s.tone}`} />
              {s.label}{' '}
              <strong className="ml-auto tabular-nums sm:ml-2">{o.customers[key] ?? 0}</strong>
            </li>
          ))}
        </ul>
      </section>
    </div>
  );
}

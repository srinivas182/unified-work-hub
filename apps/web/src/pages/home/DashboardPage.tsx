import { useBranding } from '../../lib/branding-context';
import { IndustryNumbers, RoleNumbers } from '../../components/IndustryNumbers';
import { GoLiveBanner } from '../settings/GoLivePage';
import { FirstSteps } from '../../components/FirstSteps';
import { HubToCheck } from '../../components/GettingStarted';
import { createElement, useState } from 'react';
import {
  AlarmClock,
  BadgeCheck,
  Briefcase,
  CalendarClock,
  CircleCheckBig as CircleCheckBigIcon,
  Flame,
  Inbox,
  Percent,
  Camera,
  Timer,
  ChevronDown,
  SlidersHorizontal,
  UserX,
  type LucideIcon,
} from 'lucide-react';
import { Link, useNavigate, useSearchParams } from 'react-router';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Card, EmptyState, StatusBadge } from '../../components/ui';
import { BarList, TrendChart } from '../../components/charts';
import { api, useMe } from '../../lib/api';
import { getJson, sayJobs } from '../../lib/jobs';
import { isSimple } from '../../app/access';
import { viewLabel, type Dashboard, type DashboardView, type JobLine } from '../../lib/home';

function trendTitle(view: DashboardView): string {
  return view === 'me'
    ? 'My jobs: new and finished, last 14 days'
    : 'New and finished, last 14 days';
}

/** A picture for each kind of number, so tiles read at a glance (Sprint 20A). */
function tileIcon(label: string): LucideIcon {
  const l = label.toLowerCase();
  if (l.includes('approval')) return BadgeCheck;
  if (l.includes('time target')) return AlarmClock;
  if (l.includes('late')) return Flame;
  if (l.includes('due')) return CalendarClock;
  if (l.includes('message')) return Inbox;
  if (l.includes('nobody')) return UserX;
  if (l.includes('on time') || l.includes('%')) return Percent;
  if (l.includes('finished') || l.includes('done')) return CircleCheckBigIcon;
  return Briefcase;
}

function Tile({
  label,
  value,
  tone,
  to,
}: {
  label: string;
  value: number | string;
  tone?: 'danger' | 'warning' | 'success';
  to?: string;
}) {
  const color =
    tone === 'danger'
      ? 'text-danger'
      : tone === 'warning'
        ? 'text-warning'
        : tone === 'success'
          ? 'text-success'
          : '';
  const wash =
    tone === 'danger'
      ? 'bg-red-50 text-danger'
      : tone === 'warning'
        ? 'bg-amber-50 text-warning'
        : tone === 'success'
          ? 'bg-green-50 text-success'
          : 'bg-brand/10 text-brand';
  const body = (
    <>
      <span className="flex items-start justify-between">
        <span className={`text-3xl font-bold ${color}`}>{value}</span>
        <span className={`flex h-9 w-9 items-center justify-center rounded-lg ${wash}`}>
          {createElement(tileIcon(label), { 'aria-hidden': true, className: 'h-5 w-5' })}
        </span>
      </span>
      <span className="text-sm text-text-muted">{label}</span>
    </>
  );
  const cls = 'flex flex-col gap-1 rounded-lg border border-border bg-surface p-4 shadow-sm';
  return to ? (
    <Link to={to} className={`${cls} hover:border-brand`}>
      {body}
    </Link>
  ) : (
    <div className={cls}>{body}</div>
  );
}

function due(iso: string | null): string {
  if (!iso) return 'No deadline';
  return new Date(iso).toLocaleString('en-ZA', {
    weekday: 'short',
    day: 'numeric',
    month: 'short',
    hour: '2-digit',
    minute: '2-digit',
  });
}

function JobList({
  title,
  jobs,
  empty,
  late,
}: {
  title: string;
  jobs: JobLine[] | undefined;
  empty: string;
  late?: boolean;
}) {
  return (
    <Card title={title}>
      {jobs && jobs.length > 0 ? (
        <ul className="flex flex-col divide-y divide-border text-sm">
          {jobs.map((j) => (
            <li key={j.id} className="flex flex-wrap items-center justify-between gap-2 py-2">
              <Link to={`/jobs/${j.id}`} className="font-semibold hover:underline">
                {j.reference} · {j.title}
              </Link>
              <span className="flex items-center gap-2 text-text-muted">
                {j.owner_name ?? 'Nobody yet'} ·{' '}
                {late ? <StatusBadge status="escalated" label="Over time" /> : due(j.due_at)}
              </span>
            </li>
          ))}
        </ul>
      ) : (
        <p className="text-sm text-text-muted">{empty}</p>
      )}
    </Card>
  );
}

function rate(r: number | null | undefined): string {
  return r === null || r === undefined ? '–' : `${r}%`;
}

type TileKey =
  | 'open'
  | 'due_today'
  | 'overdue'
  | 'over_target'
  | 'on_time'
  | 'approvals'
  | 'unassigned'
  | 'inbox'
  | 'done_7d'
  | 'created_7d';

const defaultTiles: Record<DashboardView, TileKey[]> = {
  me: ['due_today', 'overdue', 'over_target', 'approvals'],
  team: ['open', 'unassigned', 'over_target', 'inbox'],
  company: ['open', 'done_7d', 'on_time', 'approvals'],
  group: ['open', 'over_target', 'on_time', 'approvals'],
};

/** Every tile a dashboard can show, worked out from its data (Sprint 20B). */
function tileFor(
  key: TileKey,
  d: Dashboard,
): { label: string; value: number | string; tone?: 'danger' | 'warning' | 'success'; to?: string } {
  const approvals =
    d.view === 'me'
      ? (d.approvals?.count ?? 0)
      : d.view === 'group'
        ? (d.approvals_for_me?.count ?? 0)
        : (d.approvals?.pending ?? 0);
  switch (key) {
    case 'open':
      return { label: 'Open jobs', value: d.jobs.open, to: d.view === 'me' ? '/my-work' : '/jobs' };
    case 'due_today':
      return {
        label: 'Due today',
        value: d.jobs.due_today,
        to:
          d.view === 'me' ? '/jobs?layout=list&owner=me&due=today' : '/jobs?layout=list&due=today',
      };
    case 'overdue':
      return {
        label: 'Late',
        value: d.jobs.overdue,
        tone: d.jobs.overdue > 0 ? 'danger' : undefined,
        to:
          d.view === 'me'
            ? '/jobs?layout=list&owner=me&due=overdue'
            : '/jobs?layout=list&due=overdue',
      };
    case 'over_target':
      return {
        label: 'Over time target',
        value: d.time_targets.late,
        tone: d.time_targets.late > 0 ? 'danger' : undefined,
      };
    case 'on_time':
      return { label: 'On time (30 days)', value: rate(d.time_targets.met_rate) };
    case 'approvals':
      return {
        label:
          d.view === 'me' || d.view === 'group' ? 'Waiting for my approval' : 'Approvals waiting',
        value: approvals,
        tone: approvals > 0 ? 'warning' : undefined,
        to: d.view === 'me' || d.view === 'group' ? '/approvals' : '/approvals?show=all',
      };
    case 'unassigned':
      return {
        label: 'Nobody has these yet',
        value: d.jobs.unassigned,
        tone: d.jobs.unassigned > 0 ? 'warning' : undefined,
        to: '/jobs?layout=list&owner=none',
      };
    case 'inbox':
      return { label: 'Messages without an owner', value: d.inbox?.unassigned ?? 0, to: '/inbox' };
    case 'done_7d':
      return { label: 'Finished this week', value: d.jobs.done_7d, tone: 'success' };
    case 'created_7d':
      return { label: 'New this week', value: d.jobs.created_7d };
  }
}

const allTiles: TileKey[] = [
  'open',
  'due_today',
  'overdue',
  'over_target',
  'on_time',
  'approvals',
  'unassigned',
  'inbox',
  'done_7d',
  'created_7d',
];

/** The tiles at the top, as the person chose them, with a "Choose tiles" panel. */
function Tiles({ d }: { d: Dashboard }) {
  const { wording } = useBranding();
  const queryClient = useQueryClient();
  const [choosing, setChoosing] = useState(false);
  const prefs = useQuery({
    queryKey: ['preferences'],
    queryFn: async () =>
      (
        await getJson<{ data: { dashboard_tiles?: Record<string, TileKey[]> | [] } }>(
          'me/preferences',
        )
      ).data,
    staleTime: 5 * 60_000,
  });
  const saved = prefs.data?.dashboard_tiles;
  const chosen = (
    !Array.isArray(saved) && saved?.[d.view]?.length ? saved[d.view] : defaultTiles[d.view]
  ) as TileKey[];

  async function save(next: TileKey[]) {
    await api.PUT('/me/preferences/dashboard', { body: { view: d.view, tiles: next } as never });
    await queryClient.invalidateQueries({ queryKey: ['preferences'] });
  }

  return (
    <div className="flex flex-col gap-2">
      <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
        {chosen.map((k) => {
          const t = tileFor(k, d);
          return (
            <Tile
              key={k}
              label={sayJobs(t.label, wording)}
              value={t.value}
              tone={t.tone}
              to={t.to}
            />
          );
        })}
      </div>
      <button
        type="button"
        aria-expanded={choosing}
        onClick={() => setChoosing(!choosing)}
        className="flex items-center gap-1.5 self-end text-xs text-text-muted hover:text-text"
      >
        <SlidersHorizontal aria-hidden className="h-3.5 w-3.5" /> Choose tiles
      </button>
      {choosing ? (
        <Card title="Choose what you see at the top">
          <div className="flex flex-wrap gap-2">
            {allTiles.map((k) => {
              const on = chosen.includes(k);
              return (
                <button
                  key={k}
                  type="button"
                  aria-pressed={on}
                  onClick={() =>
                    void save(on ? chosen.filter((x) => x !== k) : [...chosen, k].slice(0, 8))
                  }
                  className={`flex min-h-9 items-center gap-1.5 rounded-full border px-3 text-sm ${on ? 'border-brand bg-brand/10 font-semibold text-brand' : 'border-border'}`}
                >
                  {createElement(tileIcon(tileFor(k, d).label), {
                    'aria-hidden': true,
                    className: 'h-4 w-4',
                  })}
                  {sayJobs(tileFor(k, d).label, wording)}
                </button>
              );
            })}
          </div>
          <button type="button" onClick={() => void save([])} className="mt-3 text-xs underline">
            Put back the usual tiles
          </button>
        </Card>
      ) : null}
    </div>
  );
}

/** Home: the dashboard for your role, with a company filter where it helps. */
export function DashboardPage() {
  const me = useMe();
  const navigate = useNavigate();
  const [params, setParams] = useSearchParams();
  const view = (params.get('view') as DashboardView | null) ?? undefined;
  const company = params.get('company') ?? undefined;
  const q = new URLSearchParams();
  if (view) q.set('view', view);
  if (company) q.set('company_id', company);
  const [today] = useState(() =>
    new Date().toLocaleDateString('en-ZA', { weekday: 'long', day: 'numeric', month: 'long' }),
  );
  const dash = useQuery({
    throwOnError: false, // shows its own message when this fails
    queryKey: ['dashboard', view, company],
    queryFn: () => getJson<Dashboard>(`dashboard?${q}`),
  });
  const d = dash.data;
  const firstName = me.data?.user.name.split(' ')[0];

  if (dash.error) {
    return (
      <EmptyState
        icon={CircleCheckBigIcon}
        title="No dashboard yet"
        message="There’s no dashboard for your role yet. Your jobs are under Jobs."
      />
    );
  }
  if (!d) {
    // Greet at once and show where things will be while the numbers arrive (Sprint 26D).
    return (
      <div className="mx-auto flex max-w-5xl flex-col gap-5">
        <h1 className="text-2xl font-bold">{firstName ? `Hello, ${firstName}` : 'Home'}</h1>
        <div role="status" aria-label="Loading" className="grid gap-3 sm:grid-cols-3">
          {[0, 1, 2].map((i) => (
            <div key={i} className="h-24 animate-pulse rounded-xl bg-border/50" />
          ))}
          <div className="h-56 animate-pulse rounded-xl bg-border/40 sm:col-span-3" />
        </div>
      </div>
    );
  }
  if (isSimple(me.data) && d.view === 'me')
    return <StaffHome d={d} firstName={firstName} today={today} />;
  const set = (next: Record<string, string | null>) => {
    const p = new URLSearchParams(params);
    for (const [k, v] of Object.entries(next)) {
      if (v) p.set(k, v);
      else p.delete(k);
    }
    setParams(p);
  };

  return (
    <div className="mx-auto flex max-w-5xl flex-col gap-5">
      <GoLiveBanner />
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="text-2xl font-bold">{firstName ? `Hello, ${firstName}` : 'Home'}</h1>
          <p className="text-sm text-text-muted">{today}</p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          {d.views.length > 1 ? (
            <div
              role="tablist"
              aria-label="Dashboard"
              className="flex gap-1 rounded-md border border-border bg-surface p-1"
            >
              {d.views.map((v) => (
                <button
                  key={v}
                  role="tab"
                  aria-selected={d.view === v}
                  onClick={() => set({ view: v, company: null })}
                  className={`min-h-9 rounded px-3 text-sm font-semibold ${d.view === v ? 'bg-brand text-brand-contrast' : ''}`}
                >
                  {viewLabel[v]}
                </button>
              ))}
            </div>
          ) : null}
          {d.view !== 'me' && d.companies.length > 1 ? (
            <label className="flex items-center gap-2 text-sm">
              <span className="font-semibold">Company</span>
              <select
                value={d.company_id ?? ''}
                onChange={(e) => set({ company: e.target.value || null, view: d.view })}
                className="min-h-9 rounded-md border border-border bg-surface px-2"
              >
                {d.view === 'group' ? <option value="">All companies</option> : null}
                {d.companies.map((c) => (
                  <option key={c.id} value={c.id}>
                    {c.name}
                  </option>
                ))}
              </select>
            </label>
          ) : null}
        </div>
      </div>
      <HubToCheck />
      <FirstSteps companyId={company} />
      <RoleNumbers companyId={company} />
      <MoreNumbers>
        <IndustryNumbers companyId={company} />
      </MoreNumbers>

      {d.view === 'me' ? (
        <>
          <Tiles d={d} />
          <div className="rounded-lg border border-border bg-surface p-4 shadow-sm">
            <TrendChart points={d.trend ?? []} title={trendTitle(d.view)} />
          </div>
          <div className="grid gap-4 md:grid-cols-2">
            <JobList title="Late" jobs={d.overdue} empty="Nothing late. Well done." />
            <JobList title="Due today" jobs={d.due_today} empty="Nothing else due today." />
          </div>
          <ApprovalsCard items={d.approvals?.items} />
        </>
      ) : null}

      {d.view === 'team' ? (
        <>
          <Tiles d={d} />
          <div className="rounded-lg border border-border bg-surface p-4 shadow-sm">
            <TrendChart points={d.trend ?? []} title={trendTitle(d.view)} />
          </div>
          <div className="grid gap-4 md:grid-cols-2">
            <Card title="Who has what">
              <BarList
                title="Open jobs per person (tap one to see their jobs)"
                unit="open jobs"
                onPick={(key) => {
                  const who = (d.people ?? []).find((p) => (p.owner_id ?? 'none') === key);
                  navigate(
                    `/jobs?${new URLSearchParams({ layout: 'list', owner: key, ...(who && key !== 'none' ? { owner_name: who.name } : {}) })}`,
                  );
                }}
                rows={(d.people ?? []).map((p) => ({
                  key: p.owner_id ?? 'none',
                  label: p.name,
                  value: p.open,
                  alert: p.overdue > 0 ? `${p.overdue} late` : undefined,
                }))}
              />
            </Card>
            <JobList
              title="Over time target"
              jobs={d.late}
              empty="Nothing over its time target."
              late
            />
          </div>
          <JobList
            title="Nobody has these yet"
            jobs={d.unassigned}
            empty="Every job has an owner."
          />
        </>
      ) : null}

      {d.view === 'company' ? (
        <>
          <Tiles d={d} />
          <div className="rounded-lg border border-border bg-surface p-4 shadow-sm">
            <TrendChart points={d.trend ?? []} title={trendTitle(d.view)} />
          </div>
          <div className="grid gap-4 md:grid-cols-2">
            <JobList
              title="Over time target"
              jobs={d.late}
              empty="Nothing over its time target."
              late
            />
            <Card title="This week">
              <dl className="grid grid-cols-[1fr_auto] gap-y-1 text-sm">
                <dt>New jobs</dt>
                <dd className="font-semibold">{d.jobs.created_7d}</dd>
                <dt>Finished</dt>
                <dd className="font-semibold">{d.jobs.done_7d}</dd>
                <dt>Late now</dt>
                <dd className="font-semibold">{d.jobs.overdue}</dd>
                <dt>Out for signature</dt>
                <dd className="font-semibold">{d.documents?.out_for_signature ?? 0}</dd>
                <dt>Messages waiting over a day</dt>
                <dd className="font-semibold">{d.inbox?.waiting_over_day ?? 0}</dd>
              </dl>
            </Card>
          </div>
        </>
      ) : null}

      {d.view === 'group' ? (
        <>
          <Tiles d={d} />
          <div className="rounded-lg border border-border bg-surface p-4 shadow-sm">
            <TrendChart points={d.trend ?? []} title={trendTitle(d.view)} />
          </div>
          <Card title="Companies">
            <BarList
              title="Open jobs per company (tap one to see it on its own)"
              unit="open jobs"
              onPick={(id) => set({ company: id, view: 'group' })}
              rows={(d.companies_table ?? []).map((r) => ({
                key: r.company_id,
                label: r.name,
                value: r.open,
                alert: r.overdue > 0 ? `${r.overdue} late` : undefined,
                note: r.met_rate !== null ? `${r.met_rate}% on time` : undefined,
              }))}
            />
            <div className="mt-5 hidden overflow-x-auto md:block">
              <table className="w-full text-sm">
                <thead className="text-left text-text-muted">
                  <tr>
                    {[
                      'Company',
                      'Open',
                      'Due today',
                      'Late',
                      'Over time target',
                      'On time (30 days)',
                      'Approvals waiting',
                      'Finished this week',
                    ].map((h, i) => (
                      <th key={h} className={`py-1 font-semibold ${i > 0 ? 'text-right' : ''}`}>
                        {h}
                      </th>
                    ))}
                  </tr>
                </thead>
                <tbody>
                  {d.companies_table?.map((r) => (
                    <tr key={r.company_id} className="border-t border-border">
                      <td className="py-2">
                        <button
                          className="font-semibold hover:underline"
                          onClick={() => set({ company: r.company_id, view: 'group' })}
                        >
                          {r.name}
                        </button>
                      </td>
                      <td className="py-2 text-right">{r.open}</td>
                      <td className="py-2 text-right">{r.due_today}</td>
                      <td className={`py-2 text-right ${r.overdue > 0 ? 'text-danger' : ''}`}>
                        {r.overdue}
                      </td>
                      <td className="py-2 text-right">
                        {r.late > 0 ? (
                          <StatusBadge status="escalated" label={String(r.late)} />
                        ) : (
                          '0'
                        )}
                      </td>
                      <td className="py-2 text-right">{rate(r.met_rate)}</td>
                      <td className="py-2 text-right">{r.approvals_pending}</td>
                      <td className="py-2 text-right">{r.done_7d}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </Card>
          <div className="grid gap-4 md:grid-cols-2">
            <JobList
              title="Over time target"
              jobs={d.late}
              empty="Nothing over its time target."
              late
            />
            <ApprovalsCard items={d.approvals_for_me?.items} />
          </div>
        </>
      ) : null}
    </div>
  );
}

function ApprovalsCard({
  items,
}: {
  items:
    { id: string; title: string; amount_text: string; requested_by: string | null }[] | undefined;
}) {
  return (
    <Card title="Waiting for my approval">
      {items && items.length > 0 ? (
        <ul className="flex flex-col divide-y divide-border text-sm">
          {items.map((a) => (
            <li key={a.id} className="flex items-center justify-between gap-2 py-2">
              <Link to={`/approvals/${a.id}`} className="font-semibold hover:underline">
                {a.title}
              </Link>
              <span className="text-text-muted">
                {a.amount_text} · {a.requested_by}
              </span>
            </li>
          ))}
        </ul>
      ) : (
        <p className="text-sm text-text-muted">Nothing waiting for you.</p>
      )}
    </Card>
  );
}

function greet(): string {
  const h = new Date().getHours();
  return h < 12 ? 'Good morning' : h < 17 ? 'Good afternoon' : 'Good evening';
}

/** The other numbers on Home, folded away until wanted (Sprint 57B); remembered here. */
function MoreNumbers({ children }: { children: React.ReactNode }) {
  const [open, setOpen] = useState(() => {
    try {
      return window.localStorage.getItem('uwh.home.more') === 'open';
    } catch {
      return false;
    }
  });
  const toggle = () => {
    setOpen((o) => {
      try {
        window.localStorage.setItem('uwh.home.more', o ? 'closed' : 'open');
      } catch {
        // Storage can be blocked; the fold still works.
      }
      return !o;
    });
  };
  return (
    <div className="flex flex-col gap-4">
      <button
        type="button"
        aria-expanded={open}
        onClick={toggle}
        className="flex items-center gap-2 self-start text-sm font-semibold text-text-muted hover:text-text"
      >
        <ChevronDown
          aria-hidden
          className={`h-4 w-4 transition-transform ${open ? '' : '-rotate-90'}`}
        />
        {open ? 'Fewer numbers' : 'More numbers'}
      </button>
      {open ? children : null}
    </div>
  );
}

/** A staff member's day (Sprint 57B): today's jobs with one button each, and two quick actions. */
function StaffHome({ d, firstName, today }: { d: Dashboard; firstName?: string; today: string }) {
  const jobs = [...(d.overdue ?? []), ...(d.due_today ?? [])];
  const lateIds = new Set((d.overdue ?? []).map((j) => j.id));
  return (
    <div className="mx-auto flex max-w-5xl flex-col gap-5">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="text-2xl font-bold">
            {greet()}
            {firstName ? `, ${firstName}` : ''}
          </h1>
          <p className="text-sm text-text-muted">
            {today} ·{' '}
            {jobs.length === 0
              ? 'nothing due today'
              : `${jobs.length} ${jobs.length === 1 ? 'job' : 'jobs'} today`}
          </p>
        </div>
        <div className="flex flex-wrap gap-2">
          <Link
            to="/time"
            className="inline-flex min-h-11 items-center gap-2 rounded-md border border-border bg-surface px-4 text-sm font-semibold hover:bg-background"
          >
            <Timer aria-hidden className="h-4 w-4" /> Start timer
          </Link>
          <Link
            to="/expenses"
            className="inline-flex min-h-11 items-center gap-2 rounded-md bg-brand px-4 text-sm font-semibold text-brand-contrast hover:opacity-90"
          >
            <Camera aria-hidden className="h-4 w-4" /> Claim an expense
          </Link>
        </div>
      </div>
      <div className="grid gap-4 lg:grid-cols-[1.5fr_1fr]">
        <Card title="Today’s jobs">
          {jobs.length === 0 ? (
            <p className="text-sm text-text-muted">
              Nothing due today. Your other jobs are under My work.
            </p>
          ) : (
            <ul className="flex flex-col divide-y divide-border">
              {jobs.map((j, i) => (
                <li key={j.id} className="flex items-center gap-3 py-3">
                  <span
                    className={`shrink-0 rounded-full px-2 text-xs font-semibold ${lateIds.has(j.id) ? 'bg-red-100 text-danger' : 'bg-amber-100 text-warning'}`}
                  >
                    {lateIds.has(j.id) ? 'Late' : 'Today'}
                  </span>
                  <span className="min-w-0 flex-1">
                    <span className="block truncate text-sm font-semibold">{j.title}</span>
                    <span className="block text-xs text-text-muted">
                      {j.reference} · {due(j.due_at)}
                    </span>
                  </span>
                  <Link
                    to={`/jobs/${j.id}`}
                    className={`shrink-0 rounded-md px-3 py-1.5 text-sm font-semibold ${i === 0 ? 'bg-brand text-brand-contrast' : 'border border-border hover:bg-background'}`}
                  >
                    {i === 0 ? 'Start' : 'Open'}
                  </Link>
                </li>
              ))}
            </ul>
          )}
        </Card>
        <div className="flex flex-col gap-4">
          <Card title="This week">
            <dl className="grid grid-cols-2 gap-3">
              <div>
                <dd className="text-2xl font-bold tabular-nums">{d.jobs.open}</dd>
                <dt className="text-xs text-text-muted">open jobs</dt>
              </div>
              <div>
                <dd className="text-2xl font-bold tabular-nums">{d.jobs.done_7d}</dd>
                <dt className="text-xs text-text-muted">finished</dt>
              </div>
            </dl>
          </Card>
          <ApprovalsCard items={d.approvals?.items} />
        </div>
      </div>
    </div>
  );
}

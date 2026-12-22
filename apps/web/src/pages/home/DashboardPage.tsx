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
  UserX,
  type LucideIcon,
} from 'lucide-react';
import { Link, useSearchParams } from 'react-router';
import { useQuery } from '@tanstack/react-query';
import { Card, EmptyState, StatusBadge } from '../../components/ui';
import { useMe } from '../../lib/api';
import { getJson } from '../../lib/jobs';
import { viewLabel, type Dashboard, type DashboardView, type JobLine } from '../../lib/home';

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

/** Home: the dashboard for your role, with a company filter where it helps. */
export function DashboardPage() {
  const me = useMe();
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
  if (!d) return <p className="text-text-muted">Loading…</p>;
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

      {d.view === 'me' ? (
        <>
          <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
            <Tile label="Due today" value={d.jobs.due_today} to="/jobs?owner=me&due=today" />
            <Tile
              label="Late"
              value={d.jobs.overdue}
              tone={d.jobs.overdue > 0 ? 'danger' : undefined}
              to="/jobs?owner=me&due=overdue"
            />
            <Tile
              label="Over time target"
              value={d.time_targets.late}
              tone={d.time_targets.late > 0 ? 'danger' : undefined}
            />
            <Tile
              label="Waiting for my approval"
              value={d.approvals?.count ?? 0}
              tone={(d.approvals?.count ?? 0) > 0 ? 'warning' : undefined}
              to="/approvals"
            />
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
          <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
            <Tile label="Open jobs" value={d.jobs.open} />
            <Tile
              label="Nobody has these yet"
              value={d.jobs.unassigned}
              tone={d.jobs.unassigned > 0 ? 'warning' : undefined}
            />
            <Tile
              label="Over time target"
              value={d.time_targets.late}
              tone={d.time_targets.late > 0 ? 'danger' : undefined}
            />
            <Tile label="Messages without an owner" value={d.inbox?.unassigned ?? 0} to="/inbox" />
          </div>
          <div className="grid gap-4 md:grid-cols-2">
            <Card title="Who has what">
              <table className="w-full text-sm">
                <thead className="text-left text-text-muted">
                  <tr>
                    <th className="py-1 font-semibold">Person</th>
                    <th className="py-1 text-right font-semibold">Open</th>
                    <th className="py-1 text-right font-semibold">Late</th>
                  </tr>
                </thead>
                <tbody>
                  {d.people?.map((p) => (
                    <tr key={p.owner_id ?? 'none'} className="border-t border-border">
                      <td className="py-1.5">{p.name}</td>
                      <td className="py-1.5 text-right">{p.open}</td>
                      <td
                        className={`py-1.5 text-right ${p.overdue > 0 ? 'font-semibold text-danger' : ''}`}
                      >
                        {p.overdue}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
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
          <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
            <Tile label="Open jobs" value={d.jobs.open} />
            <Tile label="Finished this week" value={d.jobs.done_7d} tone="success" />
            <Tile label="On time (30 days)" value={rate(d.time_targets.met_rate)} />
            <Tile
              label="Approvals waiting"
              value={d.approvals?.pending ?? 0}
              tone={(d.approvals?.pending ?? 0) > 0 ? 'warning' : undefined}
              to="/approvals?show=all"
            />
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
          <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
            <Tile label="Open jobs" value={d.jobs.open} />
            <Tile
              label="Over time target"
              value={d.time_targets.late}
              tone={d.time_targets.late > 0 ? 'danger' : undefined}
            />
            <Tile label="On time (30 days)" value={rate(d.time_targets.met_rate)} />
            <Tile
              label="Waiting for my approval"
              value={d.approvals_for_me?.count ?? 0}
              tone={(d.approvals_for_me?.count ?? 0) > 0 ? 'warning' : undefined}
              to="/approvals"
            />
          </div>
          <Card title="Companies">
            <div className="overflow-x-auto">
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

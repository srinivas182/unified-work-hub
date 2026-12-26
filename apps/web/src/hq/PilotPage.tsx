import { useState } from 'react';
import { Link } from 'react-router';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import {
  CalendarClock,
  Clock,
  Flag,
  MessageSquareWarning,
  Plus,
  Rocket,
  Users,
} from 'lucide-react';
import { Button, Card, EmptyState } from '../components/ui';
import { FormMessage } from '../pages/auth/AuthLayout';
import { useSubmit } from '../lib/forms';
import { useDebounced } from '../lib/useDebounced';
import { hq, type Customer } from './client';
import { useHqCan } from './hooks';
import { healthDot, type Health } from './pilot';

interface PilotRow {
  id: string;
  name: string | null;
  stage: 'setup' | 'ready' | 'live' | null;
  cell: string | null;
  contact: string | null;
  started_on: string;
  went_live_on: string | null;
  days_live: number | null;
  health: { on: string; health: Health }[];
  last_check_in: string | null;
  next_check_in: string;
  check_in_due: boolean;
  open_actions: number;
  feedback_open: number;
  feedback_waiting: number;
}

interface Board {
  summary: {
    customers: number;
    live: number;
    days_live_avg: number | null;
    check_ins_due: number;
    feedback_waiting: number;
    red: number;
  };
  customers: PilotRow[];
  feedback: {
    id: string;
    kind: string;
    title: string;
    status: string;
    workspace: string | null;
    created_at: string;
    waiting: boolean;
  }[];
}

const stageWords = { setup: 'Setting up', ready: 'Ready', live: 'Live' } as const;
const day = (d: string) =>
  new Date(`${d}T12:00:00`).toLocaleDateString('en-ZA', { day: 'numeric', month: 'short' });
const ago = (iso: string) => {
  const h = Math.max(1, Math.round((Date.now() - new Date(iso).getTime()) / 3_600_000));
  return h < 48 ? `${h} h` : `${Math.round(h / 24)} days`;
};

/**
 * HQ → Pilot (Sprint 49B, ADR-0142): every pilot customer at a glance (stage, days live,
 * health over the weekly check-ins, check-ins due, open actions) and the pilot's feedback,
 * oldest unanswered first, against a one-working-day answer target.
 */
export function PilotPage() {
  const board = useQuery({
    queryKey: ['hq-pilot'],
    queryFn: () => hq<{ data: Board }>('GET', 'pilot'),
  });
  const canManage = useHqCan('pilot.manage');
  const b = board.data?.data;

  return (
    <div className="flex flex-col gap-5">
      <header className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="flex items-center gap-2 text-2xl font-semibold">
            <Flag aria-hidden className="h-6 w-6 text-brand" /> Pilot
          </h1>
          <p className="text-sm text-text-muted">
            Weekly check-ins, how each customer is doing, and their feedback.
          </p>
        </div>
        {canManage ? <AddToPilot /> : null}
      </header>

      {b ? (
        <>
          <div className="grid grid-cols-2 gap-3 md:grid-cols-5">
            <Kpi icon={Users} label="In the pilot" value={b.summary.customers} />
            <Kpi icon={Rocket} label="Live" value={b.summary.live} />
            <Kpi
              icon={Clock}
              label="Days live, on average"
              value={b.summary.days_live_avg ?? '—'}
            />
            <Kpi
              icon={CalendarClock}
              label="Check-ins due"
              value={b.summary.check_ins_due}
              warn={b.summary.check_ins_due > 0}
            />
            <Kpi
              icon={MessageSquareWarning}
              label="Feedback waiting over a day"
              value={b.summary.feedback_waiting}
              warn={b.summary.feedback_waiting > 0}
            />
          </div>

          {b.customers.length === 0 ? (
            <EmptyState
              icon={Flag}
              title="No one in the pilot yet"
              message="Add the pilot customers to follow their go-live and weekly check-ins here."
            />
          ) : (
            <ul className="grid gap-3 lg:grid-cols-3" aria-label="Pilot customers">
              {b.customers.map((c) => (
                <li
                  key={c.id}
                  className="flex flex-col gap-3 rounded-xl border border-border bg-surface p-4 text-sm"
                >
                  <div className="flex items-start gap-2">
                    <Link
                      to={`/customers/${c.id}`}
                      className="flex-1 text-base font-semibold hover:underline"
                    >
                      {c.name ?? 'Workspace'}
                    </Link>
                    {c.stage ? (
                      <span
                        className={`rounded-full px-2 py-0.5 text-xs font-semibold ${
                          c.stage === 'live'
                            ? 'bg-emerald-100 text-emerald-900 dark:bg-emerald-950 dark:text-emerald-200'
                            : 'bg-amber-100 text-amber-900 dark:bg-amber-950 dark:text-amber-200'
                        }`}
                      >
                        {stageWords[c.stage]}
                      </span>
                    ) : null}
                  </div>
                  <p className="text-text-muted">
                    {c.days_live !== null
                      ? `Live ${c.days_live} ${c.days_live === 1 ? 'day' : 'days'} (since ${day(c.went_live_on!)})`
                      : `In the pilot since ${day(c.started_on)}`}
                    {c.contact ? ` · ${c.contact}` : ''}
                  </p>
                  <div className="flex items-center gap-2">
                    <span className="text-xs text-text-muted">Health</span>
                    <span
                      className="flex gap-1"
                      aria-label={`Health over the last check-ins: ${c.health.map((h) => h.health).join(', ') || 'none yet'}`}
                    >
                      {c.health.length > 0 ? (
                        c.health.map((h) => (
                          <span
                            key={h.on}
                            title={`${day(h.on)}: ${h.health}`}
                            className={`h-3 w-3 rounded-full ${healthDot[h.health]}`}
                          />
                        ))
                      ) : (
                        <span className="text-xs text-text-muted">no check-ins yet</span>
                      )}
                    </span>
                  </div>
                  <dl className="grid grid-cols-3 gap-2 text-center">
                    <Stat
                      label="Next check-in"
                      value={day(c.next_check_in)}
                      warn={c.check_in_due}
                    />
                    <Stat label="Open actions" value={String(c.open_actions)} />
                    <Stat
                      label="Feedback"
                      value={`${c.feedback_open}${c.feedback_waiting > 0 ? ` (${c.feedback_waiting} late)` : ''}`}
                      warn={c.feedback_waiting > 0}
                    />
                  </dl>
                </li>
              ))}
            </ul>
          )}

          <Card title="Pilot feedback">
            {b.feedback.length === 0 ? (
              <p className="text-sm text-text-muted">
                Nothing waiting. Ideas and issues from pilot customers appear here first.
              </p>
            ) : (
              <ul className="flex flex-col divide-y divide-border text-sm">
                {b.feedback.map((f) => (
                  <li key={f.id} className="flex items-center gap-3 py-2">
                    <span
                      className={`h-2 w-2 shrink-0 rounded-full ${f.waiting ? 'bg-red-500' : 'bg-slate-300'}`}
                      aria-hidden
                    />
                    <span className="flex-1">
                      <span className="font-medium">{f.title}</span>
                      <span className="block text-xs text-text-muted">
                        {f.workspace} · {f.kind === 'issue' ? 'Issue' : 'Idea'} ·{' '}
                        {ago(f.created_at)} ago
                        {f.waiting ? ' · answer today' : ''}
                      </span>
                    </span>
                    <Link to="/feedback" className="text-xs font-semibold text-brand">
                      Answer
                    </Link>
                  </li>
                ))}
              </ul>
            )}
          </Card>
        </>
      ) : (
        <div
          role="status"
          aria-label="Loading"
          className="h-64 animate-pulse rounded-xl bg-border/40"
        />
      )}
    </div>
  );
}

function Kpi({
  icon: Icon,
  label,
  value,
  warn,
}: {
  icon: typeof Flag;
  label: string;
  value: number | string;
  warn?: boolean;
}) {
  return (
    <div className="flex items-start justify-between rounded-xl border border-border bg-surface p-4">
      <div>
        <p className={`text-3xl font-bold ${warn ? 'text-red-600 dark:text-red-400' : ''}`}>
          {value}
        </p>
        <p className="text-sm text-text-muted">{label}</p>
      </div>
      <span className="grid h-9 w-9 place-items-center rounded-lg bg-brand/10 text-brand">
        <Icon aria-hidden className="h-5 w-5" />
      </span>
    </div>
  );
}

function Stat({ label, value, warn }: { label: string; value: string; warn?: boolean }) {
  return (
    <div className="rounded-md bg-slate-50 p-2 dark:bg-slate-900">
      <dt className="text-xs text-text-muted">{label}</dt>
      <dd className={`font-semibold ${warn ? 'text-red-600 dark:text-red-400' : ''}`}>{value}</dd>
    </div>
  );
}

function AddToPilot() {
  const [open, setOpen] = useState(false);
  const [q, setQ] = useState('');
  const [contact, setContact] = useState('');
  const term = useDebounced(q, 250);
  const form = useSubmit();
  const queryClient = useQueryClient();
  const found = useQuery({
    queryKey: ['hq-customers', term],
    queryFn: () => hq<{ data: Customer[] }>('GET', `customers?q=${encodeURIComponent(term)}`),
    enabled: open && term.length >= 2,
  });

  async function add(id: string) {
    const ok = await form.run(async () => {
      await hq('POST', 'pilot', { group_id: id, contact: contact || null });
      return true;
    });
    if (ok) {
      setOpen(false);
      setQ('');
      setContact('');
      await queryClient.invalidateQueries({ queryKey: ['hq-pilot'] });
    }
  }

  if (!open) {
    return (
      <Button variant="secondary" onClick={() => setOpen(true)}>
        <Plus aria-hidden className="h-4 w-4" /> Add to the pilot
      </Button>
    );
  }
  return (
    <div className="flex w-full max-w-md flex-col gap-2 rounded-lg border border-border bg-surface p-3 text-sm">
      <input
        autoFocus
        aria-label="Find a customer"
        placeholder="Find a customer"
        className="min-h-10 rounded-md border border-border px-2"
        value={q}
        onChange={(e) => setQ(e.target.value)}
      />
      <input
        aria-label="Who we talk to"
        placeholder="Who we talk to (optional)"
        className="min-h-10 rounded-md border border-border px-2"
        value={contact}
        onChange={(e) => setContact(e.target.value)}
      />
      <ul className="flex flex-col">
        {(found.data?.data ?? []).slice(0, 6).map((c) => (
          <li key={c.id}>
            <button
              type="button"
              className="flex min-h-10 w-full items-center justify-between rounded px-2 text-left hover:bg-slate-50 dark:hover:bg-slate-900"
              onClick={() => void add(c.id)}
            >
              <span>{c.name ?? c.slug}</span>
              <span className="text-xs text-text-muted">{c.cell}</span>
            </button>
          </li>
        ))}
      </ul>
      <FormMessage message={form.message} />
      <Button variant="ghost" className="self-start" onClick={() => setOpen(false)}>
        Cancel
      </Button>
    </div>
  );
}

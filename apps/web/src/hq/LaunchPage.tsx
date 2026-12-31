import { useState } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import {
  Activity,
  AlertTriangle,
  CheckCircle2,
  Circle,
  CreditCard,
  DoorOpen,
  Headset,
  MessageSquareWarning,
  PartyPopper,
  Server,
  UserPlus,
  Users,
  type LucideIcon,
} from 'lucide-react';
import { Button, Card } from '../components/ui';
import { FormMessage } from '../pages/auth/AuthLayout';
import { useSubmit } from '../lib/forms';
import { hq } from './client';
import { useHqCan, useHqMe } from './hooks';

interface Person {
  id: string;
  name: string;
}

interface RotaDay {
  date: string;
  weekday: string;
  primary: Person | null;
  backup: Person | null;
  note: string | null;
}

interface LaunchState {
  launched_at: string | null;
  launched_by: string | null;
  sign_ups: 'open' | 'waitlist';
  safeguards_required: boolean;
  preflight: { key: string; label: string; detail: string; done: boolean }[];
  ready: boolean;
  monitoring: Record<string, number | null>;
  on_duty: { primary: string; backup: string | null } | null;
  rota: RotaDay[];
  staff: Person[];
}

const watch: { key: string; label: string; icon: LucideIcon; bad?: boolean }[] = [
  { key: 'sign_ups_today', label: 'Sign-ups today', icon: UserPlus },
  { key: 'sign_ups_7d', label: 'Sign-ups, last 7 days', icon: Users },
  { key: 'trials_running', label: 'Free trials running', icon: PartyPopper },
  { key: 'payments_failing', label: 'Payments failing', icon: CreditCard, bad: true },
  { key: 'incidents_open', label: 'Incidents open', icon: AlertTriangle, bad: true },
  {
    key: 'feedback_waiting',
    label: 'Feedback waiting over a day',
    icon: MessageSquareWarning,
    bad: true,
  },
  { key: 'cells_not_reporting', label: 'Workspaces not reporting', icon: Server, bad: true },
];

/**
 * HQ → Launch (Sprint 52, ADR-0145): open the doors in one step, a brake for sign-ups,
 * the numbers to watch closely after launch, and the support rota.
 */
export function LaunchPage() {
  const state = useQuery({
    queryKey: ['hq-launch'],
    queryFn: () => hq<{ data: LaunchState }>('GET', 'launch'),
    refetchInterval: 60_000,
  });
  const me = useHqMe();
  const canManage = useHqCan('platform.manage');
  const isOwner = me.data?.data.role === 'owner';
  const queryClient = useQueryClient();
  const form = useSubmit();
  const [override, setOverride] = useState('');
  const s = state.data?.data;

  async function run(fn: () => Promise<unknown>) {
    const ok = await form.run(async () => {
      await fn();
      return true;
    });
    if (ok) await queryClient.invalidateQueries({ queryKey: ['hq-launch'] });
  }

  if (!s)
    return (
      <div
        role="status"
        aria-label="Loading"
        className="h-64 animate-pulse rounded-xl bg-border/40"
      />
    );

  return (
    <div className="flex flex-col gap-5">
      <header className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="flex items-center gap-2 text-2xl font-semibold">
            <DoorOpen aria-hidden className="h-6 w-6 text-brand" /> Open the doors
          </h1>
          <p className="text-sm text-text-muted">
            {s.launched_at
              ? `Open to South African businesses since ${new Date(s.launched_at).toLocaleDateString('en-ZA', { day: 'numeric', month: 'long', year: 'numeric' })} (${s.launched_by}).`
              : 'Open the doors once everything below is ready.'}
          </p>
        </div>
        <div className="flex items-center gap-2 rounded-full border border-border bg-surface px-3 py-1.5 text-sm">
          <Headset aria-hidden className="h-4 w-4 text-brand" />
          {s.on_duty ? (
            <span>
              On duty today: <strong>{s.on_duty.primary}</strong>
              {s.on_duty.backup ? ` · backup ${s.on_duty.backup}` : ''}
            </span>
          ) : (
            <span className="text-amber-700 dark:text-amber-300">Nobody on the rota today</span>
          )}
        </div>
      </header>

      <div className="grid gap-4 lg:grid-cols-[1.2fr_1fr]">
        <Card title={s.launched_at ? 'Launched' : 'Before opening'}>
          <div className="flex flex-col gap-3 text-sm">
            <ul className="flex flex-col gap-2" aria-label="Pre-flight">
              {s.preflight.map((p) => (
                <li key={p.key} className="flex items-start gap-2">
                  {p.done ? (
                    <CheckCircle2
                      aria-hidden
                      className="mt-0.5 h-4 w-4 shrink-0 text-emerald-600"
                    />
                  ) : (
                    <Circle aria-hidden className="mt-0.5 h-4 w-4 shrink-0 text-text-muted" />
                  )}
                  <span>
                    <span className="font-medium">{p.label}</span>
                    <span className="sr-only">: {p.done ? 'ready' : 'not yet'}</span>
                    <span className="block text-xs text-text-muted">{p.detail}</span>
                  </span>
                </li>
              ))}
            </ul>
            {!s.launched_at && canManage ? (
              <div className="flex flex-col gap-2 border-t border-border pt-3">
                {!s.ready && isOwner ? (
                  <label className="flex flex-col gap-1">
                    <span className="text-xs">
                      Opening before everything is ready? Say why (owners only).
                    </span>
                    <textarea
                      rows={2}
                      className="rounded-md border border-border p-2"
                      value={override}
                      onChange={(e) => setOverride(e.target.value)}
                    />
                  </label>
                ) : null}
                <Button
                  className="self-start"
                  disabled={!s.ready && !(isOwner && override.trim().length >= 20)}
                  loading={form.busy}
                  onClick={() =>
                    void run(() =>
                      hq('POST', 'launch/open', { override: s.ready ? null : override }),
                    )
                  }
                >
                  <DoorOpen aria-hidden className="h-4 w-4" /> Open the doors
                </Button>
                <p className="text-xs text-text-muted">
                  Opens self sign-up, starts free trials and sends new sign-ups only to cells with
                  every hosting safeguard confirmed.
                </p>
              </div>
            ) : null}
            <FormMessage message={form.message} />
          </div>
        </Card>

        <Card title="Sign-ups">
          <div className="flex flex-col gap-3 text-sm">
            <p className="flex items-center gap-2">
              <span
                className={`h-3 w-3 rounded-full ${s.sign_ups === 'open' ? 'bg-emerald-500' : 'bg-amber-400'}`}
                aria-hidden
              />
              {s.sign_ups === 'open'
                ? 'Open: anyone can sign up on the website.'
                : 'Waitlist: the website asks people to WhatsApp us.'}
            </p>
            <p className="text-xs text-text-muted">
              {s.safeguards_required
                ? 'New sign-ups only go to cells with every hosting safeguard confirmed.'
                : 'Sign-ups go to the open cell with most room.'}
            </p>
            {canManage ? (
              <Button
                variant={s.sign_ups === 'open' ? 'danger' : 'secondary'}
                className="self-start"
                onClick={() =>
                  void run(() =>
                    hq('PUT', 'launch/sign-ups', {
                      mode: s.sign_ups === 'open' ? 'waitlist' : 'open',
                    }),
                  )
                }
              >
                {s.sign_ups === 'open' ? 'Pause sign-ups (waitlist)' : 'Open sign-ups'}
              </Button>
            ) : null}
          </div>
        </Card>
      </div>

      <section aria-label="Watch closely" className="flex flex-col gap-2">
        <h2 className="flex items-center gap-2 text-lg font-semibold">
          <Activity aria-hidden className="h-5 w-5 text-brand" /> Watch closely
        </h2>
        <div className="grid grid-cols-2 gap-3 md:grid-cols-4 xl:grid-cols-7">
          {watch.map((w) => {
            const v = s.monitoring[w.key] ?? 0;
            const alarm = w.bad && v > 0;
            const Icon = w.icon;
            return (
              <div
                key={w.key}
                className={`flex flex-col gap-1 rounded-xl border p-3 ${alarm ? 'border-red-300 bg-red-50 dark:border-red-900 dark:bg-red-950/40' : 'border-border bg-surface'}`}
              >
                <Icon aria-hidden className={`h-4 w-4 ${alarm ? 'text-red-600' : 'text-brand'}`} />
                <p
                  className={`text-2xl font-bold ${alarm ? 'text-red-700 dark:text-red-300' : ''}`}
                >
                  {v}
                </p>
                <p className="text-xs text-text-muted">{w.label}</p>
              </div>
            );
          })}
        </div>
      </section>

      <Rota days={s.rota} people={s.staff} />
    </div>
  );
}

function Rota({ days, people }: { days: RotaDay[]; people: Person[] }) {
  const canEdit = useHqCan('pilot.manage');
  const queryClient = useQueryClient();
  const form = useSubmit();

  async function set(date: string, primary: string, backup: string | null) {
    const ok = await form.run(async () => {
      await hq('PUT', `launch/rota/${date}`, { primary_id: primary, backup_id: backup });
      return true;
    });
    if (ok) await queryClient.invalidateQueries({ queryKey: ['hq-launch'] });
  }

  return (
    <Card title="Support rota: the next two weeks">
      <div className="flex flex-col gap-2 text-sm">
        <ul className="grid gap-2 sm:grid-cols-2 lg:grid-cols-7" aria-label="Support rota">
          {days.map((d) => (
            <li
              key={d.date}
              className={`flex flex-col gap-1 rounded-md border p-2 ${d.primary ? 'border-border' : 'border-dashed border-amber-400'}`}
            >
              <span className="text-xs font-semibold">
                {d.weekday}{' '}
                {new Date(`${d.date}T12:00:00`).toLocaleDateString('en-ZA', {
                  day: 'numeric',
                  month: 'short',
                })}
              </span>
              {canEdit && people.length > 0 ? (
                <>
                  <select
                    aria-label={`On duty ${d.date}`}
                    className="min-h-9 rounded border border-border bg-surface px-1 text-xs"
                    value={d.primary?.id ?? ''}
                    onChange={(e) =>
                      e.target.value && void set(d.date, e.target.value, d.backup?.id ?? null)
                    }
                  >
                    <option value="">Who’s on duty?</option>
                    {people.map((p) => (
                      <option key={p.id} value={p.id}>
                        {p.name}
                      </option>
                    ))}
                  </select>
                  <select
                    aria-label={`Backup ${d.date}`}
                    disabled={!d.primary}
                    className="min-h-9 rounded border border-border bg-surface px-1 text-xs"
                    value={d.backup?.id ?? ''}
                    onChange={(e) =>
                      d.primary && void set(d.date, d.primary.id, e.target.value || null)
                    }
                  >
                    <option value="">No backup</option>
                    {people
                      .filter((p) => p.id !== d.primary?.id)
                      .map((p) => (
                        <option key={p.id} value={p.id}>
                          {p.name}
                        </option>
                      ))}
                  </select>
                </>
              ) : (
                <span className="text-xs">
                  {d.primary ? (
                    d.primary.name
                  ) : (
                    <span className="text-amber-700 dark:text-amber-300">Nobody yet</span>
                  )}
                  {d.backup ? <span className="text-text-muted"> · {d.backup.name}</span> : null}
                </span>
              )}
            </li>
          ))}
        </ul>
        <FormMessage message={form.message} />
      </div>
    </Card>
  );
}

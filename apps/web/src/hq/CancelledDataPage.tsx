import { useQuery, useQueryClient } from '@tanstack/react-query';
import { AlertTriangle, CalendarClock, CheckCircle2, Mail, Trash2 } from 'lucide-react';
import { createElement } from 'react';
import { useSubmit } from '../lib/forms';
import { FormMessage } from '../pages/auth/AuthLayout';
import { hq } from './client';

interface Workspace {
  group_id: string;
  name: string | null;
  cancelled_on: string | null;
  deletes_on: string | null;
  warned_on: string | null;
  final_on: string | null;
  deleted_at: string | null;
  state: 'waiting' | 'warned' | 'due' | 'kept' | 'deleted';
}

interface CancelledData {
  on: boolean;
  days: number;
  changed_at: string | null;
  workspaces: Workspace[];
}

const STATE: Record<Workspace['state'], { label: string; className: string }> = {
  waiting: { label: 'Waiting', className: 'bg-background text-text-muted' },
  warned: { label: 'Emailed', className: 'bg-warning/15 text-warning' },
  due: { label: 'Deletes tonight', className: 'bg-danger/10 text-danger' },
  kept: { label: 'Kept: switch is off', className: 'bg-background text-text-muted' },
  deleted: { label: 'Deleted', className: 'bg-success/10 text-success' },
};

const day = (d: string | null) =>
  d
    ? new Date(`${d.slice(0, 10)}T12:00:00`).toLocaleDateString('en-ZA', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
      })
    : '—';

/** Days since cancelling, out of the 90 (Sprint 53I). */
function daysIn(cancelled: string | null): number {
  if (!cancelled) return 0;
  return Math.max(
    0,
    Math.floor((Date.now() - new Date(`${cancelled}T00:00:00`).getTime()) / 86_400_000),
  );
}

/**
 * Cancelled workspaces (Sprint 53I, ADR-0149). One switch, on unless someone
 * turns it off: 90 days after a package is cancelled the workspace is deleted,
 * after an email about 30 days before and a last one 7 days before. Off,
 * nothing is emailed or deleted, and the page says what that means for POPIA.
 */
export function CancelledDataPage() {
  const queryClient = useQueryClient();
  const act = useSubmit();
  const data = useQuery({
    queryKey: ['hq-cancelled-data'],
    queryFn: async () => (await hq<{ data: CancelledData }>('GET', 'cancelled-data')).data,
  });
  const d = data.data;

  async function flip() {
    if (!d) return;
    const r = await act.run(() =>
      hq<{ data: CancelledData }>('PUT', 'cancelled-data', { on: !d.on }),
    );
    if (r) queryClient.setQueryData(['hq-cancelled-data'], r.data);
  }

  const counts = (d?.workspaces ?? []).reduce<Record<string, number>>(
    (a, w) => ({ ...a, [w.state]: (a[w.state] ?? 0) + 1 }),
    {},
  );
  const waiting = d ? d.workspaces.filter((w) => w.state !== 'deleted') : [];
  const deleted = d ? d.workspaces.filter((w) => w.state === 'deleted') : [];

  return (
    <div className="mx-auto flex max-w-4xl flex-col gap-5">
      <header>
        <h1 className="flex items-center gap-2 text-2xl font-bold">
          <Trash2 aria-hidden className="h-6 w-6" /> Cancelled workspaces
        </h1>
        <p className="text-sm text-text-muted">
          POPIA asks us not to keep personal information longer than we need it. When a package is
          cancelled, the workspace is deleted after {d?.days ?? 90} days. Invoices stay, because tax
          law asks us to keep them.
        </p>
      </header>

      {d ? (
        <>
          <section className="flex flex-col gap-3 rounded-lg border border-border bg-surface p-5">
            <div className="flex items-start justify-between gap-4">
              <div>
                <h2 id="switch-label" className="font-semibold">
                  Delete cancelled workspaces after {d.days} days
                </h2>
                <p className="text-sm text-text-muted">
                  The billing contact gets an email about 30 days before, and a last reminder 7 days
                  before. Choosing a package before the date stops it.
                </p>
              </div>
              <button
                type="button"
                role="switch"
                aria-checked={d.on}
                aria-labelledby="switch-label"
                disabled={act.busy}
                onClick={() => void flip()}
                className={`relative h-7 w-12 shrink-0 rounded-full transition disabled:opacity-50 ${d.on ? 'bg-brand' : 'bg-slate-300'}`}
              >
                <span
                  className={`absolute top-0.5 h-6 w-6 rounded-full bg-white shadow transition-all ${d.on ? 'left-[1.375rem]' : 'left-0.5'}`}
                />
              </button>
            </div>
            {d.on ? (
              <p className="flex items-center gap-2 text-sm text-success">
                <CheckCircle2 aria-hidden className="h-4 w-4" /> On. Checked every night at 03:10
                South African time.
              </p>
            ) : (
              <p
                role="status"
                className="flex items-start gap-2 rounded-md bg-warning/10 p-3 text-sm text-warning"
              >
                <AlertTriangle aria-hidden className="mt-0.5 h-4 w-4 shrink-0" />
                <span>
                  Off: cancelled workspaces are kept with no end date and nobody is emailed. Keep it
                  off only for a reason you can explain to the Information Regulator, such as a
                  legal hold. When you turn it back on, anyone past {d.days} days gets an email
                  first and is deleted 30 days later.
                </span>
              </p>
            )}
            <FormMessage message={act.message} />
          </section>

          <dl className="grid grid-cols-2 gap-3 md:grid-cols-4">
            {(
              [
                ['Waiting', (counts.waiting ?? 0) + (counts.kept ?? 0), CalendarClock],
                ['Emailed', counts.warned ?? 0, Mail],
                ['Deleting tonight', counts.due ?? 0, Trash2],
                ['Deleted', counts.deleted ?? 0, CheckCircle2],
              ] as const
            ).map(([label, n, icon]) => (
              <div key={label} className="rounded-lg border border-border bg-surface p-4">
                <dt className="flex items-center gap-2 text-sm text-text-muted">
                  {createElement(icon, { 'aria-hidden': true, className: 'h-4 w-4' })} {label}
                </dt>
                <dd className="text-2xl font-bold">{n}</dd>
              </div>
            ))}
          </dl>

          <section className="rounded-lg border border-border bg-surface">
            <h2 className="border-b border-border px-5 py-3 font-semibold">
              Waiting to be deleted
            </h2>
            {waiting.length === 0 ? (
              <p className="px-5 py-6 text-sm text-text-muted">
                No cancelled workspaces. Nothing to delete.
              </p>
            ) : (
              <ul className="divide-y divide-border">
                {waiting.map((w) => {
                  const n = Math.min(d.days, daysIn(w.cancelled_on));
                  return (
                    <li
                      key={w.group_id}
                      className="flex flex-col gap-2 px-5 py-4 md:flex-row md:items-center md:gap-6"
                    >
                      <div className="min-w-0 flex-1">
                        <p className="font-semibold">{w.name ?? 'Workspace'}</p>
                        <p className="text-sm text-text-muted">
                          Cancelled {day(w.cancelled_on)} · first email {day(w.warned_on)} · last
                          reminder {day(w.final_on)}
                        </p>
                        <div
                          role="meter"
                          aria-valuemin={0}
                          aria-valuemax={d.days}
                          aria-valuenow={n}
                          aria-label={`Day ${n} of ${d.days}`}
                          className="mt-2 h-2 w-full max-w-sm overflow-hidden rounded-full bg-background"
                        >
                          <div
                            className={`h-full rounded-full ${w.state === 'due' ? 'bg-danger' : w.state === 'warned' ? 'bg-warning' : 'bg-slate-400'}`}
                            style={{ width: `${(n / d.days) * 100}%` }}
                          />
                        </div>
                        <p className="mt-1 text-xs text-text-muted">
                          Day {n} of {d.days}
                        </p>
                      </div>
                      <div className="flex items-center gap-3 md:flex-col md:items-end">
                        <span
                          className={`rounded-full px-2 py-1 text-xs font-semibold ${STATE[w.state].className}`}
                        >
                          {STATE[w.state].label}
                        </span>
                        <span className="text-sm">
                          {w.state === 'kept'
                            ? 'Not deleted while off'
                            : `Deletes ${day(w.deletes_on)}`}
                        </span>
                      </div>
                    </li>
                  );
                })}
              </ul>
            )}
          </section>

          {deleted.length > 0 ? (
            <section className="rounded-lg border border-border bg-surface">
              <h2 className="border-b border-border px-5 py-3 font-semibold">Deleted</h2>
              <ul className="divide-y divide-border">
                {deleted.map((w) => (
                  <li key={w.group_id} className="flex justify-between px-5 py-3 text-sm">
                    <span>{w.name ?? 'Workspace'}</span>
                    <span className="text-text-muted">{day(w.deleted_at)}</span>
                  </li>
                ))}
              </ul>
            </section>
          ) : null}
        </>
      ) : null}
    </div>
  );
}

import { Pause, Play, Timer } from 'lucide-react';
import { useMe } from '../../lib/api';
import { useSubmit } from '../../lib/forms';
import { companiesWhere } from '../../lib/permissions';
import { sendJson } from '../../lib/quotes';
import { stopwatch, hours, useJobTime } from '../../lib/time';
import { useElapsedSeconds, useTimeRefresh } from '../../lib/useTime';
import { FormMessage } from '../auth/AuthLayout';

/** Time on a job, with a one-tap timer (Sprint 24B). */
export function JobTime({ job }: { job: { id: string; company_id: string; title: string } }) {
  const me = useMe();
  const can = companiesWhere(me.data, 'time.entry.log').includes(job.company_id);
  const time = useJobTime(job.id, can);
  const act = useSubmit();
  const refresh = useTimeRefresh();
  const t = time.data;
  const seconds = useElapsedSeconds(t?.running_here);
  if (!can || !t) return null;
  const start = () =>
    act
      .run(() =>
        sendJson('POST', 'time/timer/start', { company_id: job.company_id, job_id: job.id }),
      )
      .then((r) => r !== undefined && refresh());
  const stop = () =>
    act
      .run(() => sendJson('POST', 'time/timer/stop', {}))
      .then((r) => r !== undefined && refresh());
  return (
    <section
      aria-label="Time on this job"
      className="flex flex-col gap-2 rounded-xl border border-border bg-surface p-4 shadow-sm"
    >
      <div className="flex flex-wrap items-center gap-3">
        <Timer aria-hidden className="h-5 w-5 text-brand" />
        <h2 className="flex-1 font-semibold">
          Time{' '}
          {t.total ? (
            <span className="font-normal text-text-muted">
              · {hours(t.total)}
              {t.everyone ? '' : ' by you'}
              {t.billable ? `, ${hours(t.billable)} billable` : ''}
            </span>
          ) : null}
        </h2>
        {t.running_here ? (
          <button
            type="button"
            onClick={() => void stop()}
            disabled={act.busy}
            className="inline-flex min-h-11 items-center gap-2 rounded-md bg-danger px-4 text-sm font-semibold text-white"
          >
            <Pause aria-hidden className="h-4 w-4" /> Stop ·{' '}
            <span className="font-mono tabular-nums">{stopwatch(seconds)}</span>
          </button>
        ) : (
          <button
            type="button"
            onClick={() => void start()}
            disabled={act.busy}
            className="inline-flex min-h-11 items-center gap-2 rounded-md border border-border px-4 text-sm font-semibold hover:bg-background"
          >
            <Play aria-hidden className="h-4 w-4 text-brand" />{' '}
            {t.running_elsewhere ? 'Switch the timer to this job' : 'Start the timer'}
          </button>
        )}
      </div>
      {t.everyone && t.people.length ? (
        <ul className="flex flex-wrap gap-2 text-xs text-text-muted">
          {t.people.map((p) => (
            <li key={p.user.id} className="rounded-full bg-background px-2.5 py-1">
              {p.user.name} {hours(p.minutes)}
            </li>
          ))}
        </ul>
      ) : null}
      <FormMessage message={act.message} />
    </section>
  );
}

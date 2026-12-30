import { useState } from 'react';
import { Pause, Play } from 'lucide-react';
import { Button } from '../../components/ui';
import { useSubmit } from '../../lib/forms';
import { sendJson } from '../../lib/quotes';
import { stopwatch, hours, type Running, type TimeEntry, type TimeJob } from '../../lib/time';
import { FormMessage } from '../auth/AuthLayout';
import { JobSearch } from './JobSearch';
import { useElapsedSeconds, useTimeRefresh } from '../../lib/useTime';

/** Start a timer on a job, or see the running one and stop it (asking when, if it was forgotten). */
export function TimerBar({
  companyId,
  running,
  locked,
}: {
  companyId: string;
  running: Running | null;
  locked: boolean;
}) {
  const act = useSubmit();
  const refresh = useTimeRefresh();
  const seconds = useElapsedSeconds(running);
  const elapsed = Math.floor(seconds / 60);
  const [job, setJob] = useState<TimeJob | null>(null);
  const [picking, setPicking] = useState(false);
  const [note, setNote] = useState('');
  const [stoppedAt, setStoppedAt] = useState('');
  const [said, setSaid] = useState<string | null>(null);

  async function start() {
    const r = await act.run(() =>
      sendJson<{ data: { running: Running; stopped: TimeEntry | null } }>(
        'POST',
        'time/timer/start',
        { company_id: companyId, job_id: job?.id ?? null, note: note || null },
      ),
    );
    if (r) {
      setSaid(
        r.data.stopped ? `Stopped your other timer at ${hours(r.data.stopped.minutes)}.` : null,
      );
      setNote('');
      refresh();
    }
  }

  async function stop() {
    const endedAt =
      running?.long && stoppedAt
        ? new Date(`${running.started_at.slice(0, 10)}T${stoppedAt}:00+02:00`).toISOString()
        : null;
    const r = await act.run(() =>
      sendJson<{ data: TimeEntry }>('POST', 'time/timer/stop', { ended_at: endedAt }),
    );
    if (r) {
      setSaid(
        `Saved ${hours(r.data.minutes)}${running?.job ? ` on ${running.job.reference}` : ''}.`,
      );
      setStoppedAt('');
      refresh();
    }
  }

  if (running) {
    const started = new Date(running.started_at).toLocaleString('en-ZA', {
      weekday: 'short',
      hour: '2-digit',
      minute: '2-digit',
      timeZone: 'Africa/Johannesburg',
    });
    return (
      <section
        aria-label="Timer"
        className={`flex flex-wrap items-center gap-4 rounded-xl border-2 p-4 shadow-sm ${running.long ? 'border-amber-400 bg-amber-50' : 'border-brand/40 bg-surface'}`}
      >
        <span className="relative flex h-3 w-3" aria-hidden>
          <span className="absolute inline-flex h-full w-full animate-ping rounded-full bg-brand/60 motion-reduce:animate-none" />
          <span className="relative inline-flex h-3 w-3 rounded-full bg-brand" />
        </span>
        <span
          className="font-mono text-3xl font-bold tabular-nums"
          aria-label={`Running for ${hours(elapsed)}`}
        >
          {stopwatch(seconds)}
        </span>
        <span className="min-w-0 flex-1">
          <span className="block truncate font-semibold">
            {running.job ? `${running.job.reference} ${running.job.title}` : 'General time'}
          </span>
          <span className="text-sm text-text-muted">
            Started {started}
            {running.billable ? ' · billable' : ''}
            {running.note ? ` · ${running.note}` : ''}
          </span>
        </span>
        {running.long ? (
          <label className="flex items-center gap-2 text-sm font-medium text-amber-950">
            Still going? When did you stop?
            <input
              type="time"
              value={stoppedAt}
              onChange={(e) => setStoppedAt(e.target.value)}
              className="min-h-11 rounded-md border border-amber-400 bg-white px-2"
            />
          </label>
        ) : null}
        <Button
          type="button"
          variant="danger"
          onClick={() => void stop()}
          loading={act.busy}
          disabled={running.long && !stoppedAt}
        >
          <Pause aria-hidden className="h-4 w-4" /> Stop
        </Button>
        <div className="w-full">
          <FormMessage message={act.message} />
        </div>
      </section>
    );
  }

  return (
    <section
      aria-label="Timer"
      className="flex flex-col gap-3 rounded-xl border border-border bg-surface p-4 shadow-sm"
    >
      <div className="flex flex-wrap items-center gap-3">
        <div className="min-w-60 flex-1">
          {picking ? (
            <JobSearch
              companyId={companyId}
              label="Job for the timer"
              autoFocus
              onPick={(j) => (setJob(j), setPicking(false))}
            />
          ) : (
            <button
              type="button"
              onClick={() => setPicking(true)}
              className="min-h-11 w-full rounded-md border border-dashed border-border px-3 text-left text-sm hover:border-brand"
            >
              {job ? (
                <>
                  <span className="font-mono text-xs text-text-muted">{job.reference}</span>{' '}
                  {job.title}
                  {job.client ? <span className="text-text-muted"> · billable</span> : null}
                </>
              ) : (
                <span className="text-text-muted">Which job? (leave empty for general time)</span>
              )}
            </button>
          )}
        </div>
        <input
          aria-label="What you’re doing"
          value={note}
          onChange={(e) => setNote(e.target.value)}
          maxLength={500}
          placeholder="What you’re doing (optional)"
          className="min-h-11 min-w-48 flex-1 rounded-md border border-border bg-background px-3"
        />
        <Button type="button" onClick={() => void start()} loading={act.busy} disabled={locked}>
          <Play aria-hidden className="h-4 w-4" /> Start the timer
        </Button>
      </div>
      {said ? (
        <p role="status" className="text-sm text-success">
          {said}
        </p>
      ) : null}
      <FormMessage message={act.message} />
    </section>
  );
}

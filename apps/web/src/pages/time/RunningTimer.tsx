import { Link, useLocation } from 'react-router';
import { Pause } from 'lucide-react';
import { useMe } from '../../lib/api';
import { useSubmit } from '../../lib/forms';
import { companiesWhere } from '../../lib/permissions';
import { sendJson } from '../../lib/quotes';
import { stopwatch, hours, useRunning } from '../../lib/time';
import { useElapsedSeconds, useTimeRefresh } from '../../lib/useTime';

/** A small bar on every page while your timer runs, so it's never forgotten (Sprint 24B). */
export function RunningTimer() {
  const me = useMe();
  const where = useLocation();
  const can = companiesWhere(me.data, 'time.entry.log').length > 0;
  const running = useRunning(can).data;
  const seconds = useElapsedSeconds(running);
  const elapsed = Math.floor(seconds / 60);
  const act = useSubmit();
  const refresh = useTimeRefresh();
  if (!running || where.pathname.startsWith('/time')) return null;
  const what = running.job ? `${running.job.reference} ${running.job.title}` : 'General time';
  return (
    <div
      role="status"
      className={`mb-4 flex flex-wrap items-center gap-3 rounded-lg px-3 py-2 text-sm ${running.long ? 'bg-amber-100 text-amber-950' : 'bg-brand/10'}`}
    >
      <span className="h-2 w-2 rounded-full bg-brand" aria-hidden />
      <span
        className="font-mono font-semibold tabular-nums"
        aria-label={`Timer running for ${hours(elapsed)}`}
      >
        {stopwatch(seconds)}
      </span>
      <Link to="/time" className="min-w-0 flex-1 truncate underline-offset-2 hover:underline">
        {running.long ? `Is the timer on ${what} still going? Tell us when you stopped.` : what}
      </Link>
      {running.long ? (
        <Link to="/time" className="font-semibold underline">
          Fix it
        </Link>
      ) : (
        <button
          type="button"
          disabled={act.busy}
          onClick={() =>
            void act
              .run(() => sendJson('POST', 'time/timer/stop', {}))
              .then((r) => r !== undefined && refresh())
          }
          className="inline-flex min-h-8 items-center gap-1 rounded-md bg-surface px-2.5 font-semibold shadow-sm"
        >
          <Pause aria-hidden className="h-3.5 w-3.5" /> Stop
        </button>
      )}
    </div>
  );
}

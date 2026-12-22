import { useState } from 'react';
import { Gauge, RefreshCw } from 'lucide-react';
import { Button, Card } from '../../components/ui';
import { median, pageOpenMs, recentTimings, speedWord } from '../../lib/speed';

const seconds = (ms: number) => (ms < 1000 ? `${ms} ms` : `${(ms / 1000).toFixed(1)} s`);

/** How fast the app is for you, measured in your browser (Sprint 20G). */
export function SpeedCard() {
  const [timings, setTimings] = useState(() => recentTimings());
  const [opened] = useState(() => pageOpenMs());
  const ms = timings.map((t) => t.ms);
  const typical = median(ms);
  const slowest = timings.reduce((a, b) => (b.ms > (a?.ms ?? -1) ? b : a), timings[0]);
  const word = speedWord(typical);
  const max = Math.max(1, ...ms);

  return (
    <Card title="How fast it is for you">
      <div className="flex flex-col gap-3 text-sm">
        <div className="flex flex-wrap items-center gap-4">
          <span className="grid h-12 w-12 place-items-center rounded-full bg-brand/10 text-brand">
            <Gauge aria-hidden className="h-6 w-6" />
          </span>
          <span>
            <span className="block text-xs text-text-muted">Typical answer from the server</span>
            <span className="flex items-center gap-2 text-2xl font-bold tabular-nums">
              {timings.length ? seconds(typical) : '–'}
              {timings.length ? (
                <span className={`rounded-full px-2 py-0.5 text-xs font-semibold ${word.tone}`}>
                  {word.word}
                </span>
              ) : null}
            </span>
          </span>
          {opened !== null ? (
            <span>
              <span className="block text-xs text-text-muted">This page opened in</span>
              <span className="text-2xl font-bold tabular-nums">{seconds(opened)}</span>
            </span>
          ) : null}
          <Button variant="ghost" className="ml-auto" onClick={() => setTimings(recentTimings())}>
            <RefreshCw aria-hidden className="h-4 w-4" /> Check again
          </Button>
        </div>
        {timings.length > 0 ? (
          <>
            <div
              className="flex h-16 items-end gap-1"
              role="img"
              aria-label={`Last ${timings.length} answers, typical ${seconds(typical)}`}
            >
              {timings.slice(-30).map((t, i) => (
                <span
                  key={i}
                  title={`${t.path}: ${seconds(t.ms)}`}
                  className={`max-w-4 flex-1 rounded-t ${t.ms < 300 ? 'bg-emerald-500' : t.ms < 1000 ? 'bg-amber-500' : 'bg-red-500'}`}
                  style={{ height: `${Math.max(6, (t.ms / max) * 100)}%` }}
                />
              ))}
            </div>
            <p className="text-xs text-text-muted">
              Your last {timings.length} answers. Slowest:{' '}
              {slowest ? `${slowest.path} (${seconds(slowest.ms)})` : '–'}. Measured in this browser
              only and never sent anywhere. If it often says “Slow”, tell us under Ideas and issues.
            </p>
          </>
        ) : (
          <p className="text-xs text-text-muted">Use the app for a moment, then check again.</p>
        )}
      </div>
    </Card>
  );
}

import { useEffect, useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import type { Running } from './time';

/** Minutes since the timer started, ticking every 15 seconds. */
export function useElapsed(running: Running | null | undefined): number {
  const [now, setNow] = useState(() => Date.now());
  useEffect(() => {
    if (!running) return;
    const t = setInterval(() => setNow(Date.now()), 15_000);
    return () => clearInterval(t);
  }, [running]);
  if (!running) return 0;
  return Math.max(
    running.elapsed_minutes,
    Math.floor((now - Date.parse(running.started_at)) / 60_000),
  );
}

/** Refreshes everything that shows time after a start or stop. */
export function useTimeRefresh() {
  const queryClient = useQueryClient();
  return () => {
    void queryClient.invalidateQueries({ queryKey: ['time-running'] });
    void queryClient.invalidateQueries({ queryKey: ['time-week'] });
    void queryClient.invalidateQueries({ queryKey: ['time-job'] });
  };
}

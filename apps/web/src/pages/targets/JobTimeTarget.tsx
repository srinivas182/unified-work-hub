import { useQuery } from '@tanstack/react-query';
import { StatusBadge } from '../../components/ui';
import { hoursText } from '../../lib/approvals';
import { getJson } from '../../lib/jobs';
import type { Clock } from '../../lib/targets';

function due(iso: string): string {
  return new Date(iso).toLocaleString('en-ZA', {
    weekday: 'short',
    day: 'numeric',
    month: 'short',
    hour: '2-digit',
    minute: '2-digit',
  });
}

/** The job's time target: how much working time is used and when it's due. */
export function JobTimeTarget({ jobId }: { jobId: string }) {
  const clocks = useQuery({
    queryKey: ['job', jobId, 'time-targets'],
    queryFn: async () => (await getJson<{ data: Clock[] }>(`jobs/${jobId}/time-targets`)).data,
  });
  const resolve = clocks.data?.find((c) => c.kind === 'resolve');
  if (!resolve) return null;
  const left = resolve.target_minutes - resolve.used_minutes;
  const [status, label] = ((): [Parameters<typeof StatusBadge>[0]['status'], string] => {
    switch (resolve.stage) {
      case 'met':
        return ['done', 'Time target met'];
      case 'missed':
        return ['done', 'Finished late'];
      case 'over':
        return ['escalated', `Over by ${hoursText(-left)}`];
      case 'warning':
        return ['at_risk', `${hoursText(left)} left`];
      default:
        return ['on_track', resolve.paused ? 'Paused: waiting' : `${hoursText(left)} left`];
    }
  })();

  return (
    <div className="flex flex-wrap items-center gap-2 text-sm" aria-label="Time target">
      <StatusBadge status={status} label={label} />
      <span className="text-text-muted">
        Time target {hoursText(resolve.target_minutes)} (working time)
        {resolve.due_at && !resolve.stopped_at && !resolve.paused
          ? ` · due ${due(resolve.due_at)}`
          : ''}
      </span>
      <span className="h-2 w-28 overflow-hidden rounded-full bg-slate-200" aria-hidden>
        <span
          className={`block h-full ${resolve.stage === 'over' || resolve.stage === 'missed' ? 'bg-danger' : resolve.stage === 'warning' ? 'bg-warning' : 'bg-success'}`}
          style={{ width: `${Math.min(100, resolve.percent)}%` }}
        />
      </span>
    </div>
  );
}

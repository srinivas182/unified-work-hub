import { useQuery } from '@tanstack/react-query';
import { Card } from '../../components/ui';
import { getJson } from '../../lib/jobs';
import type { RunInfo } from '../../lib/workflows';
import { Trace } from './WorkflowPage';

/** What the workflows did on this job, step by step. */
export function JobWorkflowRuns({ jobId }: { jobId: string }) {
  const runs = useQuery({
    queryKey: ['job', jobId, 'workflow-runs'],
    queryFn: async () => (await getJson<{ data: RunInfo[] }>(`jobs/${jobId}/workflow-runs`)).data,
  });
  if (!runs.data || runs.data.length === 0) return null;
  return (
    <Card title="Workflows on this job">
      <div className="flex flex-col gap-3">
        {runs.data.map((r) => (
          <div key={r.id}>
            <p className="mb-1 text-sm font-semibold">
              {r.workflow}{' '}
              <span className="font-normal text-text-muted">
                · version {r.version} ·{' '}
                {r.status === 'waiting' ? 'waiting' : r.status === 'done' ? 'finished' : r.status}
              </span>
            </p>
            <Trace lines={r.steps} />
          </div>
        ))}
      </div>
    </Card>
  );
}

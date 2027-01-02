import { useQuery } from '@tanstack/react-query';
import { Card } from '../../components/ui';
import { getJson } from '../../lib/jobs';
import type { RunInfo } from '../../lib/workflows';
import { RunList } from './RunPicture';

/** What the workflows did on this job, step by step. */
export function JobWorkflowRuns({ jobId }: { jobId: string }) {
  const runs = useQuery({
    throwOnError: false, // a small extra: it stays hidden if this fails
    queryKey: ['job', jobId, 'workflow-runs'],
    queryFn: async () => (await getJson<{ data: RunInfo[] }>(`jobs/${jobId}/workflow-runs`)).data,
  });
  if (!runs.data || runs.data.length === 0) return null;
  return (
    <Card title="Workflows on this job">
      <RunList runs={runs.data} showWorkflow />
    </Card>
  );
}

import { useState } from 'react';
import { Workflow as WorkflowIcon } from 'lucide-react';
import { Link, useNavigate } from 'react-router';
import { useQuery } from '@tanstack/react-query';
import { Button, Card, EmptyState } from '../../components/ui';
import { api, unwrap } from '../../lib/api';
import { useCompanies } from '../../lib/branding-context';
import { useSubmit } from '../../lib/forms';
import { getJson } from '../../lib/jobs';
import type { WorkflowDetail, WorkflowSummary } from '../../lib/workflows';
import { FormMessage } from '../auth/AuthLayout';
import { DescribeCard } from './DescribeCard';

const statusText = { draft: 'Draft', on: 'On', off: 'Off' } as const;
const statusTone = {
  draft: 'bg-slate-100 text-text-muted',
  on: 'bg-green-100 text-success',
  off: 'bg-amber-100 text-warning',
} as const;

export function WorkflowStatus({ status }: { status: WorkflowSummary['status'] }) {
  return (
    <span
      className={`inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-xs font-semibold ${statusTone[status]}`}
    >
      <span aria-hidden>{status === 'on' ? '●' : status === 'off' ? '■' : '○'}</span>
      {statusText[status]}
    </span>
  );
}

/** Workflows: what's on, and starters to begin from. */
export function WorkflowsPage() {
  const navigate = useNavigate();
  const companies = useCompanies();
  const form = useSubmit();
  const [company, setCompany] = useState<string>('');
  const list = useQuery({
    queryKey: ['workflows'],
    queryFn: () =>
      getJson<{
        data: WorkflowSummary[];
        templates: { key: string; name: string; description: string }[];
      }>('workflows'),
  });
  const companyId = company || companies.data?.data[0]?.id || '';
  const names = Object.fromEntries((companies.data?.data ?? []).map((c) => [c.id, c.name]));

  async function start(template: string | null, name: string) {
    const created = await form.run(async () =>
      unwrap(
        await api.POST('/workflows', {
          body: { company_id: companyId || null, name, template } as never,
        }),
      ),
    );
    const id = (created as { data?: WorkflowDetail } | undefined)?.data?.id;
    if (id) navigate(`/workflows/${id}`);
  }

  return (
    <div className="mx-auto flex max-w-4xl flex-col gap-5">
      <div>
        <h1 className="text-2xl font-bold">Workflows</h1>
        <p className="text-sm text-text-muted">
          Workflows run by themselves when something happens to a job: give tasks, ask for approval,
          message the client, escalate or hand over. Change them any time; work already running
          keeps the version it started with.
        </p>
      </div>
      <DescribeCard companyId={companyId || undefined} />
      {list.data?.data.length === 0 ? (
        <EmptyState
          icon={WorkflowIcon}
          title="No workflows yet"
          message="Start from one of the starters below and change it to fit."
        />
      ) : null}
      <ul className="flex flex-col gap-2">
        {list.data?.data.map((w) => (
          <li key={w.id}>
            <Link
              to={`/workflows/${w.id}`}
              className="flex flex-wrap items-center justify-between gap-2 rounded-md border border-border bg-surface p-3 hover:border-brand"
            >
              <span className="flex flex-col">
                <span className="font-semibold">{w.name}</span>
                {w.summary ? <span className="text-sm">{w.summary}</span> : null}
                <span className="text-xs text-text-muted">
                  {w.company_id ? names[w.company_id] : 'Every company'}
                  {w.version ? ` · version ${w.version}` : ''}
                </span>
              </span>
              <WorkflowStatus status={w.status} />
            </Link>
          </li>
        ))}
      </ul>
      <Card title="Start from a starter">
        <div className="mb-3 flex items-center gap-2 text-sm">
          <label htmlFor="wf-company" className="font-semibold">
            For
          </label>
          <select
            id="wf-company"
            value={companyId}
            onChange={(e) => setCompany(e.target.value)}
            className="min-h-10 rounded-md border border-border bg-surface px-2"
          >
            {companies.data?.data.map((c) => (
              <option key={c.id} value={c.id}>
                {c.name}
              </option>
            ))}
          </select>
        </div>
        <FormMessage message={form.message} />
        <div className="grid gap-3 md:grid-cols-3">
          {list.data?.templates.map((t) => (
            <div key={t.key} className="flex flex-col gap-2 rounded-md border border-border p-3">
              <h3 className="font-semibold">{t.name}</h3>
              <p className="flex-1 text-sm text-text-muted">{t.description}</p>
              <Button
                variant="secondary"
                onClick={() => void start(t.key, t.name)}
                loading={form.busy}
              >
                Use this
              </Button>
            </div>
          ))}
        </div>
      </Card>
    </div>
  );
}

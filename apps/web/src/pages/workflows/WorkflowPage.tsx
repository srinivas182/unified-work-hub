import { useState, type FormEvent } from 'react';
import { Link, useParams } from 'react-router';
import { Sparkles } from 'lucide-react';
import { SimpleFlow } from './simple/SimpleFlow';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Button, Card, Field } from '../../components/ui';
import { api, unwrap } from '../../lib/api';
import { useCompanies } from '../../lib/branding-context';
import { useSubmit } from '../../lib/forms';
import { getJson } from '../../lib/jobs';
import {
  type RunInfo,
  type TraceLine,
  type WorkflowDetail,
  type Definition,
} from '../../lib/workflows';
import { FormMessage } from '../auth/AuthLayout';
import { WorkflowStatus } from './WorkflowsPage';

export function Trace({ lines }: { lines: TraceLine[] }) {
  return (
    <ol className="flex flex-col gap-1 text-sm">
      {lines.map((l, i) => (
        <li key={i} className="flex gap-2">
          <span
            aria-hidden
            className={
              l.outcome === 'skipped' || l.outcome === 'no'
                ? 'text-text-muted'
                : l.outcome === 'failed' || l.outcome === 'rejected'
                  ? 'text-danger'
                  : 'text-success'
            }
          >
            {l.outcome === 'skipped'
              ? '–'
              : l.outcome === 'failed' || l.outcome === 'rejected'
                ? '✕'
                : l.outcome === 'waiting'
                  ? '…'
                  : '✓'}
          </span>
          <span>{l.summary}</span>
        </li>
      ))}
    </ol>
  );
}

/** One workflow: its steps in plain words, a test run, switching on, versions and runs. */
export function WorkflowPage() {
  const { id = '' } = useParams();
  const queryClient = useQueryClient();
  const companies = useCompanies();
  const form = useSubmit();
  const [result, setResult] = useState<{
    starts: boolean;
    status: string;
    trace: TraceLine[];
  } | null>(null);
  const wf = useQuery({
    queryKey: ['workflow', id],
    queryFn: async () => (await getJson<{ data: WorkflowDetail }>(`workflows/${id}`)).data,
  });
  const runs = useQuery({
    queryKey: ['workflow', id, 'runs'],
    queryFn: async () => (await getJson<{ data: RunInfo[] }>(`workflows/${id}/runs`)).data,
  });
  const w = wf.data;
  const names = Object.fromEntries((companies.data?.data ?? []).map((c) => [c.id, c.name]));
  const refresh = () => void queryClient.invalidateQueries({ queryKey: ['workflow', id] });

  async function test(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const d = new FormData(e.currentTarget);
    const amount = String(d.get('amount') ?? '').replace(/[^\d.]/g, '');
    const r = await form.run(async () =>
      unwrap(
        await api.POST('/workflows/{workflow}/test', {
          params: { path: { workflow: id } },
          body: {
            version: w?.draft ? 'draft' : 'active',
            job: {
              title: String(d.get('title') || 'Sample job'),
              priority: String(d.get('priority')),
              source: String(d.get('source')) || null,
              custom: amount ? { quote_amount: Number(amount) } : {},
            },
            event: { to: String(d.get('to') || '') || undefined },
            assume: { approval: String(d.get('approval')), still_open: d.get('open') === 'on' },
          } as never,
        }),
      ),
    );
    if (r) setResult((r as { data: { starts: boolean; status: string; trace: TraceLine[] } }).data);
  }

  async function saveDraft(definition: Definition) {
    queryClient.setQueryData(['workflow', id], (old: WorkflowDetail | undefined) =>
      old
        ? { ...old, draft: { ...(old.draft ?? { id: 'draft', number: null }), definition } }
        : old,
    );
    await form.run(async () =>
      unwrap(
        await api.PUT('/workflows/{workflow}/draft', {
          params: { path: { workflow: id } },
          body: { definition } as never,
        }),
      ),
    );
    refresh();
  }

  async function publish() {
    if (
      await form.run(async () =>
        unwrap(
          await api.POST('/workflows/{workflow}/publish', {
            params: { path: { workflow: id } },
            body: {} as never,
          }),
        ),
      )
    )
      refresh();
  }
  async function toggle(on: boolean) {
    if (
      await form.run(async () =>
        unwrap(
          await api.POST('/workflows/{workflow}/switch', {
            params: { path: { workflow: id } },
            body: { on } as never,
          }),
        ),
      )
    )
      refresh();
  }

  if (!w) return <p className="text-text-muted">Loading…</p>;
  const shown = w.draft?.definition ?? w.active?.definition ?? { steps: [] };

  return (
    <div className="mx-auto flex max-w-4xl flex-col gap-4">
      <Link to="/workflows" className="self-start text-sm underline">
        ← Workflows
      </Link>
      <div className="flex flex-wrap items-start justify-between gap-2">
        <div>
          <h1 className="text-2xl font-bold">{w.name}</h1>
          <p className="text-sm text-text-muted">
            {w.company_id ? names[w.company_id] : 'Every company'} ·{' '}
            {w.version ? `version ${w.version} is on` : 'not switched on yet'}
            {w.draft && w.version ? ' · you have changes not switched on' : ''}
          </p>
        </div>
        <div className="flex items-center gap-2">
          <WorkflowStatus status={w.status} />
          {w.can?.manage ? (
            <Link
              to={`/workflows/${id}/chat`}
              className="inline-flex min-h-11 items-center gap-1.5 rounded-md bg-brand/10 px-4 text-sm font-semibold text-brand"
            >
              <Sparkles aria-hidden className="h-4 w-4" /> Change it by chatting
            </Link>
          ) : null}
          {w.can?.manage || w.can?.suggest ? (
            <Link
              to={`/workflows/${id}/builder`}
              className="inline-flex min-h-11 items-center rounded-md border border-border bg-surface px-4 text-sm font-semibold"
            >
              {w.can?.manage ? 'Advanced builder' : 'Suggest a change'}
            </Link>
          ) : null}
          {w.can?.publish && w.draft ? (
            <Button onClick={() => void publish()} loading={form.busy}>
              Switch on {w.version ? 'the changes' : ''}
            </Button>
          ) : null}
          {w.can?.publish && !w.draft && w.status === 'on' ? (
            <Button variant="secondary" onClick={() => void toggle(false)}>
              Switch off
            </Button>
          ) : null}
          {w.can?.publish && !w.draft && w.status === 'off' ? (
            <Button onClick={() => void toggle(true)}>Switch on</Button>
          ) : null}
        </div>
      </div>
      {w.description ? <p className="text-sm">{w.description}</p> : null}
      {!w.can?.publish && w.draft ? (
        <p className="text-sm text-text-muted">
          Only admins can switch workflows on. Your changes wait as a draft.
        </p>
      ) : null}
      <FormMessage message={form.message} />

      <Card title={w.draft ? 'Steps (draft: not switched on yet)' : 'Steps'}>
        <p className="mb-3 text-sm text-text-muted">
          {w.can?.manage
            ? 'Click any underlined word to change it, or “+” to add a step. Changes are saved as a draft until you switch them on.'
            : 'What this workflow does, step by step.'}
        </p>
        <SimpleFlow
          definition={shown}
          companies={names}
          onChange={w.can?.manage ? (d) => void saveDraft(d) : undefined}
        />
      </Card>

      <Card title="Test run">
        <p className="mb-3 text-sm text-text-muted">
          Try it with a sample job. Nothing is created or sent.
        </p>
        <form onSubmit={(e) => void test(e)} className="grid gap-3 md:grid-cols-3">
          <Field label="Job title" name="title" defaultValue="Office Wi-Fi down" />
          <div className="flex flex-col gap-1.5">
            <label htmlFor="t-priority" className="text-sm font-semibold">
              Priority
            </label>
            <select
              id="t-priority"
              name="priority"
              defaultValue="urgent"
              className="min-h-11 rounded-md border border-border bg-surface px-3"
            >
              {['urgent', 'high', 'normal', 'low'].map((p) => (
                <option key={p} value={p}>
                  {p[0]!.toUpperCase() + p.slice(1)}
                </option>
              ))}
            </select>
          </div>
          <div className="flex flex-col gap-1.5">
            <label htmlFor="t-source" className="text-sm font-semibold">
              Came in
            </label>
            <select
              id="t-source"
              name="source"
              className="min-h-11 rounded-md border border-border bg-surface px-3"
            >
              <option value="">Made in the app</option>
              <option value="inbox">By email or WhatsApp</option>
            </select>
          </div>
          <Field
            label="Quote amount (rand)"
            name="amount"
            inputMode="decimal"
            placeholder="185000"
          />
          <Field label="New status (for status triggers)" name="to" placeholder="quoted" />
          <div className="flex flex-col gap-1.5">
            <label htmlFor="t-approval" className="text-sm font-semibold">
              Approvals are
            </label>
            <select
              id="t-approval"
              name="approval"
              className="min-h-11 rounded-md border border-border bg-surface px-3"
            >
              <option value="approved">Approved</option>
              <option value="rejected">Not approved</option>
            </select>
          </div>
          <label className="flex items-center gap-2 text-sm md:col-span-2">
            <input type="checkbox" name="open" defaultChecked /> The job is still open when waiting
            times end
          </label>
          <Button type="submit" variant="secondary" loading={form.busy}>
            Run test
          </Button>
        </form>
        {result ? (
          <div className="mt-4 rounded-md border border-border p-3" role="status">
            <p className="mb-2 font-semibold">
              {result.starts ? 'This would happen:' : 'It wouldn’t start.'}
            </p>
            <Trace lines={result.trace} />
          </div>
        ) : null}
      </Card>

      <div className="grid gap-4 md:grid-cols-2">
        <Card title="Versions">
          <ul className="flex flex-col gap-1 text-sm">
            {w.draft ? (
              <li className="text-text-muted">
                Draft: changed by {w.draft.edited_by ?? 'someone'}
              </li>
            ) : null}
            {w.versions.map((v) => (
              <li key={v.id}>
                Version {v.number}
                {v.id === w.active?.id ? ' (on)' : ''} · {v.published_by} ·{' '}
                {v.published_at ? new Date(v.published_at).toLocaleDateString('en-ZA') : ''}
                {v.notes ? <span className="text-text-muted"> · {v.notes}</span> : null}
              </li>
            ))}
          </ul>
        </Card>
        <Card title="Recent runs">
          {runs.data?.length === 0 ? (
            <p className="text-sm text-text-muted">It hasn’t run yet.</p>
          ) : null}
          <ul className="flex flex-col gap-2 text-sm">
            {runs.data?.slice(0, 8).map((r) => (
              <li key={r.id}>
                <span className="font-semibold">
                  {r.status === 'waiting'
                    ? 'Waiting'
                    : r.status === 'done'
                      ? 'Finished'
                      : r.status === 'failed'
                        ? 'Stopped'
                        : 'Running'}
                </span>
                <span className="text-text-muted">
                  {' '}
                  · version {r.version} · {new Date(r.started_at).toLocaleString('en-ZA')}
                </span>
                <div className="text-xs text-text-muted">
                  {r.steps[r.steps.length - 1]?.summary}
                </div>
              </li>
            ))}
          </ul>
        </Card>
      </div>
    </div>
  );
}

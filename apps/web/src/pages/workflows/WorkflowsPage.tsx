import { useState } from 'react';
import { ModuleKpis } from '../../components/ModuleKpis';
import {
  ArrowRight,
  BadgeCheck,
  Clock,
  Mail,
  Mic,
  Siren,
  Sparkles,
  ThumbsUp,
  Workflow as WorkflowIcon,
  type LucideIcon,
} from 'lucide-react';
import { Link, useNavigate } from 'react-router';
import { useQuery } from '@tanstack/react-query';
import { Card, EmptyState } from '../../components/ui';
import { api, unwrap } from '../../lib/api';
import { useCompanies } from '../../lib/branding-context';
import { useSubmit } from '../../lib/forms';
import { getJson } from '../../lib/jobs';
import type { WorkflowDetail, WorkflowSummary } from '../../lib/workflows';
import { FormMessage } from '../auth/AuthLayout';
import { Loading } from '../../components/PageState';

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
    if (id) navigate(`/workflows/${id}/chat`);
  }

  function chat(prompt: string) {
    navigate('/workflows/new', { state: { prompt } });
  }

  return (
    <div className="mx-auto flex max-w-5xl flex-col gap-6">
      <div>
        <h1 className="text-2xl font-bold">Workflows</h1>
        <p className="text-sm text-text-muted">
          Workflows run by themselves when something happens to a job: give tasks, ask for approval,
          message the client, escalate or hand over.
        </p>
      </div>
      <ModuleKpis module="workflows" />

      <section
        data-guide="describe"
        aria-label="Describe a workflow"
        className="rounded-2xl bg-gradient-to-br from-[#0A1424] to-[#13243B] p-5 text-white shadow-lg"
      >
        <h2 className="flex items-center gap-2 text-lg font-bold">
          <Sparkles aria-hidden className="h-5 w-5 text-teal-300" /> Tell me what should happen
        </h2>
        <p className="mt-1 text-sm text-slate-300">
          Type it or say it. Claude drafts the steps, you check them, then switch it on.
        </p>
        <form
          className="mt-3 flex flex-col gap-2 md:flex-row"
          onSubmit={(e) => {
            e.preventDefault();
            const v = String(new FormData(e.currentTarget).get('prompt') ?? '').trim();
            if (v) chat(v);
          }}
        >
          <input
            name="prompt"
            aria-label="What should happen?"
            placeholder="e.g. When an urgent job comes in, tell the supervisor and the client"
            className="min-h-12 flex-1 rounded-lg border border-white/20 bg-white/10 px-3 text-white placeholder:text-slate-400"
          />
          <button
            type="submit"
            className="flex min-h-12 items-center justify-center gap-2 rounded-lg bg-teal-500 px-5 font-semibold text-[#0A1424] hover:bg-teal-400"
          >
            Build it <ArrowRight aria-hidden className="h-4 w-4" />
          </button>
          <button
            type="button"
            onClick={() => navigate('/workflows/new')}
            className="flex min-h-12 items-center justify-center gap-2 rounded-lg border border-white/20 px-4 hover:bg-white/10"
          >
            <Mic aria-hidden className="h-4 w-4" /> Say it
          </button>
        </form>
      </section>

      {list.isLoading ? <Loading /> : null}
      {list.data?.data.length === 0 ? (
        <EmptyState
          icon={WorkflowIcon}
          title="No workflows yet"
          message="Describe one above, or start from a ready-made one below."
        />
      ) : null}
      {list.data && list.data.data.length > 0 ? (
        <section aria-label="Your workflows" className="grid gap-3 md:grid-cols-2">
          {list.data.data.map((w) => (
            <Link
              key={w.id}
              to={`/workflows/${w.id}`}
              className="flex flex-col gap-2 rounded-xl border border-border bg-surface p-4 shadow-sm transition hover:-translate-y-0.5 hover:border-brand hover:shadow-md"
            >
              <span className="flex items-start justify-between gap-2">
                <span className="flex items-center gap-2 font-semibold">
                  <span className="flex h-8 w-8 items-center justify-center rounded-lg bg-brand/10">
                    {(() => {
                      const Icon = iconFor(w.name);
                      return <Icon aria-hidden className="h-4 w-4 text-brand" />;
                    })()}
                  </span>
                  {w.name}
                </span>
                <WorkflowStatus status={w.status} />
              </span>
              {w.summary ? (
                <span className="line-clamp-2 text-sm text-text-muted">{w.summary}</span>
              ) : null}
              <span className="text-xs text-text-muted">
                {w.company_id ? names[w.company_id] : 'Every company'}
                {w.version ? ` · version ${w.version}` : ''}
              </span>
            </Link>
          ))}
        </section>
      ) : null}

      <Card title="Ready-made workflows">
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
          {list.data?.templates.map((t) => {
            const Icon = iconFor(`${t.key} ${t.name}`);
            return (
              <button
                key={t.key}
                type="button"
                disabled={form.busy}
                onClick={() => void start(t.key, t.name)}
                className="group flex flex-col gap-2 rounded-xl border border-border bg-surface p-4 text-left transition hover:-translate-y-0.5 hover:border-brand hover:shadow-md"
              >
                <span className="flex h-10 w-10 items-center justify-center rounded-xl bg-brand/10">
                  <Icon aria-hidden className="h-5 w-5 text-brand" />
                </span>
                <span className="font-semibold">{t.name}</span>
                <span className="flex-1 text-sm text-text-muted">{t.description}</span>
                <span className="text-sm font-semibold text-brand group-hover:underline">
                  Use this →
                </span>
              </button>
            );
          })}
        </div>
      </Card>
    </div>
  );
}

/** A picture for a workflow, from what it's about. */
function iconFor(text: string): LucideIcon {
  const t = text.toLowerCase();
  if (t.includes('urgent') || t.includes('escalat')) return Siren;
  if (t.includes('quote') || t.includes('approv')) return BadgeCheck;
  if (t.includes('client') || t.includes('email') || t.includes('message')) return Mail;
  if (t.includes('late') || t.includes('time') || t.includes('remind')) return Clock;
  if (t.includes('thank') || t.includes('done') || t.includes('feedback')) return ThumbsUp;
  return WorkflowIcon;
}

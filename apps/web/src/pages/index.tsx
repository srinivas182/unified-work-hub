import { useState } from 'react';
import { Check, CheckSquare, ListTodo as ListTodoIcon } from 'lucide-react';
import { Link } from 'react-router';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { t } from '@uwh/i18n';
import { createCompanySchema } from '@uwh/validation';
import { Button, Card, EmptyState, Field, StatusBadge } from '../components/ui';
import { ThemeProvider } from '../theme/ThemeProvider';
import { useBranding } from '../lib/branding-context';
import {
  bucketFor,
  getJson,
  toQuery,
  type Bucket,
  type JobSummary,
  type JobTask,
} from '../lib/jobs';
import { api } from '../lib/api';
import { DueChip, JobCard } from './jobs/JobCards';

const buckets: { key: Bucket; label: string; tone: string }[] = [
  { key: 'late', label: 'Late', tone: 'bg-red-500' },
  { key: 'today', label: 'Today', tone: 'bg-amber-500' },
  { key: 'week', label: 'This week', tone: 'bg-sky-500' },
  { key: 'later', label: 'Later or no date', tone: 'bg-slate-400' },
];

/**
 * My work (Sprint 20B): my tasks to tick off, then my jobs on a board by
 * deadline (late, today, this week, later), so the day reads at a glance.
 */
export function MyWorkPage() {
  const { wording } = useBranding();
  const queryClient = useQueryClient();
  const mine = useQuery({
    queryKey: ['jobs', 'mine'],
    queryFn: () =>
      getJson<{ data: JobSummary[] }>(
        `jobs?${toQuery({ owner: 'me', category: ['open', 'active'] }, { sort: 'due' })}`,
      ),
  });
  const myTasks = useQuery({
    queryKey: ['my-tasks'],
    queryFn: () => getJson<{ data: JobTask[] }>('me/tasks'),
  });
  const jobs = mine.data?.data ?? [];
  const tasks = myTasks.data?.data ?? [];
  const grouped = Object.fromEntries(buckets.map((b) => [b.key, [] as JobSummary[]])) as Record<
    Bucket,
    JobSummary[]
  >;
  for (const j of jobs) grouped[bucketFor(j.due_at)].push(j);

  async function tick(task: JobTask) {
    queryClient.setQueryData(['my-tasks'], (old: { data: JobTask[] } | undefined) =>
      old ? { data: old.data.filter((t) => t.id !== task.id) } : old,
    );
    await api.PATCH('/job-tasks/{task}', {
      params: { path: { task: task.id } },
      body: { done: true } as never,
    });
    await queryClient.invalidateQueries({ queryKey: ['my-tasks'] });
  }

  const loaded = mine.data && myTasks.data;
  return (
    <div className="mx-auto flex max-w-6xl flex-col gap-6">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <h1 className="text-2xl font-bold">{t('nav.myWork')}</h1>
        <div className="flex flex-wrap gap-2 text-sm" aria-label="Summary">
          {buckets.slice(0, 3).map((b) => (
            <span
              key={b.key}
              className="flex items-center gap-1.5 rounded-full border border-border bg-surface px-3 py-1"
            >
              <span aria-hidden className={`h-2 w-2 rounded-full ${b.tone}`} />
              {b.label} <strong>{grouped[b.key].length}</strong>
            </span>
          ))}
          <span className="flex items-center gap-1.5 rounded-full border border-border bg-surface px-3 py-1">
            <CheckSquare aria-hidden className="h-3.5 w-3.5 text-brand" /> Tasks{' '}
            <strong>{tasks.length}</strong>
          </span>
        </div>
      </div>

      {loaded && jobs.length === 0 && tasks.length === 0 ? (
        <EmptyState
          icon={ListTodoIcon}
          title="You're all caught up"
          message={t('empty.myWork', { wording })}
        />
      ) : null}

      {tasks.length > 0 ? (
        <Card title="My tasks">
          <ul className="flex flex-col">
            {tasks.map((task) => (
              <li
                key={task.id}
                className="flex items-center gap-3 border-t border-border py-2 first:border-t-0"
              >
                <button
                  type="button"
                  role="checkbox"
                  aria-checked="false"
                  aria-label={`Done: ${task.title}`}
                  onClick={() => void tick(task)}
                  className="flex h-6 w-6 shrink-0 items-center justify-center rounded-md border-2 border-slate-300 hover:border-brand"
                >
                  <Check aria-hidden className="h-4 w-4 text-transparent hover:text-brand" />
                </button>
                <span className="min-w-0 flex-1">
                  <span className="block text-sm font-medium">{task.title}</span>
                  {task.job ? (
                    <Link
                      to={`/jobs/${task.job.id}`}
                      className="text-xs text-text-muted hover:underline"
                    >
                      {task.job.reference} · {task.job.title}
                    </Link>
                  ) : null}
                </span>
                <DueChip iso={task.due_at} />
              </li>
            ))}
          </ul>
        </Card>
      ) : null}

      {jobs.length > 0 ? (
        <div className="grid gap-3 overflow-x-auto pb-2 md:grid-cols-4">
          {buckets.map((b) => (
            <section
              key={b.key}
              aria-label={b.label}
              className="flex min-h-40 flex-col gap-2 rounded-xl bg-surface-muted p-2"
            >
              <h2 className="flex items-center gap-2 px-1 py-1 text-sm font-semibold">
                <span aria-hidden className={`h-2.5 w-2.5 rounded-full ${b.tone}`} />
                {b.label}
                <span className="ml-auto rounded-full bg-surface px-2 text-xs text-text-muted">
                  {grouped[b.key].length}
                </span>
              </h2>
              {grouped[b.key].map((j) => (
                <JobCard key={j.id} job={j} />
              ))}
              {grouped[b.key].length === 0 ? (
                <p className="px-2 py-4 text-center text-xs text-text-muted">Nothing here</p>
              ) : null}
            </section>
          ))}
        </div>
      ) : null}
    </div>
  );
}

export function PlaceholderPage({ title }: { title: string }) {
  return (
    <div className="mx-auto max-w-4xl">
      <h1 className="text-2xl font-bold">{title}</h1>
      <p className="mt-2 text-sm text-text-muted">This area is built in a later sprint.</p>
    </div>
  );
}

const companies = [
  { name: 'Unified Work Hub default', branding: undefined },
  { name: 'Ekasi iT Solutions', branding: { primaryColor: '#2563EB' } },
  { name: 'Julocode', branding: { primaryColor: '#7C3AED' } },
  { name: 'Gatsheni Holdings', branding: { primaryColor: '#B45309' } },
];

/** Living reference of design system v1, including per-company theming. */
export function DesignSystemPage() {
  const [name, setName] = useState('');
  const [error, setError] = useState<string>();

  const validate = () => {
    const result = createCompanySchema.safeParse({ name });
    setError(result.success ? undefined : result.error.issues[0]?.message);
  };

  return (
    <div className="mx-auto flex max-w-5xl flex-col gap-6">
      <h1 className="text-2xl font-bold">Design system v1</h1>
      <Card title="Company themes">
        <div className="grid gap-4 sm:grid-cols-2">
          {companies.map((c) => (
            <ThemeProvider key={c.name} {...(c.branding ? { branding: c.branding } : {})}>
              <div className="flex flex-col gap-3 rounded-md border border-border p-4">
                <p className="text-sm font-semibold">{c.name}</p>
                <div className="flex flex-wrap gap-2">
                  <Button>Primary</Button>
                  <Button variant="secondary">Secondary</Button>
                </div>
              </div>
            </ThemeProvider>
          ))}
        </div>
      </Card>
      <Card title="Status">
        <div className="flex flex-wrap gap-2">
          <StatusBadge status="on_track" />
          <StatusBadge status="at_risk" />
          <StatusBadge status="escalated" />
          <StatusBadge status="done" />
        </div>
      </Card>
      <Card title="Form field with shared validation">
        <div className="flex max-w-sm flex-col gap-3">
          <Field
            label="Company name"
            hint="As your clients know it."
            value={name}
            onChange={(e) => setName(e.target.value)}
            {...(error ? { error } : {})}
          />
          <Button variant="secondary" className="self-start" onClick={validate}>
            Check
          </Button>
        </div>
      </Card>
    </div>
  );
}

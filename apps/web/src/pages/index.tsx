import { useState } from 'react';
import { ListTodo as ListTodoIcon } from 'lucide-react';
import { Link } from 'react-router';
import { useQuery } from '@tanstack/react-query';
import { t } from '@uwh/i18n';
import { createCompanySchema } from '@uwh/validation';
import { Button, Card, EmptyState, Field, StatusBadge } from '../components/ui';
import { ThemeProvider } from '../theme/ThemeProvider';
import { useBranding } from '../lib/branding-context';
import { formatDue, getJson, toQuery, type JobSummary } from '../lib/jobs';

/** My work: jobs I own that aren't finished, soonest deadline first. */
export function MyWorkPage() {
  const { wording } = useBranding();
  const mine = useQuery({
    queryKey: ['jobs', 'mine'],
    queryFn: () =>
      getJson<{ data: JobSummary[] }>(
        `jobs?${toQuery({ owner: 'me', category: ['open', 'active'] }, { sort: 'due' })}`,
      ),
  });
  const jobs = mine.data?.data ?? [];

  return (
    <div className="mx-auto flex max-w-4xl flex-col gap-6">
      <h1 className="text-2xl font-bold">{t('nav.myWork')}</h1>
      {mine.data && jobs.length === 0 ? (
        <EmptyState
          icon={ListTodoIcon}
          title="You're all caught up"
          message={t('empty.myWork', { wording })}
        />
      ) : (
        <ul className="flex flex-col gap-2">
          {jobs.map((j) => (
            <li
              key={j.id}
              className="flex items-center justify-between gap-3 rounded-md border border-border bg-surface p-3 text-sm"
            >
              <span>
                <Link to={`/jobs/${j.id}`} className="font-semibold hover:underline">
                  {j.title}
                </Link>
                <span className="block text-xs text-text-muted">
                  {j.reference} · {j.status_name}
                </span>
              </span>
              <span
                className={
                  j.overdue ? 'text-xs font-semibold text-danger' : 'text-xs text-text-muted'
                }
              >
                {j.overdue ? 'Overdue · ' : ''}
                {formatDue(j.due_at)}
              </span>
            </li>
          ))}
        </ul>
      )}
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

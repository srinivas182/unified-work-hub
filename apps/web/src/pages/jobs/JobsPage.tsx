import { CustomFieldInputs } from '../../components/CustomFieldsForm';
import { Briefcase as BriefcaseIcon } from 'lucide-react';
import { readCustomFields } from '../../lib/customFields';
import { useMemo, useState, type DragEvent, type FormEvent } from 'react';
import { Link, useNavigate, useSearchParams } from 'react-router';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Button, Card, EmptyState, Field, StatusBadge } from '../../components/ui';
import { api, unwrap, useMe } from '../../lib/api';
import { useBranding } from '../../lib/branding-context';
import { field, useSubmit } from '../../lib/forms';
import {
  capitalise,
  formatDue,
  getJson,
  priorityLabel,
  term,
  toQuery,
  useAssignable,
  useJobTypes,
  type Category,
  type Filters,
  type JobSummary,
  type SavedView,
} from '../../lib/jobs';
import { can, companiesWhere } from '../../lib/permissions';
import { FormMessage } from '../auth/AuthLayout';

const selectClass = 'min-h-10 rounded-md border border-border bg-surface px-2 text-sm';
type Layout = 'list' | 'board' | 'timeline';

function JobBadge({ job }: { job: JobSummary }) {
  if (job.status_category === 'done' || job.status_category === 'cancelled')
    return <StatusBadge status="done" label={job.status_name} />;
  if (job.overdue) return <StatusBadge status="escalated" label="Overdue" />;
  return (
    <StatusBadge
      status={job.priority === 'urgent' ? 'at_risk' : 'on_track'}
      label={job.status_name}
    />
  );
}

/** Jobs as a list, a board or a timeline, with filters and saved views. */
export function JobsPage() {
  const me = useMe();
  const { wording } = useBranding();
  const plural = term(wording, 'job.plural');
  const [params, setParams] = useSearchParams();
  const layout = (params.get('layout') as Layout | null) ?? 'list';
  const [filters, setFilters] = useState<Filters>({ category: ['open', 'active'] });
  const [creating, setCreating] = useState(() => params.get('new') === '1');
  const companies = me.data?.workspace?.companies ?? [];
  const types = useJobTypes(filters.company_id);
  const views = useQuery({
    queryKey: ['job-views'],
    queryFn: async () =>
      (unwrap(await api.GET('/job-views')) as unknown as { data: SavedView[] }).data,
  });

  const set = (patch: Partial<Filters>) => setFilters((f) => ({ ...f, ...patch }));
  const canCreate = companiesWhere(me.data, 'work.job.create').length > 0;

  return (
    <div className="mx-auto flex max-w-6xl flex-col gap-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h1 className="text-2xl font-bold">{capitalise(plural)}</h1>
        <span className="flex gap-2">
          <div role="tablist" aria-label="Layout" className="flex rounded-md border border-border">
            {(['list', 'board', 'timeline'] as const).map((l) => (
              <button
                key={l}
                role="tab"
                aria-selected={layout === l}
                type="button"
                onClick={() => setParams({ layout: l })}
                className={`px-3 py-2 text-sm capitalize ${layout === l ? 'bg-brand text-brand-contrast font-semibold' : ''}`}
              >
                {l}
              </button>
            ))}
          </div>
          {canCreate ? (
            <Button type="button" data-guide="new-job" onClick={() => setCreating(true)}>
              New {term(wording, 'job.singular')}
            </Button>
          ) : null}
        </span>
      </div>

      {creating ? <NewJob onDone={() => setCreating(false)} /> : null}

      <div className="flex flex-wrap gap-2" aria-label="Filters">
        <input
          type="search"
          aria-label="Search"
          placeholder="Search or EKA-12"
          className={`${selectClass} min-w-48 flex-1`}
          value={filters.q ?? ''}
          onChange={(e) => set({ q: e.currentTarget.value })}
        />
        <select
          aria-label="Company"
          className={selectClass}
          value={filters.company_id ?? ''}
          onChange={(e) => set({ company_id: e.currentTarget.value || undefined, type: undefined })}
        >
          <option value="">All companies</option>
          {companies.map((c) => (
            <option key={c.id} value={c.id}>
              {c.name}
            </option>
          ))}
        </select>
        {filters.company_id ? (
          <select
            aria-label="Type"
            className={selectClass}
            value={filters.type ?? ''}
            onChange={(e) => set({ type: e.currentTarget.value || undefined })}
          >
            <option value="">All types</option>
            {(types.data ?? []).map((t) => (
              <option key={t.id} value={t.id}>
                {t.name}
              </option>
            ))}
          </select>
        ) : null}
        <select
          aria-label="Owner"
          className={selectClass}
          value={filters.owner ?? ''}
          onChange={(e) => set({ owner: e.currentTarget.value || undefined })}
        >
          <option value="">Anyone</option>
          <option value="me">Mine</option>
          <option value="none">Nobody yet</option>
        </select>
        <select
          aria-label="Due"
          className={selectClass}
          value={filters.due ?? ''}
          onChange={(e) => set({ due: (e.currentTarget.value || undefined) as Filters['due'] })}
        >
          <option value="">Any deadline</option>
          <option value="overdue">Overdue</option>
          <option value="today">Due today</option>
          <option value="week">Due this week</option>
        </select>
        <select
          aria-label="Show"
          className={selectClass}
          value={(filters.category ?? []).join(',')}
          onChange={(e) =>
            set({
              category: e.currentTarget.value
                ? (e.currentTarget.value.split(',') as Category[])
                : undefined,
            })
          }
        >
          <option value="open,active">Not finished</option>
          <option value="done">Done</option>
          <option value="">Everything</option>
        </select>
        <SavedViews
          views={views.data ?? []}
          filters={filters}
          layout={layout}
          onPick={(v) => {
            setFilters(v.filters);
            setParams({ layout: v.layout });
          }}
        />
      </div>

      {layout === 'board' ? (
        <Board filters={filters} />
      ) : layout === 'timeline' ? (
        <Timeline filters={filters} />
      ) : (
        <JobList filters={filters} plural={plural} />
      )}
    </div>
  );
}

function JobList({ filters, plural }: { filters: Filters; plural: string }) {
  const [cursor, setCursor] = useState<string[]>([]);
  const page = useQuery({
    queryKey: ['jobs', filters, cursor.at(-1)],
    queryFn: () =>
      getJson<{ data: JobSummary[]; next_cursor: string | null }>(
        `jobs?${toQuery(filters, cursor.at(-1) ? { cursor: cursor.at(-1) as string } : {})}`,
      ),
  });
  const rows = page.data?.data ?? [];

  if (page.data && rows.length === 0)
    return (
      <EmptyState
        icon={BriefcaseIcon}
        title={`No ${plural} here`}
        message="Change the filters, or create one."
      />
    );
  return (
    <Card title="">
      <table className="w-full text-sm">
        <thead className="text-left text-xs text-text-muted">
          <tr>
            <th className="py-2">Ref</th>
            <th>Title</th>
            <th>Status</th>
            <th>Owner</th>
            <th>Due</th>
            <th>Priority</th>
          </tr>
        </thead>
        <tbody>
          {rows.map((j) => (
            <tr key={j.id} className="border-t border-border">
              <td className="py-2 font-mono text-xs">{j.reference}</td>
              <td>
                <Link
                  to={`/jobs/${j.id}`}
                  className="font-semibold underline-offset-2 hover:underline"
                >
                  {j.title}
                </Link>
              </td>
              <td>
                <JobBadge job={j} />
              </td>
              <td>{j.owner?.name ?? <span className="text-text-muted">Nobody yet</span>}</td>
              <td className={j.overdue ? 'font-semibold text-danger' : ''}>
                {formatDue(j.due_at)}
              </td>
              <td>{priorityLabel[j.priority]}</td>
            </tr>
          ))}
        </tbody>
      </table>
      <div className="mt-3 flex gap-2">
        {cursor.length > 0 ? (
          <Button type="button" variant="ghost" onClick={() => setCursor((c) => c.slice(0, -1))}>
            Back
          </Button>
        ) : null}
        {page.data?.next_cursor ? (
          <Button
            type="button"
            variant="ghost"
            onClick={() => setCursor((c) => [...c, page.data?.next_cursor as string])}
          >
            More
          </Button>
        ) : null}
      </div>
    </Card>
  );
}

function Board({ filters }: { filters: Filters }) {
  const queryClient = useQueryClient();
  const [error, setError] = useState<string>();
  const key = ['jobs-board', filters];
  const board = useQuery({
    queryKey: key,
    queryFn: () =>
      getJson<{
        data: { columns: { key: string; name: string; category: Category; jobs: JobSummary[] }[] };
      }>(`jobs/board?${toQuery({ ...filters, category: undefined })}`),
  });
  const byStatus = Boolean(filters.type && filters.company_id);

  async function move(
    jobId: string,
    column: { key: string; category: Category },
    current: JobSummary,
  ) {
    setError(undefined);
    // Without a type chosen, columns are categories: use the job type's first status in that category.
    let status = column.key;
    if (!byStatus) {
      const types = await getJson<{
        data: { id: string; statuses: { key: string; category: Category }[] }[];
      }>(`companies/${current.company_id}/job-types`);
      status =
        types.data
          .find((t) => t.id === current.job_type_id)
          ?.statuses.find((s) => s.category === column.category)?.key ?? '';
    }
    const result = await api.PATCH('/jobs/{job}', {
      params: { path: { job: jobId } },
      body: { status } as never,
    });
    if (result.error) setError('That job couldn’t be moved. You may not be allowed to change it.');
    await queryClient.invalidateQueries({ queryKey: ['jobs-board'] });
  }

  return (
    <>
      <FormMessage message={error} />
      <div
        className="grid gap-3 overflow-x-auto"
        style={{
          gridTemplateColumns: `repeat(${board.data?.data.columns.length ?? 3}, minmax(16rem, 1fr))`,
        }}
      >
        {(board.data?.data.columns ?? []).map((col) => (
          <section
            key={col.key}
            aria-label={col.name}
            className="flex min-h-64 flex-col gap-2 rounded-lg bg-surface-muted p-2"
            onDragOver={(e) => e.preventDefault()}
            onDrop={(e: DragEvent) => {
              const job = (board.data?.data.columns ?? [])
                .flatMap((c) => c.jobs)
                .find((j) => j.id === e.dataTransfer.getData('text/plain'));
              if (job && job.status !== col.key) void move(job.id, col, job);
            }}
          >
            <h2 className="px-1 text-sm font-semibold">
              {col.name} <span className="text-text-muted">({col.jobs.length})</span>
            </h2>
            {col.jobs.map((j) => (
              <article
                key={j.id}
                draggable
                onDragStart={(e) => e.dataTransfer.setData('text/plain', j.id)}
                className="cursor-grab rounded-md border border-border bg-surface p-3 text-sm shadow-sm"
              >
                <Link to={`/jobs/${j.id}`} className="font-semibold hover:underline">
                  {j.title}
                </Link>
                <p className="mt-1 flex items-center justify-between text-xs text-text-muted">
                  <span className="font-mono">{j.reference}</span>
                  <span className={j.overdue ? 'font-semibold text-danger' : ''}>
                    {j.due_at ? formatDue(j.due_at) : ''}
                  </span>
                </p>
                <p className="mt-1 text-xs">
                  {j.owner?.name ?? 'Nobody yet'} · {priorityLabel[j.priority]}
                </p>
              </article>
            ))}
          </section>
        ))}
      </div>
      <p className="text-xs text-text-muted">
        Drag a card to change its status, or open it to change status from the keyboard.
      </p>
    </>
  );
}

function Timeline({ filters }: { filters: Filters }) {
  const [start] = useState(() => {
    const d = new Date();
    d.setHours(0, 0, 0, 0);
    d.setDate(d.getDate() - 7);
    return d;
  });
  const days = 42;
  const end = useMemo(() => new Date(start.getTime() + days * 86_400_000), [start]);
  const data = useQuery({
    queryKey: ['jobs-timeline', filters, start.toISOString()],
    queryFn: () =>
      getJson<{ data: JobSummary[] }>(
        `jobs?${toQuery(filters, { from: start.toISOString(), to: end.toISOString(), sort: 'due', per_page: '100' })}`,
      ),
  });
  const pos = (iso: string) =>
    Math.min(days, Math.max(0, (new Date(iso).getTime() - start.getTime()) / 86_400_000));
  const rows = (data.data?.data ?? []).filter((j) => j.due_at || j.starts_at);

  return (
    <Card title={`${start.toLocaleDateString('en-ZA')} to ${end.toLocaleDateString('en-ZA')}`}>
      {rows.length === 0 ? (
        <p className="text-sm text-text-muted">
          Nothing with dates in this window. Give jobs a start or due date to see them here.
        </p>
      ) : null}
      <ul className="flex flex-col gap-1">
        {rows.map((j) => {
          const from = pos(j.starts_at ?? j.due_at ?? '');
          const to = Math.max(from + 0.6, pos(j.due_at ?? j.starts_at ?? ''));
          return (
            <li key={j.id} className="grid grid-cols-[12rem_1fr] items-center gap-2 text-xs">
              <Link to={`/jobs/${j.id}`} className="truncate font-semibold hover:underline">
                {j.reference} {j.title}
              </Link>
              <div
                className="relative h-6 rounded bg-surface-muted"
                aria-label={`${j.title}: ${formatDue(j.starts_at)} to ${formatDue(j.due_at)}`}
              >
                <div
                  className={`absolute top-1 h-4 rounded ${j.overdue ? 'bg-danger' : j.status_category === 'done' ? 'bg-slate-400' : 'bg-brand'}`}
                  style={{
                    left: `${(from / days) * 100}%`,
                    width: `${((to - from) / days) * 100}%`,
                  }}
                />
              </div>
            </li>
          );
        })}
      </ul>
    </Card>
  );
}

function SavedViews({
  views,
  filters,
  layout,
  onPick,
}: {
  views: SavedView[];
  filters: Filters;
  layout: Layout;
  onPick: (v: SavedView) => void;
}) {
  const queryClient = useQueryClient();
  const me = useMe();
  const canShare = filters.company_id ? can(me.data, 'work.view.share', filters.company_id) : false;

  async function save() {
    const name = window.prompt('Name this view');
    if (!name) return;
    const share = canShare && window.confirm('Share it with everyone in the company?');
    await api.POST('/job-views', {
      body: {
        name,
        layout,
        filters,
        scope: share ? 'company' : 'me',
        company_id: share ? filters.company_id : null,
      } as never,
    });
    await queryClient.invalidateQueries({ queryKey: ['job-views'] });
  }

  return (
    <span className="flex gap-1">
      <select
        aria-label="Saved views"
        className={selectClass}
        value=""
        onChange={(e) => {
          const v = views.find((x) => x.id === e.currentTarget.value);
          if (v) onPick(v);
        }}
      >
        <option value="">Saved views…</option>
        {views.map((v) => (
          <option key={v.id} value={v.id}>
            {v.name}
            {v.scope !== 'me' ? ' (shared)' : ''}
          </option>
        ))}
      </select>
      <Button type="button" variant="ghost" onClick={() => void save()}>
        Save view
      </Button>
    </span>
  );
}

function NewJob({ onDone }: { onDone: () => void }) {
  const me = useMe();
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const form = useSubmit();
  const allowed = companiesWhere(me.data, 'work.job.create');
  const companies = (me.data?.workspace?.companies ?? []).filter((c) => allowed.includes(c.id));
  const [companyId, setCompanyId] = useState(companies[0]?.id ?? '');
  const types = useJobTypes(companyId);
  const [typeId, setTypeId] = useState('');
  const chosenType =
    types.data?.find((t) => t.id === typeId) ??
    types.data?.find((t) => t.is_default) ??
    types.data?.[0];
  const people = useAssignable(can(me.data, 'work.job.assign', companyId) ? companyId : undefined);

  async function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const data = new FormData(event.currentTarget);
    const owner = field(data, 'owner_id');
    const due = field(data, 'due_at');
    const result = await form.run(async () =>
      unwrap(
        await api.POST('/jobs', {
          body: {
            company_id: companyId,
            title: field(data, 'title'),
            description: field(data, 'description') || null,
            priority: field(data, 'priority'),
            job_type_id: field(data, 'job_type_id') || undefined,
            ...(owner ? { owner_id: owner } : {}),
            ...(due ? { due_at: new Date(due).toISOString() } : {}),
            ...(chosenType?.fields?.length
              ? { custom_fields: readCustomFields(chosenType.fields, data) }
              : {}),
          } as never,
        }),
      ),
    );
    if (!result) return;
    await queryClient.invalidateQueries({ queryKey: ['jobs'] });
    navigate(`/jobs/${(result as unknown as { data: { id: string } }).data.id}`);
    onDone();
  }

  return (
    <Card title="New job">
      <form className="grid gap-3 sm:grid-cols-2" onSubmit={onSubmit} noValidate>
        <div className="sm:col-span-2">
          <FormMessage message={form.message} />
        </div>
        <div className="sm:col-span-2">
          <Field name="title" label="What needs doing?" required error={form.fieldErrors.title} />
        </div>
        <label className="flex flex-col gap-1.5 text-sm font-semibold">
          Company
          <select
            className={selectClass}
            value={companyId}
            onChange={(e) => setCompanyId(e.currentTarget.value)}
          >
            {companies.map((c) => (
              <option key={c.id} value={c.id}>
                {c.name}
              </option>
            ))}
          </select>
        </label>
        <label className="flex flex-col gap-1.5 text-sm font-semibold">
          Type
          <select
            name="job_type_id"
            className={selectClass}
            value={chosenType?.id ?? ''}
            onChange={(e) => setTypeId(e.currentTarget.value)}
          >
            {(types.data ?? []).map((t) => (
              <option key={t.id} value={t.id}>
                {t.name}
              </option>
            ))}
          </select>
        </label>
        {people.data ? (
          <label className="flex flex-col gap-1.5 text-sm font-semibold">
            Owner
            <select name="owner_id" className={selectClass} defaultValue={me.data?.user.id}>
              {people.data.map((p) => (
                <option key={p.id} value={p.id}>
                  {p.name}
                </option>
              ))}
            </select>
          </label>
        ) : null}
        <label className="flex flex-col gap-1.5 text-sm font-semibold">
          Priority
          <select name="priority" className={selectClass} defaultValue="normal">
            {Object.entries(priorityLabel).map(([k, v]) => (
              <option key={k} value={k}>
                {v}
              </option>
            ))}
          </select>
        </label>
        <Field name="due_at" type="datetime-local" label="Due" error={form.fieldErrors.due_at} />
        {chosenType?.fields?.length ? (
          <CustomFieldInputs fields={chosenType.fields} errors={form.fieldErrors} />
        ) : null}
        <label className="flex flex-col gap-1.5 text-sm font-semibold sm:col-span-2">
          Details (optional)
          <textarea
            name="description"
            rows={3}
            className="rounded-md border border-border bg-surface p-2 font-normal"
          />
        </label>
        <span className="flex gap-2">
          <Button type="submit" loading={form.busy}>
            Create
          </Button>
          <Button type="button" variant="ghost" onClick={onDone}>
            Cancel
          </Button>
        </span>
      </form>
    </Card>
  );
}

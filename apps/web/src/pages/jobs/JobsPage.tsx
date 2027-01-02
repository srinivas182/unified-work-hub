import { CustomFieldInputs } from '../../components/CustomFieldsForm';
import { ModuleKpis } from '../../components/ModuleKpis';
import {
  Briefcase as BriefcaseIcon,
  CalendarRange,
  Columns3,
  List as ListIcon,
  Plus,
  UserCheck,
  X,
} from 'lucide-react';
import { readCustomFields } from '../../lib/customFields';
import { useMemo, useRef, useState, type DragEvent, type FormEvent } from 'react';
import { Link, useNavigate, useSearchParams } from 'react-router';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import {
  Avatar,
  Button,
  Card,
  EmptyState,
  Field,
  PriorityBadge,
  StatusBadge,
} from '../../components/ui';
import { DueChip, JobCard, TaskProgress } from './JobCards';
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
import { can, companiesWhere, memberCompanies } from '../../lib/permissions';
import { FormMessage } from '../auth/AuthLayout';
import { confirmAction } from '../../lib/confirm';
import { useFormDraft } from '../../lib/formDraft';
import { DraftNote } from '../../components/DraftNote';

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
  const layout = (params.get('layout') as Layout | null) ?? 'board';
  // Filters can come from a link (for example a dashboard tile or bar): owner, due, company.
  const [filters, setFilters] = useState<Filters>(() => {
    const due = params.get('due');
    return {
      category: ['open', 'active'],
      ...(params.get('owner') ? { owner: params.get('owner') ?? undefined } : {}),
      ...(due === 'overdue' || due === 'today' || due === 'week' ? { due } : {}),
      ...(params.get('company') ? { company_id: params.get('company') ?? undefined } : {}),
    };
  });
  const fromLink = Boolean(params.get('owner') || params.get('due') || params.get('company'));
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
          <div
            role="tablist"
            aria-label="Layout"
            className="flex rounded-lg border border-border bg-surface p-0.5"
          >
            {(
              [
                ['board', 'Board', Columns3],
                ['list', 'List', ListIcon],
                ['timeline', 'Timeline', CalendarRange],
              ] as const
            ).map(([l, label, Icon]) => (
              <button
                key={l}
                role="tab"
                aria-selected={layout === l}
                type="button"
                onClick={() => setParams({ layout: l })}
                className={`flex min-h-9 items-center gap-1.5 rounded-md px-3 text-sm ${layout === l ? 'bg-brand font-semibold text-brand-contrast' : 'text-text-muted hover:text-text'}`}
              >
                <Icon aria-hidden className="h-4 w-4" />
                {label}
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

      {fromLink ? (
        <p
          role="status"
          className="flex flex-wrap items-center gap-2 rounded-md bg-brand/5 px-3 py-2 text-sm"
        >
          <span>
            Showing{' '}
            {filters.owner === 'none'
              ? 'jobs nobody has yet'
              : filters.owner === 'me'
                ? 'your jobs'
                : filters.owner
                  ? `${params.get('owner_name') ?? 'one person'}’s jobs`
                  : 'jobs'}
            {filters.due === 'overdue'
              ? ' that are late'
              : filters.due === 'today'
                ? ' due today'
                : ''}
            .
          </span>
          <button
            type="button"
            className="font-semibold text-brand underline"
            onClick={() => {
              setFilters({ category: ['open', 'active'] });
              setParams({ layout });
            }}
          >
            Show all
          </button>
        </p>
      ) : null}
      <ModuleKpis module="work" companyId={filters.company_id} />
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
          {filters.owner && !['me', 'none'].includes(filters.owner) ? (
            <option value={filters.owner}>{params.get('owner_name') ?? 'One person'}</option>
          ) : null}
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
        <Board
          filters={filters}
          companies={companies}
          onAdd={canCreate ? () => setCreating(true) : undefined}
        />
      ) : layout === 'timeline' ? (
        <Timeline filters={filters} />
      ) : (
        <JobList filters={filters} plural={plural} companies={companies} />
      )}
    </div>
  );
}

interface Company {
  id: string;
  name: string;
}

function JobList({
  filters,
  plural,
  companies,
}: {
  filters: Filters;
  plural: string;
  companies: Company[];
}) {
  const me = useMe();
  const queryClient = useQueryClient();
  const [cursor, setCursor] = useState<string[]>([]);
  const [picked, setPicked] = useState<string[]>([]);
  const [result, setResult] = useState<string>();
  const page = useQuery({
    queryKey: ['jobs', filters, cursor.at(-1)],
    queryFn: () =>
      getJson<{ data: JobSummary[]; next_cursor: string | null }>(
        `jobs?${toQuery(filters, cursor.at(-1) ? { cursor: cursor.at(-1) as string } : {})}`,
      ),
  });
  const rows = page.data?.data ?? [];
  const names = Object.fromEntries(companies.map((c) => [c.id, c.name]));
  const allPicked = rows.length > 0 && rows.every((r) => picked.includes(r.id));

  async function bulk(changes: Record<string, unknown>) {
    setResult(undefined);
    const res = await api.PATCH('/jobs/bulk', { body: { ids: picked, ...changes } as never });
    const r = res.data?.data;
    if (r) {
      setResult(
        `Changed ${r.changed}.` +
          (r.skipped.length
            ? ` Skipped ${r.skipped.length}: ${r.skipped.map((s) => `${s.reference ?? 'one'} (${s.reason})`).join('; ')}`
            : ''),
      );
      setPicked([]);
    }
    await queryClient.invalidateQueries({ queryKey: ['jobs'] });
    await queryClient.invalidateQueries({ queryKey: ['jobs-board'] });
  }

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
      {picked.length > 0 ? (
        <div
          role="toolbar"
          aria-label="Change the selected jobs"
          className="sticky top-0 z-10 mb-3 flex flex-wrap items-center gap-2 rounded-lg bg-[#0A1424] p-2 text-sm text-white"
        >
          <span className="px-2 font-semibold">{picked.length} selected</span>
          <button
            type="button"
            className="flex min-h-9 items-center gap-1.5 rounded-md px-3 hover:bg-white/10"
            onClick={() => void bulk({ owner_id: me.data?.user.id })}
          >
            <UserCheck aria-hidden className="h-4 w-4" /> Give to me
          </button>
          <select
            aria-label="Set priority"
            className="min-h-9 rounded-md bg-white/10 px-2"
            value=""
            onChange={(e) =>
              e.currentTarget.value && void bulk({ priority: e.currentTarget.value })
            }
          >
            <option value="">Priority…</option>
            {(['urgent', 'high', 'normal', 'low'] as const).map((p) => (
              <option key={p} value={p} className="text-black">
                {priorityLabel[p]}
              </option>
            ))}
          </select>
          <select
            aria-label="Move to"
            className="min-h-9 rounded-md bg-white/10 px-2"
            value=""
            onChange={(e) =>
              e.currentTarget.value && void bulk({ category: e.currentTarget.value })
            }
          >
            <option value="">Move to…</option>
            <option value="open" className="text-black">
              To do
            </option>
            <option value="active" className="text-black">
              In progress
            </option>
            <option value="done" className="text-black">
              Done
            </option>
          </select>
          <button
            type="button"
            aria-label="Clear the selection"
            className="ml-auto flex h-9 w-9 items-center justify-center rounded-md hover:bg-white/10"
            onClick={() => setPicked([])}
          >
            <X aria-hidden className="h-4 w-4" />
          </button>
        </div>
      ) : null}
      <FormMessage message={result} />
      <table className="w-full text-sm">
        <thead className="text-left text-xs text-text-muted">
          <tr>
            <th className="w-8 py-2">
              <input
                type="checkbox"
                aria-label="Select all"
                checked={allPicked}
                onChange={() => setPicked(allPicked ? [] : rows.map((r) => r.id))}
                className="h-4 w-4"
              />
            </th>
            <th>Title</th>
            <th>Status</th>
            <th>Owner</th>
            <th>Due</th>
            <th>Priority</th>
            <th>Tasks</th>
          </tr>
        </thead>
        <tbody>
          {rows.map((j) => (
            <tr
              key={j.id}
              className={`border-t border-border ${picked.includes(j.id) ? 'bg-brand/5' : 'hover:bg-background'}`}
            >
              <td className="py-2.5">
                <input
                  type="checkbox"
                  aria-label={`Select ${j.reference}`}
                  checked={picked.includes(j.id)}
                  onChange={() =>
                    setPicked((p) =>
                      p.includes(j.id) ? p.filter((x) => x !== j.id) : [...p, j.id],
                    )
                  }
                  className="h-4 w-4"
                />
              </td>
              <td>
                <Link
                  to={`/jobs/${j.id}`}
                  className="font-semibold underline-offset-2 hover:underline"
                >
                  {j.title}
                </Link>
                <span className="block text-xs text-text-muted">
                  <span className="font-mono">{j.reference}</span>
                  {companies.length > 1 ? ` · ${names[j.company_id] ?? ''}` : ''}
                </span>
              </td>
              <td>
                <JobBadge job={j} />
              </td>
              <td>
                <span className="flex items-center gap-2">
                  <Avatar name={j.owner?.name ?? ''} size="sm" />
                  <span className={j.owner ? '' : 'text-text-muted'}>
                    {j.owner?.name ?? 'Nobody yet'}
                  </span>
                </span>
              </td>
              <td>
                <DueChip iso={j.due_at} done={j.status_category === 'done'} />
              </td>
              <td>
                <PriorityBadge priority={j.priority} />
              </td>
              <td>
                <TaskProgress progress={j.tasks_progress} />
              </td>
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

const columnTone: Record<Category, string> = {
  open: 'bg-slate-400',
  active: 'bg-sky-500',
  done: 'bg-green-500',
  cancelled: 'bg-slate-300',
};

function Board({
  filters,
  companies,
  onAdd,
}: {
  filters: Filters;
  companies: Company[];
  onAdd?: () => void;
}) {
  const queryClient = useQueryClient();
  const [error, setError] = useState<string>();
  const [over, setOver] = useState<string | null>(null);
  const key = ['jobs-board', filters];
  const board = useQuery({
    queryKey: key,
    queryFn: () =>
      getJson<{
        data: { columns: { key: string; name: string; category: Category; jobs: JobSummary[] }[] };
      }>(`jobs/board?${toQuery({ ...filters, category: undefined })}`),
  });
  const byStatus = Boolean(filters.type && filters.company_id);
  const names =
    companies.length > 1 ? Object.fromEntries(companies.map((c) => [c.id, c.name])) : {};
  const columns = board.data?.data.columns ?? [];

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
    // Move the card straight away; put it back if the change isn't allowed.
    queryClient.setQueryData(key, (old: typeof board.data) =>
      old
        ? {
            data: {
              columns: old.data.columns.map((c) => ({
                ...c,
                jobs:
                  c.key === column.key
                    ? [
                        { ...current, status_category: column.category },
                        ...c.jobs.filter((j) => j.id !== jobId),
                      ]
                    : c.jobs.filter((j) => j.id !== jobId),
              })),
            },
          }
        : old,
    );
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
        className="grid gap-3 overflow-x-auto pb-2"
        style={{ gridTemplateColumns: `repeat(${columns.length || 3}, minmax(17rem, 1fr))` }}
      >
        {columns.map((col) => (
          <section
            key={col.key}
            aria-label={col.name}
            className={`flex min-h-72 flex-col gap-2 rounded-xl p-2 transition ${over === col.key ? 'bg-brand/10 ring-2 ring-brand' : 'bg-surface-muted'}`}
            onDragOver={(e) => {
              e.preventDefault();
              if (over !== col.key) setOver(col.key);
            }}
            onDragLeave={(e) => {
              // Moving over a card inside the column isn't leaving it: no flicker.
              if (!e.currentTarget.contains(e.relatedTarget as Node | null)) setOver(null);
            }}
            onDrop={(e: DragEvent) => {
              setOver(null);
              const job = columns
                .flatMap((c) => c.jobs)
                .find((j) => j.id === e.dataTransfer.getData('text/plain'));
              if (job && job.status !== col.key && !col.jobs.some((j) => j.id === job.id))
                void move(job.id, col, job);
            }}
          >
            <h2 className="flex items-center gap-2 px-1 py-1 text-sm font-semibold">
              <span
                aria-hidden
                className={`h-2.5 w-2.5 rounded-full ${columnTone[col.category]}`}
              />
              {col.name}
              <span className="ml-auto rounded-full bg-surface px-2 text-xs text-text-muted">
                {col.jobs.length}
              </span>
            </h2>
            {col.jobs.map((j) => (
              <div key={j.id} className="flex flex-col">
                <JobCard job={j} company={names[j.company_id]} onDragStart={() => undefined} />
                <label className="sr-only focus-within:not-sr-only focus-within:mt-1 focus-within:text-xs">
                  Move {j.reference} to
                  <select
                    className="ml-1 rounded border border-border bg-surface"
                    value={col.key}
                    onChange={(e) => {
                      const target = columns.find((c) => c.key === e.currentTarget.value);
                      if (target) void move(j.id, target, j);
                    }}
                  >
                    {columns.map((c) => (
                      <option key={c.key} value={c.key}>
                        {c.name}
                      </option>
                    ))}
                  </select>
                </label>
              </div>
            ))}
            {col.jobs.length === 0 ? (
              <p className="rounded-lg border border-dashed border-border px-3 py-6 text-center text-xs text-text-muted">
                Drop a card here
              </p>
            ) : null}
            {onAdd && col.category === 'open' ? (
              <button
                type="button"
                onClick={onAdd}
                className="mt-auto flex min-h-10 items-center justify-center gap-1.5 rounded-lg text-sm text-text-muted hover:bg-surface hover:text-text"
              >
                <Plus aria-hidden className="h-4 w-4" /> Add
              </button>
            ) : null}
          </section>
        ))}
      </div>
      <p className="text-xs text-text-muted">
        Drag a card to change its status. With the keyboard, tab to a card and choose where to move
        it.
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
    const share = canShare && (await confirmAction('Share it with everyone in the company?'));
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
  // Opened from a client's page (Sprint 21B): the job is for that client.
  const clientId = new URLSearchParams(window.location.search).get('client');
  const me = useMe();
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const form = useSubmit();
  const allowed = companiesWhere(me.data, 'work.job.create');
  const companies = memberCompanies(me.data).filter((c) => allowed.includes(c.id));
  const [companyId, setCompanyId] = useState(companies[0]?.id ?? '');
  const types = useJobTypes(companyId);
  const [typeId, setTypeId] = useState('');
  const chosenType =
    types.data?.find((t) => t.id === typeId) ??
    types.data?.find((t) => t.is_default) ??
    types.data?.[0];
  const people = useAssignable(can(me.data, 'work.job.assign', companyId) ? companyId : undefined);
  // What was typed survives a reload or closing the form by mistake (lib/formDraft).
  const formRef = useRef<HTMLFormElement>(null);
  const draft = useFormDraft(formRef, clientId ? `new-job:${clientId}` : 'new-job', companyId);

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
            ...(clientId ? { client_id: clientId } : {}),
            ...(chosenType?.fields?.length
              ? { custom_fields: readCustomFields(chosenType.fields, data) }
              : {}),
          } as never,
        }),
      ),
    );
    if (!result) return;
    draft.clear();
    await queryClient.invalidateQueries({ queryKey: ['jobs'] });
    navigate(`/jobs/${(result as unknown as { data: { id: string } }).data.id}`);
    onDone();
  }

  return (
    <Card title="New job">
      <form ref={formRef} className="grid gap-3 sm:grid-cols-2" onSubmit={onSubmit} noValidate>
        <div className="sm:col-span-2">
          <FormMessage message={form.message} />
          <DraftNote restored={draft.restored} onClear={draft.clear} form={formRef} />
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
          <Button
            type="button"
            variant="ghost"
            onClick={() => {
              draft.clear();
              onDone();
            }}
          >
            Cancel
          </Button>
        </span>
      </form>
    </Card>
  );
}

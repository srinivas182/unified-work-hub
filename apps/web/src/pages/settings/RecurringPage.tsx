import { useState, type FormEvent } from 'react';
import { Link } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import {
  CalendarClock,
  ListChecks,
  Pause,
  Pencil,
  Play,
  Plus,
  Repeat,
  Trash2,
  X,
} from 'lucide-react';
import { Avatar, Button, Card, EmptyState, Field } from '../../components/ui';
import { api, unwrap, useMe } from '../../lib/api';
import { useSubmit } from '../../lib/forms';
import { companiesWhere, memberCompanies } from '../../lib/permissions';
import { useAssignable } from '../../lib/jobs';
import {
  everyWords,
  useRecurringJobs,
  useTaskTemplates,
  type RecurringJob,
  type TaskTemplate,
} from '../../lib/recurring';
import { FormMessage } from '../auth/AuthLayout';
import { confirmAction } from '../../lib/confirm';

const input = 'min-h-10 rounded-md border border-border bg-surface px-2 text-sm';
const blank =
  'mx-1 inline-flex min-h-9 items-center rounded-md border border-dashed border-brand bg-brand/5 px-2 font-semibold text-brand';

/**
 * Jobs that come back on their own (monthly checks, weekly rounds) and the
 * checklists a company reuses (Sprint 20G).
 */
export function RecurringPage() {
  const me = useMe();
  const companies = memberCompanies(me.data).filter((c) =>
    companiesWhere(me.data, 'work.job.create').includes(c.id),
  );
  const recurring = useRecurringJobs();
  const templates = useTaskTemplates();
  const [editing, setEditing] = useState<RecurringJob | 'new'>();
  const [editingTemplate, setEditingTemplate] = useState<TaskTemplate | 'new'>();
  const queryClient = useQueryClient();
  const nameOf = (id: string) => companies.find((c) => c.id === id)?.name ?? '';

  async function toggle(r: RecurringJob) {
    await api.PUT('/recurring-jobs/{recurring}', {
      params: { path: { recurring: r.id } },
      body: { ...r, starts_on: r.next_run_at.slice(0, 10), active: !r.active } as never,
    });
    await queryClient.invalidateQueries({ queryKey: ['recurring-jobs'] });
  }

  async function remove(r: RecurringJob) {
    if (!(await confirmAction(`Stop “${r.title}” for good? Jobs already made stay.`))) return;
    await api.DELETE('/recurring-jobs/{recurring}', { params: { path: { recurring: r.id } } });
    await queryClient.invalidateQueries({ queryKey: ['recurring-jobs'] });
  }

  return (
    <div className="mx-auto flex max-w-4xl flex-col gap-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-2xl font-bold">Repeating jobs and checklists</h1>
          <p className="text-sm text-text-muted">
            Monthly checks, weekly rounds and anything else that comes back. Checklists add the same
            tasks to any job in one tap.
          </p>
        </div>
        <Button onClick={() => setEditing('new')} disabled={companies.length === 0}>
          <Plus aria-hidden className="h-4 w-4" /> New repeating job
        </Button>
      </div>

      {editing ? (
        <RecurringForm
          companies={companies}
          templates={templates.data ?? []}
          editing={editing === 'new' ? undefined : editing}
          onDone={() => setEditing(undefined)}
        />
      ) : null}

      <section aria-label="Repeating jobs" className="flex flex-col gap-2">
        {recurring.data?.length === 0 ? (
          <EmptyState
            icon={Repeat}
            title="Nothing repeats yet"
            message="Add a monthly server check or a weekly round, and the job appears by itself, with its checklist."
          />
        ) : null}
        <ul className="grid gap-3 sm:grid-cols-2">
          {(recurring.data ?? []).map((r) => (
            <li
              key={r.id}
              className={`flex flex-col gap-2 rounded-lg border border-border bg-surface p-4 ${r.active ? '' : 'opacity-60'}`}
            >
              <div className="flex items-start gap-3">
                <span className="grid h-10 w-10 shrink-0 place-items-center rounded-lg bg-brand/10 text-brand">
                  <Repeat aria-hidden className="h-5 w-5" />
                </span>
                <span className="min-w-0 flex-1">
                  <span className="block font-semibold">{r.title}</span>
                  <span className="block text-xs text-text-muted">
                    {everyWords(r.every, r.unit)} · {nameOf(r.company_id)}
                    {r.template_id
                      ? ` · with “${templates.data?.find((t) => t.id === r.template_id)?.name ?? 'a checklist'}”`
                      : ''}
                  </span>
                </span>
              </div>
              <p className="flex items-center gap-1.5 text-sm">
                <CalendarClock aria-hidden className="h-4 w-4 text-text-muted" />
                {r.active
                  ? `Next: ${new Date(r.next_run_at).toLocaleDateString('en-ZA', { weekday: 'short', day: 'numeric', month: 'short' })}`
                  : 'Paused'}
                {r.last_job_id ? (
                  <Link
                    to={`/jobs/${r.last_job_id}`}
                    className="ml-auto text-xs text-brand underline"
                  >
                    Last one
                  </Link>
                ) : null}
              </p>
              <div className="flex gap-1">
                <Button variant="ghost" onClick={() => setEditing(r)}>
                  <Pencil aria-hidden className="h-4 w-4" /> Change
                </Button>
                <Button variant="ghost" onClick={() => void toggle(r)}>
                  {r.active ? (
                    <Pause aria-hidden className="h-4 w-4" />
                  ) : (
                    <Play aria-hidden className="h-4 w-4" />
                  )}
                  {r.active ? 'Pause' : 'Start again'}
                </Button>
                <Button
                  variant="ghost"
                  aria-label={`Remove ${r.title}`}
                  onClick={() => void remove(r)}
                >
                  <Trash2 aria-hidden className="h-4 w-4" />
                </Button>
              </div>
            </li>
          ))}
        </ul>
      </section>

      <Card title="Checklists">
        <div className="flex flex-col gap-3">
          <ul className="grid gap-3 sm:grid-cols-2">
            {(templates.data ?? []).map((t) => (
              <li key={t.id} className="rounded-lg border border-border p-3 text-sm">
                <div className="mb-1 flex items-center gap-2">
                  <ListChecks aria-hidden className="h-4 w-4 text-brand" />
                  <span className="flex-1 font-semibold">{t.name}</span>
                  <span className="text-xs text-text-muted">{nameOf(t.company_id)}</span>
                  <button
                    type="button"
                    aria-label={`Change ${t.name}`}
                    onClick={() => setEditingTemplate(t)}
                  >
                    <Pencil aria-hidden className="h-4 w-4 text-text-muted" />
                  </button>
                </div>
                <ol className="ml-6 list-decimal text-text-muted">
                  {t.tasks.map((x, i) => (
                    <li key={i}>
                      {x.title}
                      {x.due_days !== null
                        ? ` · due ${x.due_days < 0 ? `${-x.due_days} days before a start date` : x.due_days === 0 ? 'the same day' : x.due_days === 1 ? 'the next day' : `after ${x.due_days} days`}`
                        : ''}
                      {x.who === 'person'
                        ? ' · for the person it’s about'
                        : x.who?.startsWith('user:')
                          ? ' · for a named person'
                          : ''}
                    </li>
                  ))}
                </ol>
              </li>
            ))}
          </ul>
          {editingTemplate ? (
            <TemplateForm
              companies={companies}
              editing={editingTemplate === 'new' ? undefined : editingTemplate}
              onDone={() => setEditingTemplate(undefined)}
            />
          ) : (
            <Button
              variant="secondary"
              className="self-start"
              onClick={() => setEditingTemplate('new')}
              disabled={companies.length === 0}
            >
              <Plus aria-hidden className="h-4 w-4" /> New checklist
            </Button>
          )}
        </div>
      </Card>
    </div>
  );
}

function RecurringForm({
  companies,
  templates,
  editing,
  onDone,
}: {
  companies: { id: string; name: string }[];
  templates: TaskTemplate[];
  editing?: RecurringJob;
  onDone: () => void;
}) {
  const queryClient = useQueryClient();
  const form = useSubmit();
  const [companyId, setCompanyId] = useState(editing?.company_id ?? companies[0]?.id ?? '');
  const [every, setEvery] = useState(editing?.every ?? 1);
  const [unit, setUnit] = useState<RecurringJob['unit']>(editing?.unit ?? 'month');
  const [owner, setOwner] = useState(editing?.owner_id ?? '');
  const [templateId, setTemplateId] = useState(editing?.template_id ?? '');
  const [due, setDue] = useState(editing?.due_after_days?.toString() ?? '3');
  const people = useAssignable(companyId || undefined);
  const [today] = useState(() => new Date().toISOString().slice(0, 10));

  async function save(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const data = new FormData(e.currentTarget);
    const body = {
      company_id: companyId,
      title: String(data.get('title') ?? ''),
      every,
      unit,
      owner_id: owner || null,
      template_id: templateId || null,
      due_after_days: due === '' ? null : Number(due),
      priority: String(data.get('priority') ?? 'normal'),
      starts_on: String(data.get('starts_on') ?? ''),
      active: editing?.active ?? true,
    };
    const ok = await form.run(async () =>
      editing
        ? unwrap(
            await api.PUT('/recurring-jobs/{recurring}', {
              params: { path: { recurring: editing.id } },
              body: body as never,
            }),
          )
        : unwrap(await api.POST('/recurring-jobs', { body: body as never })),
    );
    if (ok) {
      await queryClient.invalidateQueries({ queryKey: ['recurring-jobs'] });
      onDone();
    }
  }

  return (
    <Card title={editing ? `Change “${editing.title}”` : 'New repeating job'}>
      <form onSubmit={(e) => void save(e)} className="flex flex-col gap-4 text-sm" noValidate>
        <FormMessage message={form.message ?? Object.values(form.fieldErrors)[0]} />
        <Field
          name="title"
          label="What is the job?"
          defaultValue={editing?.title}
          placeholder="Monthly server check: Orlando Clinic"
          required
        />
        <div className="rounded-lg bg-background p-3 text-base leading-[2.6]">
          <span className="font-semibold">Make it</span>
          <select
            aria-label="How often"
            className={blank}
            value={`${every}-${unit}`}
            onChange={(e) => {
              const [n, u] = e.currentTarget.value.split('-');
              setEvery(Number(n));
              setUnit(u as RecurringJob['unit']);
            }}
          >
            <option value="1-day">every day</option>
            <option value="1-week">every week</option>
            <option value="2-week">every 2 weeks</option>
            <option value="1-month">every month</option>
            <option value="3-month">every 3 months</option>
            <option value="6-month">every 6 months</option>
            <option value="12-month">every year</option>
          </select>
          in
          <select
            aria-label="Company"
            className={blank}
            value={companyId}
            onChange={(e) => setCompanyId(e.currentTarget.value)}
            disabled={Boolean(editing)}
          >
            {companies.map((c) => (
              <option key={c.id} value={c.id}>
                {c.name}
              </option>
            ))}
          </select>
          , give it to
          <select
            aria-label="Who gets it"
            className={blank}
            value={owner}
            onChange={(e) => setOwner(e.currentTarget.value)}
          >
            <option value="">nobody yet</option>
            {(people.data ?? []).map((p) => (
              <option key={p.id} value={p.id}>
                {p.name}
              </option>
            ))}
          </select>
          , due
          <select
            aria-label="Due"
            className={blank}
            value={due}
            onChange={(e) => setDue(e.currentTarget.value)}
          >
            <option value="0">the same day</option>
            <option value="1">the next day</option>
            <option value="3">after 3 days</option>
            <option value="7">after a week</option>
            <option value="">whenever</option>
          </select>
          {templates.some((t) => t.company_id === companyId) ? (
            <>
              , with the checklist
              <select
                aria-label="Checklist"
                className={blank}
                value={templateId}
                onChange={(e) => setTemplateId(e.currentTarget.value)}
              >
                <option value="">none</option>
                {templates
                  .filter((t) => t.company_id === companyId)
                  .map((t) => (
                    <option key={t.id} value={t.id}>
                      {t.name}
                    </option>
                  ))}
              </select>
            </>
          ) : null}
          .
        </div>
        <div className="grid gap-3 sm:grid-cols-2">
          <label className="flex flex-col gap-1 font-semibold">
            First one on
            <input
              type="date"
              name="starts_on"
              className={input}
              defaultValue={editing?.next_run_at.slice(0, 10) ?? today}
              required
            />
          </label>
          <label className="flex flex-col gap-1 font-semibold">
            Priority
            <select name="priority" className={input} defaultValue={editing?.priority ?? 'normal'}>
              <option value="low">Low</option>
              <option value="normal">Normal</option>
              <option value="high">High</option>
              <option value="urgent">Urgent</option>
            </select>
          </label>
        </div>
        <div className="flex gap-2">
          <Button type="submit" loading={form.busy}>
            Save
          </Button>
          <Button type="button" variant="ghost" onClick={onDone}>
            Cancel
          </Button>
        </div>
        {owner ? (
          <p className="flex items-center gap-2 text-xs text-text-muted">
            <Avatar name={people.data?.find((p) => p.id === owner)?.name ?? ''} size="sm" /> They’re
            told each time it’s made.
          </p>
        ) : null}
      </form>
    </Card>
  );
}

function TemplateForm({
  companies,
  editing,
  onDone,
}: {
  companies: { id: string; name: string }[];
  editing?: TaskTemplate;
  onDone: () => void;
}) {
  const queryClient = useQueryClient();
  const form = useSubmit();
  const [name, setName] = useState(editing?.name ?? '');
  const [companyId, setCompanyId] = useState(editing?.company_id ?? companies[0]?.id ?? '');
  const [tasks, setTasks] = useState<TaskTemplate['tasks']>(
    editing?.tasks.length ? editing.tasks : [{ title: '', due_days: null, who: null }],
  );
  const people = useAssignable(editing?.company_id ?? companyId);

  async function save() {
    const body = {
      name,
      tasks: tasks.filter((t) => t.title.trim()),
      ...(editing ? {} : { company_id: companyId }),
    };
    const ok = await form.run(async () =>
      editing
        ? unwrap(
            await api.PUT('/task-templates/{template}', {
              params: { path: { template: editing.id } },
              body: body as never,
            }),
          )
        : unwrap(await api.POST('/task-templates', { body: body as never })),
    );
    if (ok) {
      await queryClient.invalidateQueries({ queryKey: ['task-templates'] });
      onDone();
    }
  }

  async function remove() {
    if (!editing || !(await confirmAction(`Remove the checklist “${editing.name}”?`))) return;
    await api.DELETE('/task-templates/{template}', { params: { path: { template: editing.id } } });
    await queryClient.invalidateQueries({ queryKey: ['task-templates'] });
    onDone();
  }

  return (
    <div className="flex flex-col gap-3 rounded-lg border border-brand p-3 text-sm">
      <FormMessage message={form.message ?? Object.values(form.fieldErrors)[0]} />
      <div className="grid gap-3 sm:grid-cols-2">
        <label className="flex flex-col gap-1 font-semibold">
          Name
          <input
            className={input}
            value={name}
            onChange={(e) => setName(e.currentTarget.value)}
            placeholder="Site survey"
          />
        </label>
        {editing ? null : (
          <label className="flex flex-col gap-1 font-semibold">
            Company
            <select
              className={input}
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
        )}
      </div>
      <ol className="flex flex-col gap-2">
        {tasks.map((t, i) => (
          <li key={i} className="flex items-center gap-2">
            <span className="w-5 text-right text-text-muted">{i + 1}.</span>
            <input
              aria-label={`Task ${i + 1}`}
              className={`${input} flex-1`}
              value={t.title}
              placeholder="Measure the rooms"
              onChange={(e) =>
                setTasks(
                  tasks.map((x, j) => (j === i ? { ...x, title: e.currentTarget.value } : x)),
                )
              }
            />
            <select
              aria-label={`Task ${i + 1} due`}
              className={input}
              value={t.due_days ?? ''}
              onChange={(e) =>
                setTasks(
                  tasks.map((x, j) =>
                    j === i
                      ? {
                          ...x,
                          due_days:
                            e.currentTarget.value === '' ? null : Number(e.currentTarget.value),
                        }
                      : x,
                  ),
                )
              }
            >
              <option value="">no due date</option>
              <option value="-7">a week before a start date</option>
              <option value="-2">2 days before a start date</option>
              <option value="0">same day</option>
              <option value="1">next day</option>
              <option value="3">after 3 days</option>
              <option value="7">after a week</option>
            </select>
            <select
              aria-label={`Task ${i + 1} who`}
              className={input}
              value={t.who ?? ''}
              onChange={(e) =>
                setTasks(
                  tasks.map((x, j) => (j === i ? { ...x, who: e.currentTarget.value || null } : x)),
                )
              }
            >
              <option value="">the job’s owner</option>
              <option value="person">the person it’s about</option>
              {(people.data ?? []).map((p) => (
                <option key={p.id} value={`user:${p.id}`}>
                  {p.name}
                </option>
              ))}
            </select>
            <button
              type="button"
              aria-label={`Remove task ${i + 1}`}
              onClick={() => setTasks(tasks.filter((_, j) => j !== i))}
            >
              <X aria-hidden className="h-4 w-4 text-text-muted" />
            </button>
          </li>
        ))}
      </ol>
      <button
        type="button"
        className="self-start text-sm font-semibold text-brand underline"
        onClick={() => setTasks([...tasks, { title: '', due_days: null, who: null }])}
      >
        + Add a task
      </button>
      <div className="flex gap-2">
        <Button onClick={() => void save()} loading={form.busy}>
          Save checklist
        </Button>
        <Button variant="ghost" onClick={onDone}>
          Cancel
        </Button>
        {editing ? (
          <Button variant="ghost" onClick={() => void remove()}>
            Remove
          </Button>
        ) : null}
      </div>
    </div>
  );
}

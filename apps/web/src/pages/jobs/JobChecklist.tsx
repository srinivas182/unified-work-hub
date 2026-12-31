import { useTaskTemplates } from '../../lib/recurring';
import { useState, type FormEvent } from 'react';
import {
  ArrowDown,
  ArrowUp,
  CalendarPlus,
  Check,
  ChevronDown,
  ListPlus,
  Plus,
  Trash2,
  Workflow,
  X,
} from 'lucide-react';
import { useQueryClient } from '@tanstack/react-query';
import { Avatar, Card } from '../../components/ui';
import { api, useMe } from '../../lib/api';
import { useAssignable, type JobDetail, type JobTask } from '../../lib/jobs';
import { FormMessage } from '../auth/AuthLayout';
import { DueChip } from './JobCards';

/**
 * Tasks inside a job (Sprint 20B, ADR-0037): tick them off, give each to
 * someone with a date, put them in order. The person a task is for can tick
 * it off even when they can't change the job.
 */
export function JobChecklist({ job, queryKey }: { job: JobDetail; queryKey: readonly unknown[] }) {
  const me = useMe();
  const queryClient = useQueryClient();
  const tasks = job.tasks ?? [];
  const people = useAssignable(job.can.update ? job.company_id : undefined);
  const [title, setTitle] = useState('');
  const [owner, setOwner] = useState('');
  const [due, setDue] = useState('');
  const [message, setMessage] = useState<string>();
  const done = tasks.filter((t) => t.done).length;
  const pct = tasks.length ? Math.round((done / tasks.length) * 100) : 0;
  const refresh = () => queryClient.invalidateQueries({ queryKey });

  function problem(error: unknown): string {
    return (
      (error as { detail?: string } | undefined)?.detail ?? 'That didn’t work. Please try again.'
    );
  }

  async function add(e: FormEvent) {
    e.preventDefault();
    if (title.trim().length < 2) return setMessage('Write what needs doing.');
    setMessage(undefined);
    const result = await api.POST('/jobs/{job}/tasks', {
      params: { path: { job: job.id } },
      body: {
        title: title.trim(),
        owner_id: owner || null,
        due_at: due ? new Date(due).toISOString() : null,
      } as never,
    });
    if (result.error) return setMessage(problem(result.error));
    setTitle('');
    setOwner('');
    setDue('');
    await refresh();
  }

  async function change(task: JobTask, body: Record<string, unknown>) {
    // Tick straight away; the server answer follows.
    if ('done' in body) {
      queryClient.setQueryData(queryKey, (old: JobDetail | undefined) =>
        old
          ? {
              ...old,
              tasks: (old.tasks ?? []).map((t) =>
                t.id === task.id ? { ...t, done: !!body.done } : t,
              ),
            }
          : old,
      );
    }
    const result = await api.PATCH('/job-tasks/{task}', {
      params: { path: { task: task.id } },
      body: body as never,
    });
    if (result.error) setMessage(problem(result.error));
    await refresh();
  }

  async function remove(task: JobTask) {
    const result = await api.DELETE('/job-tasks/{task}', { params: { path: { task: task.id } } });
    if (result.error) setMessage(problem(result.error));
    await refresh();
  }

  async function shift(index: number, by: -1 | 1) {
    const order = tasks.map((t) => t.id);
    const [moved] = order.splice(index, 1);
    order.splice(index + by, 0, moved as string);
    await api.PUT('/jobs/{job}/tasks/order', {
      params: { path: { job: job.id } },
      body: { order } as never,
    });
    await refresh();
  }

  if (tasks.length === 0 && !job.can.update) return null;
  return (
    <Card title="Tasks">
      {tasks.length > 0 ? (
        <div
          className="mb-3 flex items-center gap-3"
          aria-label={`${done} of ${tasks.length} tasks done`}
        >
          <div className="h-2 flex-1 overflow-hidden rounded-full bg-slate-200">
            <div
              className="h-full rounded-full bg-brand transition-all"
              style={{ width: `${pct}%` }}
            />
          </div>
          <span className="text-sm font-semibold">
            {done} of {tasks.length}
          </span>
        </div>
      ) : null}
      <ul className="flex flex-col">
        {tasks.map((t, i) => {
          const mine = t.owner?.id === me.data?.user.id;
          const canTick = job.can.update || mine;
          return (
            <li
              key={t.id}
              className="group flex flex-wrap items-center gap-x-3 gap-y-1.5 border-t border-border py-2.5 first:border-t-0 sm:flex-nowrap"
            >
              <button
                type="button"
                role="checkbox"
                aria-checked={t.done}
                aria-label={`${t.done ? 'Not done' : 'Done'}: ${t.title}`}
                disabled={!canTick}
                onClick={() => void change(t, { done: !t.done })}
                className={`flex h-5 w-5 shrink-0 cursor-pointer items-center justify-center rounded border-2 transition focus-visible:ring-2 focus-visible:ring-brand/40 focus-visible:outline-none ${t.done ? 'border-brand bg-brand text-white' : 'border-slate-400 bg-surface hover:border-brand hover:bg-brand/10'} disabled:cursor-not-allowed disabled:opacity-50`}
              >
                {t.done ? <Check aria-hidden className="h-3.5 w-3.5" strokeWidth={3} /> : null}
              </button>
              <div className="min-w-0 flex-1 basis-40">
                <p className={`text-sm ${t.done ? 'text-text-muted line-through' : 'font-medium'}`}>
                  {t.title}
                  {t.from_workflow ? (
                    <Workflow
                      aria-label="Added by a workflow"
                      className="ml-1.5 inline h-3.5 w-3.5 text-text-muted"
                    />
                  ) : null}
                </p>
                {t.done && t.done_by ? (
                  <p className="text-xs text-text-muted">Done by {t.done_by}</p>
                ) : null}
              </div>
              <div className="ml-8 flex shrink-0 items-center gap-2 sm:ml-0">
                <TaskDate
                  task={t}
                  editable={job.can.update}
                  onChange={(iso) => void change(t, { due_at: iso })}
                />
                {job.can.update ? (
                  <label className="relative inline-flex cursor-pointer items-center">
                    <span className="sr-only">Who does “{t.title}”</span>
                    <span className="pointer-events-none absolute left-1">
                      <Avatar name={t.owner?.name ?? '?'} size="sm" />
                    </span>
                    <select
                      aria-label={`Who does “${t.title}”`}
                      value={t.owner?.id ?? ''}
                      onChange={(e) => void change(t, { owner_id: e.currentTarget.value || null })}
                      className="min-h-8 max-w-40 cursor-pointer appearance-none truncate rounded-full border border-border bg-surface py-1 pr-7 pl-9 text-xs hover:border-brand"
                    >
                      <option value="">Nobody yet</option>
                      {(people.data ?? []).map((p) => (
                        <option key={p.id} value={p.id}>
                          {p.name}
                        </option>
                      ))}
                    </select>
                    <ChevronDown
                      aria-hidden
                      className="pointer-events-none absolute right-2 h-3.5 w-3.5 text-text-muted"
                    />
                  </label>
                ) : t.owner ? (
                  <span className="inline-flex items-center gap-1.5 text-xs">
                    <Avatar name={t.owner.name ?? ''} size="sm" /> {t.owner.name}
                  </span>
                ) : null}
                {job.can.update ? (
                  <span className="flex opacity-100 transition sm:opacity-0 sm:group-focus-within:opacity-100 sm:group-hover:opacity-100">
                    <button
                      type="button"
                      aria-label={`Move “${t.title}” up`}
                      disabled={i === 0}
                      onClick={() => void shift(i, -1)}
                      className="cursor-pointer rounded p-1 hover:bg-background disabled:cursor-default disabled:opacity-30"
                    >
                      <ArrowUp aria-hidden className="h-4 w-4" />
                    </button>
                    <button
                      type="button"
                      aria-label={`Move “${t.title}” down`}
                      disabled={i === tasks.length - 1}
                      onClick={() => void shift(i, 1)}
                      className="cursor-pointer rounded p-1 hover:bg-background disabled:cursor-default disabled:opacity-30"
                    >
                      <ArrowDown aria-hidden className="h-4 w-4" />
                    </button>
                    <button
                      type="button"
                      aria-label={`Remove “${t.title}”`}
                      onClick={() => void remove(t)}
                      className="cursor-pointer rounded p-1 text-danger hover:bg-background"
                    >
                      <Trash2 aria-hidden className="h-4 w-4" />
                    </button>
                  </span>
                ) : null}
              </div>
            </li>
          );
        })}
      </ul>
      {job.can.update ? (
        <form
          onSubmit={(e) => void add(e)}
          className="mt-3 grid gap-2 border-t border-border pt-3 sm:grid-cols-[1fr_auto_auto_auto] sm:items-center"
        >
          <label className="relative flex items-center">
            <Plus
              aria-hidden
              className="pointer-events-none absolute left-3 h-4 w-4 text-text-muted"
            />
            <input
              aria-label="New task"
              placeholder="Add a task, e.g. Site survey"
              value={title}
              onChange={(e) => setTitle(e.currentTarget.value)}
              maxLength={200}
              className="min-h-10 w-full rounded-md border border-border bg-surface pr-3 pl-9 text-sm"
            />
          </label>
          <select
            aria-label="For"
            value={owner}
            onChange={(e) => setOwner(e.currentTarget.value)}
            className="min-h-10 cursor-pointer rounded-md border border-border bg-surface px-3 text-sm"
          >
            <option value="">For anyone</option>
            {(people.data ?? []).map((p) => (
              <option key={p.id} value={p.id}>
                {p.name}
              </option>
            ))}
          </select>
          <input
            type="datetime-local"
            aria-label="Due"
            value={due}
            onChange={(e) => setDue(e.currentTarget.value)}
            className="min-h-10 cursor-pointer rounded-md border border-border bg-surface px-3 text-sm"
          />
          <button
            type="submit"
            className="min-h-10 cursor-pointer rounded-md bg-brand px-5 text-sm font-semibold text-brand-contrast hover:opacity-90"
          >
            Add
          </button>
        </form>
      ) : null}
      {job.can.update ? <AddChecklist job={job} onAdded={refresh} onMessage={setMessage} /> : null}
      <FormMessage message={message} />
    </Card>
  );
}

/** A task's deadline: shown as a chip, set or changed in place (tester observation, 31 Dec 2026). */
function TaskDate({
  task,
  editable,
  onChange,
}: {
  task: JobTask;
  editable: boolean;
  onChange: (iso: string | null) => void;
}) {
  // The date box's starting value, worked out when it opens; null while closed.
  const [editing, setEditing] = useState<string | null>(null);
  if (!editable) return <DueChip iso={task.due_at} done={task.done} />;
  if (editing !== null) {
    const local = editing;
    return (
      <span className="inline-flex items-center gap-1">
        <input
          type="datetime-local"
          aria-label={`Due for “${task.title}”`}
          defaultValue={local}
          autoFocus
          onChange={(e) => {
            if (e.currentTarget.value) {
              onChange(new Date(e.currentTarget.value).toISOString());
              setEditing(null);
            }
          }}
          onKeyDown={(e) => e.key === 'Escape' && setEditing(null)}
          className="min-h-8 rounded-md border border-border bg-surface px-2 text-xs"
        />
        {task.due_at ? (
          <button
            type="button"
            aria-label={`Clear the date for “${task.title}”`}
            onClick={() => {
              onChange(null);
              setEditing(null);
            }}
            className="cursor-pointer rounded p-1 text-text-muted hover:bg-background"
          >
            <X aria-hidden className="h-3.5 w-3.5" />
          </button>
        ) : null}
      </span>
    );
  }
  return (
    <button
      type="button"
      onClick={() => {
        const d = task.due_at ? new Date(task.due_at) : null;
        setEditing(
          d
            ? new Date(d.getTime() - d.getTimezoneOffset() * 60_000).toISOString().slice(0, 16)
            : '',
        );
      }}
      aria-label={
        task.due_at ? `Change the date for “${task.title}”` : `Add a date for “${task.title}”`
      }
      className="cursor-pointer rounded-full hover:ring-2 hover:ring-brand/30"
    >
      {task.due_at ? (
        <DueChip iso={task.due_at} done={task.done} />
      ) : (
        <span className="inline-flex items-center gap-1 rounded-full border border-dashed border-border px-2 py-0.5 text-xs text-text-muted">
          <CalendarPlus aria-hidden className="h-3 w-3" /> Add date
        </span>
      )}
    </button>
  );
}

/** Adds a saved checklist (for example "Site survey") to the job in one go. */
function AddChecklist({
  job,
  onAdded,
  onMessage,
}: {
  job: JobDetail;
  onAdded: () => void;
  onMessage: (m: string | undefined) => void;
}) {
  const templates = useTaskTemplates();
  const mine = (templates.data ?? []).filter((t) => t.company_id === job.company_id);
  if (mine.length === 0) return null;
  async function add(id: string) {
    const t = mine.find((x) => x.id === id);
    const result = await api.POST('/jobs/{job}/task-templates', {
      params: { path: { job: job.id } },
      body: { template_id: id } as never,
    });
    onMessage(
      result.error
        ? ((result.error as { detail?: string }).detail ?? 'That didn’t work.')
        : `Added the “${t?.name}” checklist.`,
    );
    onAdded();
  }
  return (
    <div className="mt-2 flex flex-wrap items-center gap-2 text-sm">
      <ListPlus aria-hidden className="h-4 w-4 text-text-muted" />
      <span className="text-text-muted">Add a checklist:</span>
      {mine.map((t) => (
        <button
          key={t.id}
          type="button"
          onClick={() => void add(t.id)}
          className="rounded-full border border-border px-3 py-1 font-semibold hover:border-brand hover:text-brand"
          title={t.tasks.map((x) => x.title).join(' · ')}
        >
          {t.name} <span className="text-xs font-normal text-text-muted">({t.tasks.length})</span>
        </button>
      ))}
    </div>
  );
}

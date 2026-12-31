import { useState } from 'react';
import { CalendarClock, CheckSquare } from 'lucide-react';
import { Link } from 'react-router';
import { Avatar } from '../../components/ui';
import { dragCleanCopy } from '../../lib/dragImage';
import { dueWords, type JobSummary } from '../../lib/jobs';
import { priorityBar } from '../../lib/visual';

const dueTone = {
  late: 'bg-red-100 text-red-700',
  soon: 'bg-amber-100 text-amber-800',
  later: 'bg-slate-100 text-slate-600',
  none: 'bg-slate-50 text-slate-400',
} as const;

/** A deadline as a coloured chip: red when late, amber when today or tomorrow. */
export function DueChip({ iso, done }: { iso: string | null; done?: boolean }) {
  const d = dueWords(iso);
  if (d.tone === 'none') return null;
  return (
    <span
      className={`inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-semibold ${done ? dueTone.later : dueTone[d.tone]}`}
    >
      <CalendarClock aria-hidden className="h-3 w-3" />
      {done
        ? new Date(iso as string).toLocaleDateString('en-ZA', { day: 'numeric', month: 'short' })
        : d.text}
    </span>
  );
}

/** "3 of 5" with a thin bar, for a job's checklist. */
export function TaskProgress({ progress }: { progress?: { done: number; total: number } | null }) {
  if (!progress || progress.total === 0) return null;
  const pct = Math.round((progress.done / progress.total) * 100);
  return (
    <span
      className="inline-flex items-center gap-1.5 text-xs text-text-muted"
      aria-label={`${progress.done} of ${progress.total} tasks done`}
    >
      <CheckSquare aria-hidden className="h-3.5 w-3.5" />
      <span className="h-1.5 w-12 overflow-hidden rounded-full bg-slate-200">
        <span className="block h-full rounded-full bg-brand" style={{ width: `${pct}%` }} />
      </span>
      {progress.done}/{progress.total}
    </span>
  );
}

/**
 * A job on the board (Sprint 20B): priority edge, title, deadline chip,
 * checklist progress and the owner's face. The company shows when the board
 * mixes companies.
 */
export function JobCard({
  job,
  company,
  onDragStart,
}: {
  job: JobSummary;
  company?: string;
  onDragStart?: () => void;
}) {
  const done = job.status_category === 'done' || job.status_category === 'cancelled';
  const [dragging, setDragging] = useState(false);
  return (
    <article
      draggable={!!onDragStart}
      onDragStart={(e) => {
        e.dataTransfer.setData('text/plain', job.id);
        e.dataTransfer.effectAllowed = 'move';
        // The card itself is what moves, not a link preview (tester observation, 30 Dec 2026).
        // The browser pictures a clean, full copy: the card in place is cut off by its column's
        // edges and fades a moment later, which made the dragged picture look clipped (31 Dec 2026).
        dragCleanCopy(e);
        // Fade the card left behind after the browser has taken its picture.
        window.requestAnimationFrame(() => setDragging(true));
        onDragStart?.();
      }}
      onDragEnd={() => setDragging(false)}
      className={`group relative flex cursor-grab flex-col gap-2 overflow-hidden rounded-lg border border-border bg-surface p-3 pl-4 text-sm shadow-sm transition-shadow hover:shadow-md active:cursor-grabbing ${done ? 'opacity-70' : ''} ${dragging ? 'opacity-40 ring-2 ring-brand/40' : ''}`}
    >
      <span aria-hidden className={`absolute inset-y-0 left-0 w-1 ${priorityBar(job.priority)}`} />
      <div className="flex items-start justify-between gap-2">
        <Link
          to={`/jobs/${job.id}`}
          draggable={false}
          className={`font-semibold leading-snug hover:underline ${done ? 'line-through' : ''}`}
        >
          {job.title}
        </Link>
        <Avatar name={job.owner?.name ?? ''} size="sm" />
      </div>
      <div className="flex flex-wrap items-center gap-2">
        <span className="font-mono text-xs text-text-muted">{job.reference}</span>
        {company ? (
          <span className="rounded bg-background px-1.5 py-0.5 text-[11px] text-text-muted">
            {company}
          </span>
        ) : null}
        {job.priority === 'urgent' || job.priority === 'high' ? (
          <span
            className={`rounded px-1.5 py-0.5 text-[11px] font-semibold ${job.priority === 'urgent' ? 'bg-red-50 text-red-700' : 'bg-amber-50 text-amber-800'}`}
          >
            {job.priority === 'urgent' ? 'Urgent' : 'High'}
          </span>
        ) : null}
      </div>
      <div className="flex flex-wrap items-center justify-between gap-2">
        <DueChip iso={job.due_at} done={done} />
        <TaskProgress progress={job.tasks_progress} />
      </div>
    </article>
  );
}

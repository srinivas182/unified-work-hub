import { useEffect, useMemo, useRef, useState, type KeyboardEvent, type PointerEvent } from 'react';
import { Link, useParams } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import { ArrowLeft, Flag, Link2, Plus, Save, Undo2, X } from 'lucide-react';
import { Button } from '../../components/ui';
import { useSubmit } from '../../lib/forms';
import { sendJson } from '../../lib/quotes';
import {
  dayLabel,
  dayOf,
  isoAt,
  shiftIso,
  shortDate,
  useTimeline,
  type Moved,
  type TimelineData,
  type TimelineJob,
} from '../../lib/timeline';
import { FormMessage } from '../auth/AuthLayout';

const ROW = 44;
const NAME_W = 280;

type Drag = { id: string; mode: 'move' | 'end'; startX: number; days: number };

/**
 * A project's timeline (Sprint 24A): drag a bar to move a job, drag its end
 * to make it longer, link jobs so one waits for another. Jobs waiting for a
 * job that runs over move later by themselves, and you can undo. Red bars are
 * on the critical path: if they slip, the project finishes later.
 */
export function TimelinePage() {
  const { jobId } = useParams();
  const timeline = useTimeline(jobId);
  const queryClient = useQueryClient();
  const act = useSubmit();
  const [zoom, setZoom] = useState<'days' | 'weeks'>('days');
  const [drag, setDrag] = useState<Drag | null>(null);
  const [linking, setLinking] = useState<string | null | false>(false);
  const [undo, setUndo] = useState<Moved[] | null>(null);
  const [adding, setAdding] = useState(false);
  const [todayDay] = useState(() => dayOf(new Date().toISOString()));
  const scroller = useRef<HTMLDivElement>(null);
  const t = timeline.data;

  const range = useMemo(() => {
    const days = (t?.jobs ?? [])
      .flatMap((j) => [j.starts_at, j.due_at, j.baseline?.starts_at, j.baseline?.due_at])
      .filter((x): x is string => Boolean(x))
      .map(dayOf);
    const today = todayDay;
    const min = Math.min(today, ...(days.length ? days : [today])) - 1;
    const max = Math.max(today + 7, ...(days.length ? days : [today])) + 2;
    return { min, max, today };
  }, [t, todayDay]);
  const [width, setWidth] = useState(0);
  useEffect(() => {
    const el = scroller.current;
    if (!el || typeof ResizeObserver === 'undefined') return;
    const ro = new ResizeObserver(([e]) => setWidth(e?.contentRect.width ?? 0));
    ro.observe(el);
    return () => ro.disconnect();
  }, [t]);
  // Days: fit the whole project on screen when it can (never narrower than 22px a day). Weeks: 12px a day.
  const span = range.max - range.min + 1;
  const W = zoom === 'weeks' ? 12 : Math.max(22, width ? Math.floor(width / span) : 36);

  if (timeline.isLoading) return <p className="text-sm text-text-muted">Loading the timeline…</p>;
  if (!t) return <p className="text-sm text-text-muted">This timeline isn’t available.</p>;
  const data: TimelineData = t;

  const put = (d: TimelineData) => queryClient.setQueryData(['timeline', data.project.id], d);
  const x = (day: number) => (day - range.min) * W;

  async function move(
    job: TimelineJob,
    startsAt: string | null,
    dueAt: string | null,
    cascade = true,
  ) {
    const r = await act.run(() =>
      sendJson<{ data: { moved: Moved[]; timeline: TimelineData } }>(
        'POST',
        `jobs/${job.id}/timeline/move`,
        { starts_at: startsAt, due_at: dueAt, cascade },
      ),
    );
    if (r) {
      put(r.data.timeline);
      setUndo(r.data.moved.length ? r.data.moved : null);
    }
  }

  async function undoMove() {
    if (!undo) return;
    for (const m of [...undo].reverse()) {
      const r = await act.run(() =>
        sendJson<{ data: { moved: Moved[]; timeline: TimelineData } }>(
          'POST',
          `jobs/${m.id}/timeline/move`,
          { ...m.from, cascade: false },
        ),
      );
      if (r) put(r.data.timeline);
    }
    setUndo(null);
  }

  async function link(from: string, to: string) {
    setLinking(false);
    const r = await act.run(() =>
      sendJson<{ data: { moved: Moved[]; timeline: TimelineData } }>(
        'POST',
        `jobs/${to}/waits-for`,
        { depends_on_id: from },
      ),
    );
    if (r) {
      put(r.data.timeline);
      setUndo(r.data.moved.length ? r.data.moved : null);
    }
  }

  async function unlink(id: string) {
    const r = await act.run(() =>
      sendJson<{ data: TimelineData }>('DELETE', `job-dependencies/${id}`),
    );
    if (r) put(r.data);
  }

  async function baseline() {
    const r = await act.run(() =>
      sendJson<{ data: TimelineData }>('POST', `jobs/${data.project.id}/baseline`),
    );
    if (r) put(r.data);
  }

  function onDown(e: PointerEvent, job: TimelineJob, mode: Drag['mode']) {
    if (linking !== false) return;
    if (!job.can_edit || !job.starts_at || !job.due_at) return;
    e.preventDefault();
    e.stopPropagation();
    // Keep keyboard nudging working after a click: focus the bar the pointer grabbed.
    (e.currentTarget.closest('button') ?? (e.currentTarget as HTMLElement)).focus();
    (e.target as Element).setPointerCapture?.(e.pointerId);
    setDrag({ id: job.id, mode, startX: e.clientX, days: 0 });
  }

  function onMove(e: PointerEvent) {
    if (!drag) return;
    setDrag({ ...drag, days: Math.round((e.clientX - drag.startX) / W) });
  }

  function onUp() {
    if (!drag) return;
    const job = data.jobs.find((j) => j.id === drag.id);
    const d = drag;
    setDrag(null);
    if (!job?.starts_at || !job.due_at || d.days === 0) return;
    if (d.mode === 'move')
      void move(job, shiftIso(job.starts_at, d.days), shiftIso(job.due_at, d.days));
    else if (dayOf(job.due_at) + d.days >= dayOf(job.starts_at))
      void move(job, job.starts_at, shiftIso(job.due_at, d.days));
  }

  function onKey(e: KeyboardEvent, job: TimelineJob) {
    if (!job.can_edit || !job.starts_at || !job.due_at) return;
    const step = e.key === 'ArrowRight' ? 1 : e.key === 'ArrowLeft' ? -1 : 0;
    if (!step) return;
    e.preventDefault();
    if (e.shiftKey) void move(job, job.starts_at, shiftIso(job.due_at, step));
    else void move(job, shiftIso(job.starts_at, step), shiftIso(job.due_at, step));
  }

  const days = Array.from({ length: range.max - range.min + 1 }, (_, i) => range.min + i);
  const rowOf = new Map(data.jobs.map((j, i) => [j.id, i]));
  const shown = (j: TimelineJob) => {
    if (!j.starts_at || !j.due_at) return null;
    let s = dayOf(j.starts_at);
    let e = dayOf(j.due_at);
    if (drag?.id === j.id) {
      if (drag.mode === 'move') {
        s += drag.days;
        e += drag.days;
      } else e = Math.max(s, e + drag.days);
    }
    return { s, e };
  };
  const critical = data.jobs.filter((j) => j.critical).length;
  const finish = Math.max(...data.jobs.map((j) => (j.due_at ? dayOf(j.due_at) : 0)));

  return (
    <div className="flex flex-col gap-4">
      <Link
        to={`/jobs/${data.project.id}`}
        className="inline-flex items-center gap-1 text-sm text-text-muted"
      >
        <ArrowLeft aria-hidden className="h-4 w-4" /> {data.project.reference}
      </Link>
      <header className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="text-2xl font-bold">{data.project.title}</h1>
          <p className="text-sm text-text-muted">
            {data.jobs.length} jobs · finishes{' '}
            {finish > 0 ? shortDate(isoAt(finish, 12)) : 'when dates are set'}
            {critical
              ? ` · ${critical} on the critical path (red): if they slip, the project finishes later`
              : ''}
          </p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <div
            role="group"
            aria-label="Zoom"
            className="flex rounded-lg border border-border bg-surface p-1"
          >
            {(['days', 'weeks'] as const).map((z) => (
              <button
                key={z}
                type="button"
                aria-pressed={zoom === z}
                onClick={() => setZoom(z)}
                className={`min-h-8 rounded-md px-3 text-sm ${zoom === z ? 'bg-brand font-semibold text-white' : ''}`}
              >
                {z === 'days' ? 'Days' : 'Weeks'}
              </button>
            ))}
          </div>
          {data.can_edit ? (
            <>
              <Button
                type="button"
                variant={linking !== false ? 'primary' : 'secondary'}
                onClick={() => setLinking(linking === false ? null : false)}
              >
                <Link2 aria-hidden className="h-4 w-4" />{' '}
                {linking === false ? 'Link jobs' : 'Stop linking'}
              </Button>
              <Button
                type="button"
                variant="secondary"
                onClick={() => void baseline()}
                disabled={act.busy}
              >
                <Save aria-hidden className="h-4 w-4" />{' '}
                {data.project.baseline_saved_at ? 'Save a new baseline' : 'Save a baseline'}
              </Button>
              <Button type="button" onClick={() => setAdding(true)}>
                <Plus aria-hidden className="h-4 w-4" /> Add a job
              </Button>
            </>
          ) : null}
        </div>
      </header>

      {linking !== false ? (
        <p role="status" className="rounded-md bg-brand/10 px-3 py-2 text-sm">
          {linking === null
            ? 'Click the job that must finish first.'
            : 'Now click the job that waits for it.'}
        </p>
      ) : null}
      {undo ? (
        <p
          role="status"
          className="flex flex-wrap items-center gap-2 rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-950"
        >
          {undo.length === 1 && undo[0]
            ? `Moved ${undo[0].reference}.`
            : `Moved ${undo[0]?.reference ?? ''}, and ${undo.length - 1} ${undo.length === 2 ? 'job that waits' : 'jobs that wait'} for it moved later too (${undo
                .slice(1)
                .map((m) => m.reference)
                .join(', ')}).`}
          <button
            type="button"
            onClick={() => void undoMove()}
            className="inline-flex items-center gap-1 font-semibold underline"
          >
            <Undo2 aria-hidden className="h-4 w-4" /> Undo
          </button>
          <button
            type="button"
            aria-label="Dismiss"
            onClick={() => setUndo(null)}
            className="ml-auto"
          >
            <X aria-hidden className="h-4 w-4" />
          </button>
        </p>
      ) : null}
      {data.project.baseline_saved_at ? (
        <p className="text-xs text-text-muted">
          Grey lines under the bars are the baseline saved by {data.project.baseline_by} on{' '}
          {shortDate(data.project.baseline_saved_at)}.
        </p>
      ) : null}
      <FormMessage message={act.message} />
      {adding ? (
        <AddJob
          data={data}
          onDone={(d) => {
            if (d) put(d);
            setAdding(false);
          }}
        />
      ) : null}

      <div className="overflow-hidden rounded-xl border border-border bg-surface shadow-sm">
        <div className="flex">
          <div className="shrink-0 border-r border-border" style={{ width: NAME_W }}>
            <div className="h-14 border-b border-border px-3 pt-8 text-xs font-medium text-text-muted">
              Job
            </div>
            {data.jobs.map((j) => (
              <div
                key={j.id}
                className="flex items-center gap-2 border-b border-border/60 px-3"
                style={{ height: ROW }}
              >
                <Link
                  to={`/jobs/${j.id}`}
                  className="min-w-0 flex-1 truncate text-sm hover:underline"
                >
                  <span className="font-mono text-xs text-text-muted">{j.reference}</span> {j.title}
                </Link>
                {j.slipped_days ? (
                  <span className="shrink-0 rounded bg-amber-100 px-1 text-[11px] font-semibold text-amber-900">
                    +{j.slipped_days}d
                  </span>
                ) : null}
              </div>
            ))}
          </div>
          <div
            ref={scroller}
            className="flex-1 overflow-x-auto"
            onPointerMove={onMove}
            onPointerUp={onUp}
            onPointerLeave={onUp}
          >
            <div
              className="relative"
              style={{ width: days.length * W, height: 56 + data.jobs.length * ROW }}
            >
              {days.map((d) => {
                const l = dayLabel(d);
                const weekend = l.dow === 0 || l.dow === 6;
                return (
                  <div
                    key={d}
                    className={`absolute top-0 bottom-0 ${weekend ? 'bg-background' : ''} ${l.dow === 1 ? 'border-l border-border/70' : ''}`}
                    style={{ left: x(d), width: W }}
                  >
                    {zoom === 'days' || l.dow === 1 ? (
                      <span
                        className={`absolute top-8 text-[11px] ${d === range.today ? 'font-bold text-brand' : 'text-text-muted'} ${zoom === 'days' ? 'inset-x-0 text-center' : 'left-1'}`}
                      >
                        {l.d}
                      </span>
                    ) : null}
                  </div>
                );
              })}
              {days
                .filter((d) => d === range.min || dayLabel(d).first)
                .map((d) => (
                  <span
                    key={`m${d}`}
                    className="absolute top-1.5 z-10 bg-surface pr-2 pl-1 text-xs font-semibold whitespace-nowrap"
                    style={{ left: x(d) }}
                  >
                    {dayLabel(d).month}
                  </span>
                ))}
              <div className="absolute top-14 right-0 left-0 border-t border-border" />
              <div
                className="absolute top-0 bottom-0 w-0.5 bg-brand"
                style={{ left: x(range.today) + W / 2 }}
                aria-hidden
              />
              <svg
                className="pointer-events-none absolute inset-0"
                width={days.length * W}
                height={56 + data.jobs.length * ROW}
                aria-hidden
              >
                <defs>
                  <marker
                    id="arrow"
                    viewBox="0 0 8 8"
                    refX="7"
                    refY="4"
                    markerWidth="7"
                    markerHeight="7"
                    orient="auto"
                  >
                    <path d="M0,0 L8,4 L0,8 z" className="fill-text-muted" />
                  </marker>
                </defs>
                {data.dependencies.map((d) => {
                  const a = data.jobs.find((j) => j.id === d.from);
                  const b = data.jobs.find((j) => j.id === d.to);
                  const sa = a && shown(a);
                  const sb = b && shown(b);
                  if (!a || !b || !sa || !sb) return null;
                  const x1 = x(sa.e) + W;
                  const y1 = 56 + (rowOf.get(a.id) ?? 0) * ROW + ROW / 2;
                  const x2 = x(sb.s);
                  const y2 = 56 + (rowOf.get(b.id) ?? 0) * ROW + ROW / 2;
                  const mid = Math.max(x1 + 8, x2 - 8);
                  return (
                    <path
                      key={d.id}
                      d={`M${x1},${y1} H${mid} V${y2} H${x2 - 2}`}
                      fill="none"
                      strokeWidth="1.5"
                      className={a.critical && b.critical ? 'stroke-red-500' : 'stroke-text-muted'}
                      markerEnd="url(#arrow)"
                    />
                  );
                })}
              </svg>
              {data.jobs.map((j, i) => {
                const s = shown(j);
                const top = 56 + i * ROW;
                const base =
                  j.baseline?.starts_at && j.baseline.due_at
                    ? { s: dayOf(j.baseline.starts_at), e: dayOf(j.baseline.due_at) }
                    : null;
                const done = j.status_category === 'done' || j.status_category === 'cancelled';
                const tone = done
                  ? 'bg-slate-300 text-slate-700'
                  : j.late
                    ? 'bg-amber-500 text-white'
                    : j.critical
                      ? 'bg-red-600 text-white'
                      : 'bg-brand text-white';
                const label = `${j.reference} ${j.title}${s ? `, ${shortDate(j.starts_at)} to ${shortDate(j.due_at)}` : ', no dates'}${j.critical ? ', on the critical path' : j.slack_days ? `, ${j.slack_days} spare days` : ''}`;
                const click = () => {
                  if (linking === null) setLinking(j.id);
                  else if (linking) void link(linking, j.id);
                };
                return (
                  <div key={j.id}>
                    {base ? (
                      <div
                        className="absolute h-1 rounded bg-slate-400/60"
                        style={{
                          left: x(base.s),
                          width: (base.e - base.s + 1) * W,
                          top: top + ROW - 9,
                        }}
                        aria-hidden
                      />
                    ) : null}
                    {!s ? (
                      <span
                        className="absolute text-xs text-text-muted"
                        style={{ left: x(range.today) + 8, top: top + 14 }}
                      >
                        No dates yet
                      </span>
                    ) : j.milestone ? (
                      <button
                        type="button"
                        aria-label={`Milestone: ${label}`}
                        onClick={click}
                        onKeyDown={(e) => onKey(e, j)}
                        onPointerDown={(e) => onDown(e, j, 'move')}
                        className={`absolute h-4 w-4 rotate-45 ${j.critical ? 'bg-red-600' : 'bg-violet-600'} ${linking === j.id ? 'ring-4 ring-brand/40' : ''}`}
                        style={{ left: x(s.s) + W / 2 - 8, top: top + ROW / 2 - 8 }}
                      >
                        <Flag aria-hidden className="h-0 w-0" />
                      </button>
                    ) : (
                      <button
                        type="button"
                        aria-label={label}
                        title={label}
                        onClick={click}
                        onKeyDown={(e) => onKey(e, j)}
                        onPointerDown={(e) => onDown(e, j, 'move')}
                        className={`absolute flex items-center overflow-hidden rounded-md px-2 text-left text-xs font-medium shadow-sm ${tone} ${j.can_edit ? 'cursor-grab active:cursor-grabbing' : ''} ${linking === j.id ? 'ring-4 ring-brand/40' : ''} ${drag?.id === j.id ? 'opacity-80' : ''}`}
                        style={{
                          left: x(s.s),
                          width: Math.max(W, (s.e - s.s + 1) * W),
                          top: top + 8,
                          height: ROW - 18,
                        }}
                      >
                        {j.tasks.total ? (
                          <span
                            className="absolute inset-y-0 left-0 bg-black/15"
                            style={{ width: `${(j.tasks.done / j.tasks.total) * 100}%` }}
                            aria-hidden
                          />
                        ) : null}
                        <span className="relative truncate">{zoom === 'days' ? j.title : ''}</span>
                        {j.can_edit ? (
                          <span
                            onPointerDown={(e) => onDown(e, j, 'end')}
                            className="absolute inset-y-0 right-0 w-2 cursor-ew-resize bg-black/10"
                            aria-hidden
                          />
                        ) : null}
                      </button>
                    )}
                    {s &&
                    !j.milestone &&
                    j.owner &&
                    zoom === 'days' &&
                    !data.dependencies.some((dep) => dep.from === j.id) ? (
                      <span
                        className="absolute text-[11px] whitespace-nowrap text-text-muted"
                        style={{ left: x(s.e) + W + 6, top: top + 14 }}
                      >
                        {j.owner}
                      </span>
                    ) : null}
                  </div>
                );
              })}
            </div>
          </div>
        </div>
      </div>
      <div className="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-text-muted">
        <span className="flex items-center gap-1.5">
          <span className="h-2.5 w-5 rounded-sm bg-red-600" /> Critical path
        </span>
        <span className="flex items-center gap-1.5">
          <span className="h-2.5 w-5 rounded-sm bg-brand" /> Has spare days
        </span>
        <span className="flex items-center gap-1.5">
          <span className="h-2.5 w-5 rounded-sm bg-amber-500" /> Late
        </span>
        <span className="flex items-center gap-1.5">
          <span className="h-2.5 w-5 rounded-sm bg-slate-300" /> Done
        </span>
        <span className="flex items-center gap-1.5">
          <span className="h-2.5 w-2.5 rotate-45 bg-violet-600" /> Milestone
        </span>
        <span className="flex items-center gap-1.5">
          <span className="h-1 w-5 rounded bg-slate-400/60" /> Baseline
        </span>
        <span>
          Drag a bar to move it, drag its right edge to change how long it takes, or use the arrow
          keys (Shift changes the end).
        </span>
      </div>

      {data.dependencies.length ? (
        <section
          aria-label="What waits for what"
          className="rounded-xl border border-border bg-surface p-4 shadow-sm"
        >
          <h2 className="mb-2 text-sm font-semibold">What waits for what</h2>
          <ul className="flex flex-col gap-1 text-sm">
            {data.dependencies.map((d) => {
              const a = data.jobs.find((j) => j.id === d.from);
              const b = data.jobs.find((j) => j.id === d.to);
              return (
                <li key={d.id} className="flex items-center gap-2">
                  <span>
                    {b?.reference} {b?.title} waits for {a?.reference} {a?.title}
                    {d.lag_days ? `, plus ${d.lag_days} days` : ''}
                  </span>
                  {data.can_edit ? (
                    <button
                      type="button"
                      aria-label={`Remove: ${b?.reference} waits for ${a?.reference}`}
                      onClick={() => void unlink(d.id)}
                      className="text-text-muted hover:text-danger"
                    >
                      <X aria-hidden className="h-4 w-4" />
                    </button>
                  ) : null}
                </li>
              );
            })}
          </ul>
        </section>
      ) : null}
    </div>
  );
}

function AddJob({ data, onDone }: { data: TimelineData; onDone: (d?: TimelineData) => void }) {
  const save = useSubmit();
  const [title, setTitle] = useState('');
  const [start, setStart] = useState('');
  const [end, setEnd] = useState('');
  const [milestone, setMilestone] = useState(false);
  async function submit() {
    const done = await save.run(async () => {
      const job = await sendJson<{ data: { id: string } }>('POST', 'jobs', {
        company_id: data.project.company_id,
        title,
        starts_at: start ? `${milestone ? end || start : start}T08:00:00+02:00` : null,
        due_at: end || start ? `${end || start}T17:00:00+02:00` : null,
      });
      return sendJson<{ data: TimelineData }>('PUT', `jobs/${job.data.id}/project`, {
        project_id: data.project.id,
        milestone,
      });
    });
    if (done) onDone(done.data);
  }
  const input = 'min-h-11 rounded-md border border-border bg-background px-3';
  return (
    <section
      aria-label="Add a job"
      className={`grid gap-3 rounded-xl border-2 border-brand/40 bg-surface p-4 shadow-sm ${milestone ? 'sm:grid-cols-[2fr_1fr_auto]' : 'sm:grid-cols-[2fr_1fr_1fr_auto]'}`}
    >
      <label className="flex flex-col gap-1 text-sm font-medium">
        What
        <input
          value={title}
          onChange={(e) => setTitle(e.target.value)}
          className={input}
          maxLength={200}
        />
      </label>
      {!milestone ? (
        <label className="flex flex-col gap-1 text-sm font-medium">
          Starts
          <input
            type="date"
            value={start}
            onChange={(e) => setStart(e.target.value)}
            className={input}
          />
        </label>
      ) : null}
      <label className="flex flex-col gap-1 text-sm font-medium">
        {milestone ? 'On' : 'Ends'}
        <input type="date" value={end} onChange={(e) => setEnd(e.target.value)} className={input} />
      </label>
      <label className="flex items-end gap-2 pb-3 text-sm">
        <input
          type="checkbox"
          checked={milestone}
          onChange={(e) => setMilestone(e.target.checked)}
          className="h-4 w-4"
        />{' '}
        Milestone
      </label>
      <div className="col-span-full flex gap-2">
        <Button
          type="button"
          onClick={() => void submit()}
          loading={save.busy}
          disabled={!title.trim()}
        >
          Add to the project
        </Button>
        <Button type="button" variant="ghost" onClick={() => onDone()}>
          Cancel
        </Button>
      </div>
      <div className="col-span-full">
        <FormMessage message={save.message ?? Object.values(save.fieldErrors)[0]} />
      </div>
    </section>
  );
}

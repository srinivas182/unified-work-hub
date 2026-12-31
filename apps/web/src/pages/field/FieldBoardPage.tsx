import { memberCompanies } from '../../lib/permissions';
import { dragCleanCopy } from '../../lib/dragImage';
import { useState, type DragEvent } from 'react';
import { ModuleKpis } from '../../components/ModuleKpis';
import { Link } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import {
  ChevronLeft,
  ClipboardList,
  ChevronRight,
  ListOrdered,
  MapPin,
  TriangleAlert,
  UserX,
} from 'lucide-react';
import { Button, EmptyState } from '../../components/ui';
import { useMe } from '../../lib/api';
import { todayIso } from '../../lib/delivery';
import {
  DAY_FROM,
  DAY_HOURS,
  clock,
  hours,
  offsetMinutes,
  saIso,
  statusTone,
  statusWords,
  suggest,
  timeAt,
  useFieldBoard,
  type FieldBoard,
  type Visit,
} from '../../lib/field';
import { moduleOn } from '../../lib/modules';
import { sendJson } from '../../lib/quotes';
import { VisitDialog } from './VisitDialog';

const SPAN = DAY_HOURS * 60;

function shiftDay(date: string, by: number): string {
  const d = new Date(`${date}T12:00:00+02:00`);
  d.setUTCDate(d.getUTCDate() + by);
  return d.toLocaleDateString('en-CA', { timeZone: 'Africa/Johannesburg' });
}

/**
 * The field dispatch board (Sprint 42A, ADR-0118): a row per technician on a
 * 07:00 to 19:00 timeline. Drag a visit from "Still to plan" (or another row)
 * onto a technician at a time; click a visit to change it; "Route order" puts
 * someone's day in order. Warnings show two visits at once, leave and long days.
 */
export function FieldBoardPage() {
  const me = useMe();
  const queryClient = useQueryClient();
  const companies = memberCompanies(me.data).filter((c) => moduleOn(me.data, 'field', c.id));
  const [companyId, setCompanyId] = useState('');
  const company = companyId || companies[0]?.id || '';
  const [date, setDate] = useState(() => todayIso());
  const board = useFieldBoard(company, date);
  const [dragging, setDragging] = useState<Visit | null>(null);
  const [open, setOpen] = useState<Visit | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [now] = useState(() => Date.now());
  const [stretch, setStretch] = useState<{ id: string; minutes: number } | null>(null);

  /** Drag a visit's right edge to make it longer or shorter, in 15-minute steps. */
  function resize(e: React.PointerEvent<HTMLSpanElement>, v: Visit) {
    e.stopPropagation();
    e.preventDefault();
    const row = (
      e.currentTarget.closest('[data-row]') as HTMLElement | null
    )?.getBoundingClientRect();
    if (!row) return;
    const startX = e.clientX;
    let minutes = v.minutes;
    const onMove = (ev: PointerEvent) => {
      minutes = Math.min(
        720,
        Math.max(
          15,
          Math.round((v.minutes + ((ev.clientX - startX) / row.width) * SPAN) / 15) * 15,
        ),
      );
      setStretch({ id: v.id, minutes });
    };
    const onUp = () => {
      window.removeEventListener('pointermove', onMove);
      window.removeEventListener('pointerup', onUp);
      setStretch(null);
      if (minutes !== v.minutes)
        void sendJson('PATCH', `visits/${v.id}`, { minutes })
          .then(() => queryClient.invalidateQueries({ queryKey: ['field'] }))
          .catch((er: { detail?: string }) =>
            setError(er.detail ?? 'That didn’t change. Try again.'),
          );
    };
    window.addEventListener('pointermove', onMove);
    window.addEventListener('pointerup', onUp);
  }
  const key = ['field', 'board', company, date];

  async function place(v: Visit, technicianId: string | null, time: string | null) {
    setError(null);
    try {
      await sendJson('PATCH', `visits/${v.id}`, {
        technician_id: technicianId,
        ...(time ? { starts_at: saIso(date, time) } : {}),
      });
      await queryClient.invalidateQueries({ queryKey: ['field'] });
    } catch (e) {
      setError((e as { detail?: string }).detail ?? 'That didn’t move. Try again.');
    }
  }
  async function order(technicianId: string) {
    const r = await sendJson<{ data: FieldBoard }>('POST', 'field/route-order', {
      company_id: company,
      technician_id: technicianId,
      date,
    });
    queryClient.setQueryData(key, r.data);
  }
  function drop(e: DragEvent<HTMLDivElement>, technicianId: string) {
    e.preventDefault();
    if (!dragging) return;
    const box = e.currentTarget.getBoundingClientRect();
    void place(dragging, technicianId, timeAt((e.clientX - box.left) / box.width));
    setDragging(null);
  }

  if (me.data && companies.length === 0)
    return (
      <EmptyState
        icon={MapPin}
        title="Field service is off"
        message="An owner can switch it on in Settings → Modules."
      />
    );
  const b = board.data;
  const isToday = date === todayIso();
  const nowLeft = isToday ? offsetMinutes(new Date(now).toISOString()) / SPAN : -1;

  return (
    <div className="flex flex-col gap-4">
      <header className="flex flex-wrap items-center gap-3">
        <h1 className="flex-1 text-2xl font-semibold">Visits</h1>
        <Link
          to="/visits/cards"
          className="inline-flex min-h-10 items-center gap-1.5 rounded-md border border-border bg-surface px-3 text-sm font-semibold"
        >
          <ClipboardList aria-hidden className="h-4 w-4" /> Job cards
        </Link>
        {companies.length > 1 ? (
          <select
            aria-label="Company"
            value={company}
            onChange={(e) => setCompanyId(e.target.value)}
            className="min-h-10 rounded-md border border-border bg-surface px-2 text-sm"
          >
            {companies.map((c) => (
              <option key={c.id} value={c.id}>
                {c.name}
              </option>
            ))}
          </select>
        ) : null}
        <div className="flex items-center gap-1">
          <Button
            variant="ghost"
            className="min-h-10 px-2"
            aria-label="Day before"
            onClick={() => setDate((d) => shiftDay(d, -1))}
          >
            <ChevronLeft aria-hidden className="h-5 w-5" />
          </Button>
          <input
            type="date"
            aria-label="Day"
            value={date}
            onChange={(e) => e.target.value && setDate(e.target.value)}
            className="min-h-10 rounded-md border border-border bg-surface px-2 text-sm"
          />
          <Button
            variant="ghost"
            className="min-h-10 px-2"
            aria-label="Next day"
            onClick={() => setDate((d) => shiftDay(d, 1))}
          >
            <ChevronRight aria-hidden className="h-5 w-5" />
          </Button>
          {!isToday ? (
            <Button
              variant="secondary"
              className="min-h-10 px-3"
              onClick={() => setDate(todayIso())}
            >
              Today
            </Button>
          ) : null}
        </div>
      </header>
      {company ? <ModuleKpis module="field" companyId={company} /> : null}

      {b ? (
        <p className="text-sm text-text-muted">
          {b.summary.visits} {b.summary.visits === 1 ? 'visit' : 'visits'} booked · {b.summary.done}{' '}
          done ·{' '}
          <span className={b.summary.waiting > 0 ? 'font-semibold text-amber-800' : ''}>
            {b.summary.waiting} still to plan
          </span>
          {b.summary.late > 0 ? (
            <span className="font-semibold text-red-700">
              {' '}
              · {b.summary.late} missed on earlier days
            </span>
          ) : null}
        </p>
      ) : null}
      {error ? (
        <p role="alert" className="text-sm text-red-700">
          {error}
        </p>
      ) : null}

      <div className="grid gap-4 xl:grid-cols-[18rem_1fr]">
        <aside
          aria-label="Still to plan"
          className="flex flex-col gap-2 rounded-xl bg-amber-50 p-3"
          onDragOver={(e) => e.preventDefault()}
          onDrop={(e) => {
            e.preventDefault();
            if (dragging) void place(dragging, null, null);
            setDragging(null);
          }}
        >
          <h2 className="font-semibold">Still to plan</h2>
          {(b?.late ?? []).length > 0 ? (
            <>
              <h3 className="text-xs font-semibold uppercase tracking-wide text-red-700">Missed</h3>
              {b!.late.map((v) => (
                <Card key={v.id} v={v} late onOpen={setOpen} onDrag={setDragging} />
              ))}
            </>
          ) : null}
          {(b?.waiting ?? []).length === 0 && (b?.late ?? []).length === 0 ? (
            <p className="rounded-lg border border-dashed border-amber-300 p-4 text-center text-xs text-text-muted">
              Every visit has a technician and a time. Book visits on a job.
            </p>
          ) : null}
          {(b?.waiting ?? []).map((v) => (
            <Card key={v.id} v={v} onOpen={setOpen} onDrag={setDragging} />
          ))}
          <p className="mt-1 text-xs text-text-muted">
            Drag onto a technician at a time, or click to choose.
          </p>
        </aside>

        <section
          aria-label="Technicians"
          tabIndex={0}
          className="overflow-x-auto rounded-xl border border-border bg-surface"
        >
          <div className="min-w-[56rem]">
            <div className="grid grid-cols-[12rem_1fr] border-b border-border text-xs text-text-muted">
              <span className="px-3 py-2 font-semibold">Technician</span>
              <div className="relative h-8">
                {Array.from({ length: DAY_HOURS }, (_, i) => (
                  <span
                    key={i}
                    className="absolute top-2 -translate-x-1/2"
                    style={{ left: `${(i / DAY_HOURS) * 100}%` }}
                  >
                    {i === 0 ? '' : `${String(DAY_FROM + i).padStart(2, '0')}:00`}
                  </span>
                ))}
              </div>
            </div>
            {(b?.technicians ?? []).map((t) => (
              <div
                key={t.id}
                className={`grid grid-cols-[12rem_1fr] border-b border-border last:border-0 ${t.away ? 'bg-slate-50' : ''}`}
              >
                <div className="flex flex-col gap-1 px-3 py-2">
                  <span className="flex items-center gap-1 font-medium">
                    {t.away ? <UserX aria-hidden className="h-4 w-4 text-text-muted" /> : null}
                    {t.name}
                  </span>
                  <span className="text-xs text-text-muted">
                    {t.away
                      ? 'On leave'
                      : t.booked_minutes > 0
                        ? `${hours(t.booked_minutes)} booked`
                        : 'Free'}
                  </span>
                  {t.visits.filter((v) => v.status === 'planned').length > 1 ? (
                    <button
                      type="button"
                      onClick={() => void order(t.id)}
                      className="flex items-center gap-1 self-start text-xs font-semibold text-brand hover:underline"
                    >
                      <ListOrdered aria-hidden className="h-3.5 w-3.5" /> Route order
                    </button>
                  ) : null}
                </div>
                <div className="flex flex-col">
                  <div
                    role="group"
                    aria-label={`${t.name}'s day`}
                    data-row
                    onDragOver={(e) => e.preventDefault()}
                    onDrop={(e) => drop(e, t.id)}
                    className="relative h-24"
                    style={{
                      backgroundImage:
                        'linear-gradient(to right, var(--uwh-color-border) 1px, transparent 1px)',
                      backgroundSize: `${100 / DAY_HOURS}% 100%`,
                    }}
                  >
                    {nowLeft > 0 && nowLeft < 1 ? (
                      <span
                        aria-hidden
                        className="absolute inset-y-0 w-0.5 bg-red-500/70"
                        style={{ left: `${nowLeft * 100}%` }}
                      />
                    ) : null}
                    {lanesOf(t.visits).map(({ v, lane, lanes }) => {
                      const left = Math.max(0, offsetMinutes(v.starts_at!)) / SPAN;
                      const length = stretch?.id === v.id ? stretch.minutes : v.minutes;
                      const width =
                        Math.min(length, SPAN - Math.max(0, offsetMinutes(v.starts_at!))) / SPAN;
                      const clash = t.warnings.some(
                        (w) => w.kind === 'overlap' && w.visit_ids?.includes(v.id),
                      );
                      return (
                        <button
                          key={v.id}
                          type="button"
                          draggable={v.status === 'planned'}
                          onDragStart={() => setDragging(v)}
                          onClick={() => setOpen(v)}
                          title={`${clock(v.starts_at!)} ${v.job?.reference ?? ''} ${v.job?.title ?? ''}${v.address ? `, ${v.address}` : ''} · ${statusWords[v.status]}`}
                          className={`absolute overflow-hidden rounded-md border px-1.5 py-1 text-left text-xs leading-tight ${statusTone[v.status]} ${clash ? 'ring-2 ring-red-500' : ''}`}
                          style={{
                            left: `calc(${left * 100}% + 2px)`,
                            width: `calc(${Math.max(width, 0.03) * 100}% - 4px)`,
                            top: `calc(${(lane / lanes) * 100}% + 4px)`,
                            height: `calc(${100 / lanes}% - 8px)`,
                          }}
                        >
                          <span className="block truncate font-semibold">
                            {clock(v.starts_at!)}
                          </span>
                          <span className="block truncate">{v.job?.reference}</span>
                          {lanes === 1 ? (
                            <span className="block truncate text-text-muted">
                              {v.area ?? v.job?.title}
                            </span>
                          ) : null}
                          {v.status !== 'planned' && lanes === 1 ? (
                            <span className="block truncate">{statusWords[v.status]}</span>
                          ) : null}
                          {v.status === 'planned' ? (
                            <span
                              aria-hidden
                              title="Drag to change how long"
                              onPointerDown={(e) => resize(e, v)}
                              onClick={(e) => e.stopPropagation()}
                              className="absolute inset-y-0 right-0 w-2 cursor-ew-resize rounded-r-md hover:bg-brand/30"
                            />
                          ) : null}
                          {stretch?.id === v.id ? (
                            <span className="absolute right-3 bottom-1 rounded bg-text px-1 text-[10px] text-background">
                              {hours(stretch.minutes)}
                            </span>
                          ) : null}
                        </button>
                      );
                    })}
                  </div>
                  {t.warnings.length > 0 ? (
                    <ul className="flex flex-wrap gap-x-3 px-2 pb-2 text-xs text-red-700">
                      {t.warnings.map((w) => (
                        <li key={w.kind + w.text} className="flex items-center gap-1">
                          <TriangleAlert aria-hidden className="h-3.5 w-3.5" /> {w.text}
                        </li>
                      ))}
                    </ul>
                  ) : null}
                </div>
              </div>
            ))}
            {b && b.technicians.length === 0 ? (
              <p className="p-6 text-center text-sm text-text-muted">
                Nobody to send yet. Invite your technicians first.
              </p>
            ) : null}
          </div>
        </section>
      </div>

      {open ? (
        <VisitDialog
          companyId={open.company_id}
          visit={open}
          defaults={{ date }}
          suggestion={
            b && !open.technician_id && open.status === 'planned'
              ? suggest(b, open.minutes, isToday ? clock(new Date(now).toISOString()) : undefined)
              : null
          }
          onClose={() => setOpen(null)}
        />
      ) : null}
    </div>
  );
}

/** Visits that overlap sit in lanes, one above the other, so none hides another. */
function lanesOf(visits: Visit[]): { v: Visit; lane: number; lanes: number }[] {
  const ends: number[] = [];
  const placed = visits.map((v) => {
    const start = new Date(v.starts_at!).getTime();
    let lane = ends.findIndex((end) => end <= start);
    if (lane === -1) lane = ends.length;
    ends[lane] = start + v.minutes * 60_000;
    return { v, lane };
  });
  const lanes = Math.max(1, ends.length);
  return placed.map((p) => ({ ...p, lanes }));
}

function Card({
  v,
  late,
  onOpen,
  onDrag,
}: {
  v: Visit;
  late?: boolean;
  onOpen: (v: Visit) => void;
  onDrag: (v: Visit) => void;
}) {
  return (
    <div
      draggable
      onDragStart={(e) => {
        dragCleanCopy(e);
        onDrag(v);
      }}
      className={`flex flex-col gap-0.5 rounded-lg border bg-surface p-2.5 text-sm shadow-sm ${late ? 'border-red-300' : 'border-border'}`}
    >
      <button type="button" onClick={() => onOpen(v)} className="text-left">
        <span className="font-semibold">{v.job?.reference}</span> {v.job?.title}
        <span className="block text-xs text-text-muted">
          {v.starts_at
            ? `${late ? 'Was ' : ''}${new Date(v.starts_at).toLocaleDateString('en-ZA', { day: 'numeric', month: 'short', timeZone: 'Africa/Johannesburg' })} ${clock(v.starts_at)} · `
            : ''}
          {hours(v.minutes)}
          {v.area ? ` · ${v.area}` : ''}
          {v.technician ? ` · ${v.technician}` : ''}
        </span>
      </button>
      {v.job ? (
        <Link to={`/jobs/${v.job.id}`} className="self-start text-xs text-brand hover:underline">
          Open the job
        </Link>
      ) : null}
    </div>
  );
}

import { useState, type DragEvent, type PointerEvent as ReactPointerEvent } from 'react';
import { CalendarDays as CalendarDaysIcon, ChevronLeft, ChevronRight, Plus } from 'lucide-react';
import { FormMessage } from '../auth/AuthLayout';
import { Link, useSearchParams } from 'react-router';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Button, Card, EmptyState } from '../../components/ui';
import { api, unwrap, useMe } from '../../lib/api';
import {
  addDays,
  kindLabel,
  sameDay,
  startOfWeek,
  time,
  type CalendarEntry,
  type Deadline,
} from '../../lib/calendar';
import { getJson } from '../../lib/jobs';
import { companiesWhere } from '../../lib/permissions';
import { BookForm } from './BookForm';
import { confirmAction } from '../../lib/confirm';
import { Loading } from '../../components/PageState';

type View = 'month' | 'week' | 'day';

const kindStyle: Record<CalendarEntry['kind'], string> = {
  site_visit: 'border-l-brand bg-brand/10 text-text',
  meeting: 'border-l-violet-500 bg-violet-50 text-text',
  external: 'border-l-slate-400 bg-slate-100 text-text-muted',
  busy: 'border-l-slate-300 bg-slate-50 text-text-muted',
  away: 'border-l-amber-500 bg-amber-50 text-text',
};

function startOfMonthGrid(d: Date): Date {
  return startOfWeek(new Date(d.getFullYear(), d.getMonth(), 1));
}

function startOfDay(d: Date): Date {
  return new Date(d.getFullYear(), d.getMonth(), d.getDate());
}

/**
 * The calendar (Sprint 20B): a month, a week or a day. Drag a meeting or
 * site visit to another day (or hour, in the day view) to move it; everyone
 * taking part gets the new time.
 */
export function CalendarPage() {
  const me = useMe();
  const queryClient = useQueryClient();
  const [params, setParams] = useSearchParams();
  const [view, setView] = useState<View>('week');
  const [anchor, setAnchor] = useState(() => startOfDay(new Date()));
  const [booking, setBooking] = useState(false);
  const [person, setPerson] = useState<string>('');
  const [over, setOver] = useState<string | null>(null);
  const [message, setMessage] = useState<string>();
  const companyId = companiesWhere(me.data, 'calendar.event.view')[0];

  const start =
    view === 'month'
      ? startOfMonthGrid(anchor)
      : view === 'week'
        ? startOfWeek(anchor)
        : startOfDay(anchor);
  const length = view === 'month' ? 42 : view === 'week' ? 7 : 1;
  const from = start.toISOString();
  const to = addDays(start, length).toISOString();
  const key = ['calendar', from, to, person];
  const range = useQuery({
    queryKey: key,
    queryFn: () =>
      getJson<{ events: CalendarEntry[]; deadlines: Deadline[] }>(
        `calendar/events?${new URLSearchParams({ from, to, ...(person ? { 'people[]': person } : {}) })}`,
      ),
  });
  const open = range.data?.events.find((e) => e.id === params.get('event'));
  const days = Array.from({ length }, (_, i) => addDays(start, i));

  function step(by: -1 | 1) {
    if (view === 'month') setAnchor(new Date(anchor.getFullYear(), anchor.getMonth() + by, 1));
    else setAnchor(addDays(anchor, by * (view === 'week' ? 7 : 1)));
  }

  const title =
    view === 'month'
      ? anchor.toLocaleDateString('en-ZA', { month: 'long', year: 'numeric' })
      : view === 'week'
        ? `${start.toLocaleDateString('en-ZA', { day: 'numeric', month: 'short' })} – ${addDays(start, 6).toLocaleDateString('en-ZA', { day: 'numeric', month: 'short' })}`
        : anchor.toLocaleDateString('en-ZA', { weekday: 'long', day: 'numeric', month: 'long' });

  /** Moves an event to a new day (keeping its time) or a new hour, keeping its length. */
  async function moveTo(id: string, day: Date, hour?: number) {
    setMessage(undefined);
    const e = range.data?.events.find((x) => x.id === id);
    if (!e || !e.can.change)
      return setMessage('You can’t move that one: ask the person who booked it.');
    const oldStart = new Date(e.starts_at);
    const length = new Date(e.ends_at).getTime() - oldStart.getTime();
    const next = new Date(
      day.getFullYear(),
      day.getMonth(),
      day.getDate(),
      hour ?? oldStart.getHours(),
      hour === undefined ? oldStart.getMinutes() : 0,
    );
    if (next.getTime() === oldStart.getTime()) return;
    queryClient.setQueryData(key, (old: typeof range.data) =>
      old
        ? {
            ...old,
            events: old.events.map((x) =>
              x.id === id
                ? {
                    ...x,
                    starts_at: next.toISOString(),
                    ends_at: new Date(next.getTime() + length).toISOString(),
                  }
                : x,
            ),
          }
        : old,
    );
    const result = await api.PATCH('/calendar/events/{event}', {
      params: { path: { event: id } },
      body: {
        starts_at: next.toISOString(),
        ends_at: new Date(next.getTime() + length).toISOString(),
      } as never,
    });
    if (result.error)
      setMessage((result.error as { detail?: string }).detail ?? 'That couldn’t be moved.');
    else
      setMessage(
        `Moved “${e.title}” to ${next.toLocaleString('en-ZA', { weekday: 'short', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' })}. Everyone taking part is told.`,
      );
    await queryClient.invalidateQueries({ queryKey: ['calendar'] });
  }

  /** Changes when an event ends (drag its bottom edge in the day view), in 15-minute steps. */
  async function resizeTo(id: string, endsAt: Date) {
    setMessage(undefined);
    const e = range.data?.events.find((x) => x.id === id);
    if (!e || !e.can.change)
      return setMessage('You can’t change that one: ask the person who booked it.');
    const startsAt = new Date(e.starts_at);
    const end = new Date(Math.max(endsAt.getTime(), startsAt.getTime() + 15 * 60_000));
    if (end.getTime() === new Date(e.ends_at).getTime()) return;
    queryClient.setQueryData(key, (old: typeof range.data) =>
      old
        ? {
            ...old,
            events: old.events.map((x) => (x.id === id ? { ...x, ends_at: end.toISOString() } : x)),
          }
        : old,
    );
    const result = await api.PATCH('/calendar/events/{event}', {
      params: { path: { event: id } },
      body: { starts_at: startsAt.toISOString(), ends_at: end.toISOString() } as never,
    });
    if (result.error)
      setMessage((result.error as { detail?: string }).detail ?? 'That couldn’t be changed.');
    else
      setMessage(
        `“${e.title}” now ends at ${time(end.toISOString())}. Everyone taking part is told.`,
      );
    await queryClient.invalidateQueries({ queryKey: ['calendar'] });
  }

  const drop = (slot: string, day: Date, hour?: number) => ({
    onDragOver: (ev: DragEvent) => {
      ev.preventDefault();
      if (over !== slot) setOver(slot);
    },
    onDragLeave: () => setOver(null),
    onDrop: (ev: DragEvent) => {
      setOver(null);
      void moveTo(ev.dataTransfer.getData('text/plain'), day, hour);
    },
  });

  function Chip({ e }: { e: CalendarEntry }) {
    return (
      <button
        type="button"
        draggable={e.can.change}
        onDragStart={(ev) => ev.dataTransfer.setData('text/plain', e.id)}
        onClick={() => setParams({ event: e.id })}
        title={e.title}
        className={`w-full truncate rounded border-l-4 px-1.5 py-1 text-left text-xs ${kindStyle[e.kind]} ${e.can.change ? 'cursor-grab' : ''}`}
      >
        <span className="font-semibold">{e.all_day ? 'All day' : time(e.starts_at)}</span> {e.title}
      </button>
    );
  }

  const eventsOn = (day: Date) =>
    range.data?.events.filter((e) => sameDay(new Date(e.starts_at), day)) ?? [];
  const dueOn = (day: Date) =>
    range.data?.deadlines.filter((d) => sameDay(new Date(d.due_at), day)) ?? [];

  return (
    <div className="flex flex-col gap-4">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <h1 className="text-2xl font-bold">Calendar</h1>
        <div className="flex flex-wrap items-center gap-2">
          <div
            role="tablist"
            aria-label="View"
            className="flex rounded-lg border border-border bg-surface p-0.5"
          >
            {(['month', 'week', 'day'] as const).map((v) => (
              <button
                key={v}
                role="tab"
                type="button"
                aria-selected={view === v}
                onClick={() => setView(v)}
                className={`min-h-9 rounded-md px-3 text-sm capitalize ${view === v ? 'bg-brand font-semibold text-brand-contrast' : 'text-text-muted'}`}
              >
                {v}
              </button>
            ))}
          </div>
          <Button variant="ghost" onClick={() => step(-1)} aria-label={`Previous ${view}`}>
            <ChevronLeft aria-hidden className="h-4 w-4" />
          </Button>
          <span className="min-w-40 text-center text-sm font-semibold">{title}</span>
          <Button variant="ghost" onClick={() => step(1)} aria-label={`Next ${view}`}>
            <ChevronRight aria-hidden className="h-4 w-4" />
          </Button>
          <Button variant="secondary" onClick={() => setAnchor(startOfDay(new Date()))}>
            Today
          </Button>
          <PersonPicker companyId={companyId} value={person} onChange={setPerson} />
          <Button onClick={() => setBooking(!booking)}>
            <Plus aria-hidden className="mr-1 inline h-4 w-4" />
            Book
          </Button>
          <Link to="/settings/calendar" className="text-sm underline">
            Connect Outlook or Google
          </Link>
        </div>
      </div>

      {booking ? (
        <Card title="Book a meeting or site visit">
          <BookForm
            companyId={companyId}
            onBooked={() => {
              setBooking(false);
              void queryClient.invalidateQueries({ queryKey: ['calendar'] });
            }}
          />
        </Card>
      ) : null}
      <FormMessage message={message} />

      {open ? (
        <EntryCard
          entry={open}
          onClose={() => setParams({})}
          onChanged={() => void queryClient.invalidateQueries({ queryKey: ['calendar'] })}
        />
      ) : null}

      {view === 'day' ? (
        <div className="overflow-hidden rounded-xl border border-border bg-surface">
          {dueOn(anchor).length > 0 ? (
            <div className="flex flex-wrap gap-2 border-b border-border p-2">
              {dueOn(anchor).map((d) => (
                <Link
                  key={d.id}
                  to={`/jobs/${d.id}`}
                  className="rounded-full border border-dashed border-warning px-2 py-0.5 text-xs"
                >
                  Due {time(d.due_at)} · {d.reference} {d.title}
                </Link>
              ))}
            </div>
          ) : null}
          <DayTimeline
            day={anchor}
            events={eventsOn(anchor).filter((e) => !e.all_day)}
            allDay={eventsOn(anchor).filter((e) => e.all_day)}
            over={over}
            drop={drop}
            onOpen={(id) => setParams({ event: id })}
            onResize={(id, end) => void resizeTo(id, end)}
          />
        </div>
      ) : (
        <div className="overflow-hidden rounded-xl border border-border">
          <div className="hidden grid-cols-7 bg-surface-muted text-xs font-semibold text-text-muted md:grid">
            {['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'].map((d) => (
              <span key={d} className="px-2 py-1.5">
                {d}
              </span>
            ))}
          </div>
          <ol className="grid md:grid-cols-7">
            {days.map((day) => {
              const slot = day.toISOString();
              const today = sameDay(day, new Date());
              const outside = view === 'month' && day.getMonth() !== anchor.getMonth();
              const events = eventsOn(day);
              const due = dueOn(day);
              const max = view === 'month' ? 3 : 20;
              return (
                <li
                  key={slot}
                  aria-label={day.toLocaleDateString('en-ZA', {
                    weekday: 'long',
                    day: 'numeric',
                    month: 'long',
                  })}
                  className={`flex flex-col gap-1 border-t border-l border-border p-1.5 ${view === 'month' ? 'min-h-28' : 'min-h-48'} ${over === slot ? 'bg-brand/10' : outside ? 'bg-background' : 'bg-surface'}`}
                  {...drop(slot, day)}
                >
                  <button
                    type="button"
                    onClick={() => {
                      setAnchor(day);
                      setView('day');
                    }}
                    className={`self-start rounded-full px-1.5 text-xs font-semibold ${today ? 'bg-brand text-brand-contrast' : outside ? 'text-text-muted/60' : 'text-text-muted'}`}
                  >
                    {view === 'week'
                      ? day.toLocaleDateString('en-ZA', { weekday: 'short', day: 'numeric' })
                      : day.getDate()}
                  </button>
                  {events.slice(0, max).map((e) => (
                    <Chip key={e.id} e={e} />
                  ))}
                  {due.slice(0, Math.max(0, max - events.length)).map((d) => (
                    <Link
                      key={d.id}
                      to={`/jobs/${d.id}`}
                      className="truncate rounded border border-dashed border-warning px-1.5 py-0.5 text-xs"
                    >
                      Due {time(d.due_at)} · {d.reference}
                    </Link>
                  ))}
                  {events.length + due.length > max ? (
                    <button
                      type="button"
                      className="text-left text-xs text-text-muted underline"
                      onClick={() => {
                        setAnchor(day);
                        setView('day');
                      }}
                    >
                      {events.length + due.length - max} more
                    </button>
                  ) : null}
                </li>
              );
            })}
          </ol>
        </div>
      )}
      {range.isLoading ? <Loading /> : null}
      {range.data && range.data.events.length === 0 && range.data.deadlines.length === 0 ? (
        <EmptyState
          icon={CalendarDaysIcon}
          title={`A free ${view}`}
          message="Book a site visit from a job, or a meeting here. Connect Outlook or Google to see everything in one place."
        />
      ) : null}
      <p className="text-xs text-text-muted">
        Drag a meeting or site visit to another day to move it. Click a day to see it hour by hour,
        then drag the bottom edge of an event to make it longer or shorter.
      </p>
    </div>
  );
}

const FIRST_HOUR = 7;
const LAST_HOUR = 20;
const HOUR_PX = 56;

/** Side-by-side lanes for events that overlap; events that don't overlap get the full width. */
function lanes(events: CalendarEntry[]): Map<string, { lane: number; of: number }> {
  const sorted = [...events].sort((a, b) => a.starts_at.localeCompare(b.starts_at));
  const out = new Map<string, { lane: number; of: number }>();
  let cluster: { id: string; lane: number }[] = [];
  let ends: number[] = [];
  let clusterEnd = 0;
  const close = () => {
    for (const c of cluster) out.set(c.id, { lane: c.lane, of: Math.max(1, ends.length) });
    cluster = [];
    ends = [];
  };
  for (const e of sorted) {
    const start = new Date(e.starts_at).getTime();
    const end = new Date(e.ends_at).getTime();
    if (cluster.length > 0 && start >= clusterEnd) close();
    let lane = ends.findIndex((x) => x <= start);
    if (lane === -1) lane = ends.length;
    ends[lane] = end;
    cluster.push({ id: e.id, lane });
    clusterEnd = Math.max(clusterEnd, end);
  }
  close();
  return out;
}

/**
 * One day, hour by hour, with each event as a block as long as it lasts. Drag
 * a block to another hour; drag its bottom edge to change when it ends.
 */
function DayTimeline({
  day,
  events,
  allDay,
  over,
  drop,
  onOpen,
  onResize,
}: {
  day: Date;
  events: CalendarEntry[];
  allDay: CalendarEntry[];
  over: string | null;
  drop: (
    slot: string,
    day: Date,
    hour?: number,
  ) => {
    onDragOver: (ev: DragEvent) => void;
    onDragLeave: () => void;
    onDrop: (ev: DragEvent) => void;
  };
  onOpen: (id: string) => void;
  onResize: (id: string, end: Date) => void;
}) {
  const [stretch, setStretch] = useState<{ id: string; end: Date } | null>(null);
  const hours = Array.from({ length: LAST_HOUR - FIRST_HOUR }, (_, i) => FIRST_HOUR + i);
  const placed = lanes(events);
  const minutesFrom7 = (d: Date) => (d.getHours() - FIRST_HOUR) * 60 + d.getMinutes();
  const pxPerMin = HOUR_PX / 60;

  function startStretch(event: ReactPointerEvent, e: CalendarEntry) {
    event.preventDefault();
    event.stopPropagation();
    const startY = event.clientY;
    const originalEnd = new Date(e.ends_at);
    let latest = originalEnd;
    const onMove = (m: PointerEvent) => {
      const minutes = Math.round((m.clientY - startY) / pxPerMin / 15) * 15;
      latest = new Date(originalEnd.getTime() + minutes * 60_000);
      setStretch({ id: e.id, end: latest });
    };
    const onUp = () => {
      window.removeEventListener('pointermove', onMove);
      window.removeEventListener('pointerup', onUp);
      setStretch(null);
      onResize(e.id, latest);
    };
    window.addEventListener('pointermove', onMove);
    window.addEventListener('pointerup', onUp);
  }

  return (
    <div>
      {allDay.length > 0 ? (
        <div className="flex flex-wrap gap-1 border-b border-border p-2">
          {allDay.map((e) => (
            <button
              key={e.id}
              type="button"
              onClick={() => onOpen(e.id)}
              className={`rounded border-l-4 px-2 py-1 text-xs ${kindStyle[e.kind]}`}
            >
              <span className="font-semibold">All day</span> {e.title}
            </button>
          ))}
        </div>
      ) : null}
      <div className="relative">
        <ol>
          {hours.map((h) => {
            const slot = `h-${h}`;
            return (
              <li
                key={h}
                aria-label={`${String(h).padStart(2, '0')}:00`}
                style={{ height: HOUR_PX }}
                className={`grid grid-cols-[4rem_1fr] border-t border-border first:border-t-0 ${over === slot ? 'bg-brand/10' : ''}`}
                {...drop(slot, day, h)}
              >
                <span className="p-2 text-xs text-text-muted">{String(h).padStart(2, '0')}:00</span>
                <span />
              </li>
            );
          })}
        </ol>
        <div className="pointer-events-none absolute inset-y-0 right-2 left-16">
          {events.map((e) => {
            const start = new Date(e.starts_at);
            const end = stretch?.id === e.id ? stretch.end : new Date(e.ends_at);
            const top = Math.max(0, minutesFrom7(start)) * pxPerMin;
            const height = Math.max(26, ((end.getTime() - start.getTime()) / 60_000) * pxPerMin);
            const lane = placed.get(e.id) ?? { lane: 0, of: 1 };
            return (
              <div
                key={e.id}
                draggable={e.can.change}
                onDragStart={(ev) => ev.dataTransfer.setData('text/plain', e.id)}
                className={`pointer-events-auto absolute overflow-hidden rounded-md border-l-4 text-xs shadow-sm ${kindStyle[e.kind]} ${e.can.change ? 'cursor-grab' : ''}`}
                style={{
                  top,
                  height,
                  left: `calc(${(lane.lane / lane.of) * 100}% + 2px)`,
                  width: `calc(${100 / lane.of}% - 4px)`,
                }}
              >
                <button
                  type="button"
                  onClick={() => onOpen(e.id)}
                  className="block h-full w-full px-2 py-1 text-left"
                >
                  {height < 44 ? (
                    <span className="block truncate">
                      <span className="font-semibold">{time(e.starts_at)}</span> {e.title}
                    </span>
                  ) : (
                    <>
                      <span className="block font-semibold">
                        {time(e.starts_at)} – {time(end.toISOString())}
                      </span>
                      <span className="block truncate">{e.title}</span>
                    </>
                  )}
                </button>
                {e.can.change ? (
                  <span
                    role="separator"
                    aria-label={`Drag to change when “${e.title}” ends`}
                    onPointerDown={(ev) => startStretch(ev, e)}
                    className="absolute inset-x-0 bottom-0 h-2 cursor-ns-resize bg-black/0 hover:bg-black/10"
                  />
                ) : null}
              </div>
            );
          })}
        </div>
      </div>
    </div>
  );
}

function PersonPicker({
  companyId,
  value,
  onChange,
}: {
  companyId: string | undefined;
  value: string;
  onChange: (v: string) => void;
}) {
  const people = useQuery({
    throwOnError: false, // a small extra: it stays hidden if this fails
    queryKey: ['assignable', companyId],
    queryFn: async () =>
      (await getJson<{ data: { id: string; name: string }[] }>(`companies/${companyId}/assignable`))
        .data,
    enabled: Boolean(companyId),
    retry: false,
  });
  if (!people.data) return null;
  return (
    <select
      aria-label="Whose calendar"
      value={value}
      onChange={(e) => onChange(e.currentTarget.value)}
      className="min-h-10 rounded-md border border-border bg-surface px-2 text-sm"
    >
      <option value="">My calendar</option>
      {people.data.map((p) => (
        <option key={p.id} value={p.id}>
          {p.name}
        </option>
      ))}
    </select>
  );
}

function EntryCard({
  entry,
  onClose,
  onChanged,
}: {
  entry: CalendarEntry;
  onClose: () => void;
  onChanged: () => void;
}) {
  const [notes, setNotes] = useState(entry.notes ?? '');
  const [saved, setSaved] = useState(false);

  async function saveNotes() {
    unwrap(
      await api.PUT('/calendar/events/{event}/notes', {
        params: { path: { event: entry.id } },
        body: { notes } as never,
      }),
    );
    setSaved(true);
    onChanged();
  }

  /** Keyboard-friendly way to make it longer or shorter (the day view also lets you drag). */
  async function lengthen(minutes: number) {
    const end = new Date(new Date(entry.ends_at).getTime() + minutes * 60_000);
    if (end.getTime() - new Date(entry.starts_at).getTime() < 15 * 60_000) return;
    await api.PATCH('/calendar/events/{event}', {
      params: { path: { event: entry.id } },
      body: { starts_at: entry.starts_at, ends_at: end.toISOString() } as never,
    });
    onChanged();
  }

  async function cancel() {
    if (!(await confirmAction('Cancel this for everyone? Their calendars will be updated.')))
      return;
    await api.DELETE('/calendar/events/{event}', { params: { path: { event: entry.id } } });
    onClose();
    onChanged();
  }

  return (
    <Card title={`${kindLabel[entry.kind]}: ${entry.title}`}>
      <div className="flex flex-col gap-2 text-sm">
        <p>
          {new Date(entry.starts_at).toLocaleString('en-ZA', {
            weekday: 'long',
            day: 'numeric',
            month: 'long',
            hour: '2-digit',
            minute: '2-digit',
          })}{' '}
          – {time(entry.ends_at)}
          {entry.location ? ` · ${entry.location}` : ''}
        </p>
        {entry.can.change && !entry.all_day ? (
          <div className="flex items-center gap-2 text-xs">
            <span className="text-text-muted">Length</span>
            <Button variant="ghost" onClick={() => void lengthen(-15)}>
              15 min shorter
            </Button>
            <Button variant="ghost" onClick={() => void lengthen(15)}>
              15 min longer
            </Button>
          </div>
        ) : null}
        <p className="text-text-muted">
          With{' '}
          {[entry.organiser, ...entry.attendees]
            .map((p) => p.name)
            .filter(Boolean)
            .join(', ')}
          {entry.guests.length > 0
            ? `, ${entry.guests.map((g) => g.name ?? g.email).join(', ')}`
            : ''}
        </p>
        {entry.job_id ? (
          <Link to={`/jobs/${entry.job_id}`} className="underline">
            Open the job
          </Link>
        ) : null}
        {entry.can.notes ? (
          <>
            <label htmlFor="notes" className="font-semibold">
              Notes
            </label>
            <textarea
              id="notes"
              rows={4}
              value={notes}
              onChange={(e) => {
                setNotes(e.currentTarget.value);
                setSaved(false);
              }}
              className="rounded-md border border-border bg-surface p-2"
            />
            <div className="flex gap-2">
              <Button variant="secondary" onClick={() => void saveNotes()}>
                {saved ? 'Saved' : 'Save notes'}
              </Button>
              {entry.can.change ? (
                <Button variant="ghost" onClick={() => void cancel()}>
                  Cancel it
                </Button>
              ) : null}
              <Button variant="ghost" onClick={onClose}>
                Close
              </Button>
            </div>
          </>
        ) : (
          <Button variant="ghost" onClick={onClose}>
            Close
          </Button>
        )}
      </div>
    </Card>
  );
}

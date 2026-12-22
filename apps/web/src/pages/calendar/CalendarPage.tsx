import { useState } from 'react';
import { CalendarDays as CalendarDaysIcon } from 'lucide-react';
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

/** A week at a time: meetings, site visits, busy times and job deadlines. */
export function CalendarPage() {
  const me = useMe();
  const queryClient = useQueryClient();
  const [params, setParams] = useSearchParams();
  const [week, setWeek] = useState(() => startOfWeek(new Date()));
  const [booking, setBooking] = useState(false);
  const [person, setPerson] = useState<string>('');
  const companyId = companiesWhere(me.data, 'calendar.event.view')[0];
  const from = week.toISOString();
  const to = addDays(week, 7).toISOString();
  const key = ['calendar', from, person];
  const range = useQuery({
    queryKey: key,
    queryFn: () =>
      getJson<{ events: CalendarEntry[]; deadlines: Deadline[] }>(
        `calendar/events?${new URLSearchParams({ from, to, ...(person ? { 'people[]': person } : {}) })}`,
      ),
  });
  const open = range.data?.events.find((e) => e.id === params.get('event'));
  const days = Array.from({ length: 7 }, (_, i) => addDays(week, i));

  return (
    <div className="flex flex-col gap-4">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <h1 className="text-2xl font-bold">Calendar</h1>
        <div className="flex flex-wrap items-center gap-2">
          <Button
            variant="ghost"
            onClick={() => setWeek(addDays(week, -7))}
            aria-label="Previous week"
          >
            ←
          </Button>
          <span className="text-sm font-semibold">
            {week.toLocaleDateString('en-ZA', { day: 'numeric', month: 'short' })} –{' '}
            {addDays(week, 6).toLocaleDateString('en-ZA', { day: 'numeric', month: 'short' })}
          </span>
          <Button variant="ghost" onClick={() => setWeek(addDays(week, 7))} aria-label="Next week">
            →
          </Button>
          <Button variant="secondary" onClick={() => setWeek(startOfWeek(new Date()))}>
            This week
          </Button>
          <PersonPicker companyId={companyId} value={person} onChange={setPerson} />
          <Button onClick={() => setBooking(!booking)}>Book</Button>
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

      {open ? (
        <EntryCard
          entry={open}
          onClose={() => setParams({})}
          onChanged={() => void queryClient.invalidateQueries({ queryKey: ['calendar'] })}
        />
      ) : null}

      <ol className="grid gap-3 md:grid-cols-7">
        {days.map((day) => {
          const events =
            range.data?.events.filter((e) => sameDay(new Date(e.starts_at), day)) ?? [];
          const due = range.data?.deadlines.filter((d) => sameDay(new Date(d.due_at), day)) ?? [];
          return (
            <li
              key={day.toISOString()}
              className={`flex min-h-32 flex-col gap-1 rounded-lg border border-border p-2 ${sameDay(day, new Date()) ? 'bg-background' : 'bg-surface'}`}
            >
              <span className="text-xs font-semibold text-text-muted">
                {day.toLocaleDateString('en-ZA', { weekday: 'short', day: 'numeric' })}
              </span>
              {events.map((e) => (
                <button
                  key={e.id}
                  onClick={() => setParams({ event: e.id })}
                  className={`rounded px-1 py-0.5 text-left text-xs ${e.kind === 'site_visit' ? 'bg-brand text-brand-contrast' : e.kind === 'busy' || e.kind === 'external' ? 'bg-surface-muted text-text-muted' : 'border border-border'}`}
                >
                  {e.all_day ? 'All day' : time(e.starts_at)} {e.title}
                </button>
              ))}
              {due.map((d) => (
                <Link
                  key={d.id}
                  to={`/jobs/${d.id}`}
                  className="rounded border border-dashed border-warning px-1 py-0.5 text-xs"
                >
                  Due {time(d.due_at)} · {d.reference}
                </Link>
              ))}
            </li>
          );
        })}
      </ol>
      {range.data && range.data.events.length === 0 && range.data.deadlines.length === 0 ? (
        <EmptyState
          icon={CalendarDaysIcon}
          title="A free week"
          message="Book a site visit from a job, or a meeting here. Connect Outlook or Google to see everything in one place."
        />
      ) : null}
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

  async function cancel() {
    if (!window.confirm('Cancel this for everyone? Their calendars will be updated.')) return;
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

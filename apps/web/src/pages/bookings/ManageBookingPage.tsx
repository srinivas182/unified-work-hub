import { useState } from 'react';
import { useParams } from 'react-router';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { CalendarPlus, CalendarX } from 'lucide-react';
import { getJson } from '../../lib/jobs';
import { sendJson } from '../../lib/quotes';
import { useSubmit } from '../../lib/forms';
import {
  dayLabel,
  length,
  longWhen,
  nextDays,
  TZ,
  type ClientBooking,
  type Slots,
  icsFor,
} from '../../lib/bookings';
import { Shell } from './BookingShell';

/** The client's own link (Sprint 43A): see the booking, move it to another open time, or cancel it. */
export function ManageBookingPage() {
  const { token = '' } = useParams();
  const queryClient = useQueryClient();
  const submit = useSubmit();
  const q = useQuery({
    throwOnError: false, // shows its own message when this fails
    queryKey: ['booking', token],
    retry: false,
    queryFn: async () => (await getJson<{ data: ClientBooking }>(`booking-links/${token}`)).data,
  });
  const [moving, setMoving] = useState(false);
  const [date, setDate] = useState<string | null>(null);
  const [today] = useState(() => new Date().toLocaleDateString('en-CA', { timeZone: TZ }));
  const b = q.data;
  const slots = useQuery({
    enabled: moving && !!b,
    queryKey: ['booking', token, 'slots', date],
    queryFn: async () =>
      (
        await getJson<{ data: Slots }>(
          `book/${b!.company.id}/slots?${new URLSearchParams({ service_id: b!.service_id, ...(date ? { date } : {}) }).toString()}`,
        )
      ).data,
  });
  async function act(path: string, body?: unknown) {
    const r = await submit.run(() =>
      sendJson<{ data: ClientBooking }>('POST', `booking-links/${token}/${path}`, body),
    );
    if (r) {
      queryClient.setQueryData(['booking', token], r.data);
      setMoving(false);
    }
  }
  if (q.isError)
    return (
      <Shell color="#1F4FD8">
        <h1 className="text-xl font-semibold">This booking link isn’t valid</h1>
      </Shell>
    );
  if (!b) return <Shell color="#1F4FD8">Loading…</Shell>;
  return (
    <Shell color={b.company.color} title={b.company.name}>
      <h1 className="text-2xl font-semibold">
        {b.status === 'cancelled' ? 'Booking cancelled' : 'Your booking'}
      </h1>
      <div
        className={`rounded-xl p-4 ${b.status === 'cancelled' ? 'bg-slate-100 line-through' : 'bg-[var(--brand)]/10'}`}
      >
        <p className="font-semibold">{b.service}</p>
        <p>
          {longWhen(b.starts_at)} · {length(b.minutes)}
        </p>
        {b.with ? <p className="text-sm text-text-muted">With {b.with}</p> : null}
        {b.address ? <p className="text-sm text-text-muted">At {b.address}</p> : null}
      </div>
      {submit.message ? (
        <p role="alert" className="text-sm text-red-700">
          {submit.message}
        </p>
      ) : null}
      {b.can_change && !moving ? (
        <div className="flex flex-col gap-2">
          <a
            href={icsFor(b)}
            download="booking.ics"
            className="inline-flex min-h-12 items-center justify-center gap-2 rounded-lg border border-border bg-surface font-semibold"
          >
            <CalendarPlus aria-hidden className="h-5 w-5" /> Add to my calendar
          </a>
          <button
            type="button"
            onClick={() => setMoving(true)}
            className="min-h-12 rounded-lg bg-[var(--brand)] font-semibold text-white"
          >
            Move to another time
          </button>
          <button
            type="button"
            onClick={() => void act('cancel')}
            className="inline-flex min-h-12 items-center justify-center gap-2 rounded-lg border border-border font-semibold"
          >
            <CalendarX aria-hidden className="h-5 w-5" /> Cancel the booking
          </button>
        </div>
      ) : null}
      {moving ? (
        <>
          <div className="-mx-1 flex gap-2 overflow-x-auto px-1 pb-1">
            {nextDays(today).map((d) => {
              const open = slots.data?.days.includes(d) ?? false;
              const l = dayLabel(d);
              const on = (date ?? slots.data?.date) === d;
              return (
                <button
                  key={d}
                  type="button"
                  disabled={!open}
                  onClick={() => setDate(d)}
                  className={`flex w-16 shrink-0 flex-col items-center rounded-xl border py-2 text-sm ${on ? 'border-[var(--brand)] bg-[var(--brand)] text-white' : open ? 'border-border bg-surface' : 'border-transparent opacity-40'}`}
                >
                  <span className="text-xs">{l.dow}</span>
                  <span className="text-lg font-semibold">{l.day}</span>
                  <span className="text-xs">{l.month}</span>
                </button>
              );
            })}
          </div>
          <div className="grid grid-cols-3 gap-2 sm:grid-cols-4">
            {(slots.data?.slots ?? []).map((s) => (
              <button
                key={s.at}
                type="button"
                onClick={() => void act('move', { at: s.at })}
                className="min-h-12 rounded-lg border border-border bg-surface font-semibold tabular-nums"
              >
                {s.time}
              </button>
            ))}
          </div>
          <button
            type="button"
            onClick={() => setMoving(false)}
            className="text-sm text-text-muted hover:underline"
          >
            Keep the time I have
          </button>
        </>
      ) : null}
      {b.status === 'cancelled' ? (
        <p className="text-sm text-text-muted">
          If you’d like another time, book again on our booking page.
        </p>
      ) : null}
    </Shell>
  );
}

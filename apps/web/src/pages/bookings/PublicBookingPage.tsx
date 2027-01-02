import { useState, type FormEvent } from 'react';
import { useParams } from 'react-router';
import { useQuery } from '@tanstack/react-query';
import { CalendarCheck, CalendarPlus, ChevronLeft, Clock, MapPin } from 'lucide-react';
import { getJson } from '../../lib/jobs';
import { sendJson } from '../../lib/quotes';
import { useSubmit } from '../../lib/forms';
import {
  dayLabel,
  length,
  longWhen,
  nextDays,
  rand,
  TZ,
  type ClientBooking,
  type PublicPage,
  type PublicService,
  type Slots,
  icsFor,
} from '../../lib/bookings';
import { Shell } from './BookingShell';

/**
 * The public booking page (Sprint 43A, ADR-0121): pick what you need, a day and an open time, add your
 * details, done. Branded with the company's colour, made for a phone first.
 */
export function PublicBookingPage() {
  const { companyId = '' } = useParams();
  const page = useQuery({
    throwOnError: false, // shows its own message when this fails
    queryKey: ['book', companyId],
    retry: false,
    queryFn: async () => (await getJson<{ data: PublicPage }>(`book/${companyId}`)).data,
  });
  const [service, setService] = useState<PublicService | null>(null);
  const [staffId, setStaffId] = useState<string>('');
  const [date, setDate] = useState<string | null>(null);
  const [slot, setSlot] = useState<{ time: string; at: string } | null>(null);
  const [done, setDone] = useState<ClientBooking | null>(null);
  const [today] = useState(() => new Date().toLocaleDateString('en-CA', { timeZone: TZ }));
  const slots = useQuery({
    enabled: service !== null,
    queryKey: ['book', companyId, service?.id, staffId, date],
    queryFn: async () =>
      (
        await getJson<{ data: Slots }>(
          `book/${companyId}/slots?${new URLSearchParams({ service_id: service!.id, ...(date ? { date } : {}), ...(staffId ? { staff_id: staffId } : {}) }).toString()}`,
        )
      ).data,
  });
  const day = date ?? slots.data?.date ?? null;

  const p = page.data;
  const color = p?.company.color ?? '#1F4FD8';
  if (page.isError)
    return (
      <Shell color={color}>
        <h1 className="text-xl font-semibold">Online booking isn’t open here</h1>
        <p className="text-sm text-text-muted">Please contact the business directly.</p>
      </Shell>
    );
  if (!p) return <Shell color={color}>Loading…</Shell>;
  if (done) return <Confirmed b={done} color={color} />;

  return (
    <Shell color={color} title={p.company.name} logo={p.company.logo}>
      {!service ? (
        <>
          <h1 className="text-2xl font-semibold">Book a time</h1>
          {p.intro ? <p className="text-text-muted">{p.intro}</p> : null}
          <ul className="flex flex-col gap-2">
            {p.services.map((s) => (
              <li key={s.id}>
                <button
                  type="button"
                  onClick={() => {
                    setService(s);
                    setDate(null);
                    setSlot(null);
                  }}
                  className="flex w-full items-center gap-3 rounded-xl border border-border bg-surface p-4 text-left shadow-sm hover:border-[var(--brand)]"
                >
                  <span className="flex-1">
                    <span className="block font-semibold">{s.name}</span>
                    {s.description ? (
                      <span className="block text-sm text-text-muted">{s.description}</span>
                    ) : null}
                    <span className="mt-1 flex flex-wrap gap-x-3 text-sm text-text-muted">
                      <span className="flex items-center gap-1">
                        <Clock aria-hidden className="h-3.5 w-3.5" /> {length(s.minutes)}
                      </span>
                      {s.place === 'theirs' ? (
                        <span className="flex items-center gap-1">
                          <MapPin aria-hidden className="h-3.5 w-3.5" /> We come to you
                        </span>
                      ) : null}
                    </span>
                  </span>
                  {s.price_minor !== null ? (
                    <span className="font-semibold">{rand(s.price_minor)}</span>
                  ) : null}
                </button>
              </li>
            ))}
          </ul>
        </>
      ) : !slot ? (
        <>
          <button
            type="button"
            onClick={() => setService(null)}
            className="flex items-center gap-1 self-start text-sm text-text-muted hover:underline"
          >
            <ChevronLeft aria-hidden className="h-4 w-4" /> {service.name}
          </button>
          <h1 className="text-2xl font-semibold">Pick a day and time</h1>
          {p.choose_staff && service.staff.length > 1 ? (
            <div className="flex flex-wrap gap-2" role="radiogroup" aria-label="With">
              {[{ id: '', name: 'Anyone' }, ...service.staff].map((s) => (
                <button
                  key={s.id || 'any'}
                  type="button"
                  role="radio"
                  aria-checked={staffId === s.id}
                  onClick={() => {
                    setStaffId(s.id);
                    setDate(null);
                  }}
                  className={`min-h-10 rounded-full border px-4 text-sm ${staffId === s.id ? 'border-[var(--brand)] bg-[var(--brand)] font-semibold text-white' : 'border-border bg-surface'}`}
                >
                  {s.name}
                </button>
              ))}
            </div>
          ) : null}
          <div
            className="-mx-1 flex gap-2 overflow-x-auto px-1 pb-1"
            role="radiogroup"
            aria-label="Day"
          >
            {nextDays(today, Math.min(21, p.days_ahead + 1)).map((d) => {
              const open = slots.data?.days.includes(d) ?? false;
              const l = dayLabel(d);
              return (
                <button
                  key={d}
                  type="button"
                  role="radio"
                  aria-checked={day === d}
                  aria-label={`${l.dow} ${l.day} ${l.month}${open ? '' : ', fully booked'}`}
                  disabled={!open}
                  onClick={() => setDate(d)}
                  className={`flex w-16 shrink-0 flex-col items-center rounded-xl border py-2 text-sm ${day === d ? 'border-[var(--brand)] bg-[var(--brand)] text-white' : open ? 'border-border bg-surface' : 'border-transparent text-text-muted opacity-40'}`}
                >
                  <span className="text-xs">{l.dow}</span>
                  <span className="text-lg font-semibold">{l.day}</span>
                  <span className="text-xs">{l.month}</span>
                </button>
              );
            })}
          </div>
          {slots.isLoading ? <p className="text-sm text-text-muted">Finding open times…</p> : null}
          {slots.data && slots.data.slots.length === 0 ? (
            <p className="rounded-lg border border-dashed border-border p-4 text-sm text-text-muted">
              {slots.data.days.length === 0
                ? 'No open times in the next few weeks. Please contact us directly.'
                : 'Nothing open this day. Pick another day.'}
            </p>
          ) : null}
          <div
            className="grid grid-cols-3 gap-2 sm:grid-cols-4"
            role="radiogroup"
            aria-label="Time"
          >
            {(slots.data?.slots ?? []).map((s) => (
              <button
                key={s.at}
                type="button"
                role="radio"
                aria-checked={false}
                onClick={() => setSlot(s)}
                className="min-h-12 rounded-lg border border-border bg-surface font-semibold tabular-nums hover:border-[var(--brand)]"
              >
                {s.time}
              </button>
            ))}
          </div>
        </>
      ) : (
        <Details
          companyId={companyId}
          page={p}
          service={service}
          slot={slot}
          staffId={staffId}
          onBack={() => setSlot(null)}
          onBooked={setDone}
          onTaken={() => {
            setSlot(null);
            void slots.refetch();
          }}
        />
      )}
    </Shell>
  );
}

function Details({
  companyId,
  page,
  service,
  slot,
  staffId,
  onBack,
  onBooked,
  onTaken,
}: {
  companyId: string;
  page: PublicPage;
  service: PublicService;
  slot: { time: string; at: string };
  staffId: string;
  onBack: () => void;
  onBooked: (b: ClientBooking) => void;
  onTaken: () => void;
}) {
  const submit = useSubmit();
  async function book(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const f = new FormData(e.currentTarget);
    const text = (k: string) => {
      const v = String(f.get(k) ?? '').trim();
      return v === '' ? null : v;
    };
    let taken = false;
    const r = await submit.run(() =>
      sendJson<{ data: ClientBooking }>('POST', `book/${companyId}`, {
        service_id: service.id,
        at: slot.at,
        staff_id: staffId || null,
        name: text('name'),
        email: text('email'),
        phone: text('phone'),
        address: text('address'),
        note: text('note'),
        website: text('website'),
      }).catch((err: { status?: number }) => {
        taken = err.status === 409;
        throw err;
      }),
    );
    if (r) onBooked(r.data);
    else if (taken) onTaken();
  }
  const e = submit.fieldErrors;
  const input = 'min-h-12 rounded-lg border border-border bg-surface px-3 text-base';
  return (
    <form onSubmit={book} className="flex flex-col gap-3">
      <button
        type="button"
        onClick={onBack}
        className="flex items-center gap-1 self-start text-sm text-text-muted hover:underline"
      >
        <ChevronLeft aria-hidden className="h-4 w-4" /> Change the time
      </button>
      <div className="rounded-xl bg-[var(--brand)]/10 p-4">
        <p className="font-semibold">{service.name}</p>
        <p className="text-sm">
          {longWhen(slot.at)} · {length(service.minutes)}
        </p>
      </div>
      <label className="flex flex-col gap-1 text-sm font-semibold">
        Your name
        <input name="name" required autoComplete="name" className={input} />
        {e.name ? <span className="text-xs font-normal text-red-700">{e.name}</span> : null}
      </label>
      <label className="flex flex-col gap-1 text-sm font-semibold">
        Cell number{page.phone_required ? '' : ' (optional)'}
        <input
          name="phone"
          type="tel"
          inputMode="tel"
          required={page.phone_required}
          autoComplete="tel"
          placeholder="082 555 0101"
          className={input}
        />
        {e.phone ? <span className="text-xs font-normal text-red-700">{e.phone}</span> : null}
      </label>
      <label className="flex flex-col gap-1 text-sm font-semibold">
        Email (for the confirmation and a reminder)
        <input name="email" type="email" autoComplete="email" className={input} />
        {e.email ? <span className="text-xs font-normal text-red-700">{e.email}</span> : null}
      </label>
      {service.place === 'theirs' ? (
        <label className="flex flex-col gap-1 text-sm font-semibold">
          Where should we come?
          <input
            name="address"
            required
            autoComplete="street-address"
            placeholder="12 Main Rd, Midrand"
            className={input}
          />
          {e.address ? <span className="text-xs font-normal text-red-700">{e.address}</span> : null}
        </label>
      ) : null}
      <label className="flex flex-col gap-1 text-sm font-semibold">
        Anything we should know? (optional)
        <textarea
          name="note"
          rows={3}
          className="rounded-lg border border-border bg-surface p-3 text-base"
        />
      </label>
      <input name="website" tabIndex={-1} autoComplete="off" aria-hidden className="hidden" />
      {submit.message ? (
        <p role="alert" className="text-sm text-red-700">
          {submit.message}
        </p>
      ) : null}
      <button
        type="submit"
        disabled={submit.busy}
        className="min-h-12 rounded-lg bg-[var(--brand)] text-base font-semibold text-white disabled:opacity-60"
      >
        {submit.busy ? 'Booking…' : 'Book'}
      </button>
      <p className="text-xs text-text-muted">We use your details only for this booking.</p>
    </form>
  );
}

function Confirmed({ b, color }: { b: ClientBooking; color: string }) {
  return (
    <Shell color={color} title={b.company.name}>
      <CalendarCheck aria-hidden className="h-10 w-10 text-[var(--brand)]" />
      <h1 className="text-2xl font-semibold">You’re booked</h1>
      <p className="text-lg">{longWhen(b.starts_at)}</p>
      <p className="text-text-muted">
        {b.service}
        {b.with ? ` with ${b.with}` : ''} · {length(b.minutes)}
      </p>
      {b.address ? <p className="text-text-muted">We’ll come to {b.address}.</p> : null}
      <a
        href={icsFor(b)}
        download="booking.ics"
        className="inline-flex min-h-12 items-center justify-center gap-2 rounded-lg border border-border bg-surface font-semibold"
      >
        <CalendarPlus aria-hidden className="h-5 w-5" /> Add to my calendar
      </a>
      {b.manage_url ? (
        <a
          href={b.manage_url}
          className="text-center text-sm font-semibold text-[var(--brand)] hover:underline"
        >
          Move or cancel this booking
        </a>
      ) : null}
      <p className="text-center text-xs text-text-muted">
        We’ve sent the details by email, with a reminder the day before.
      </p>
    </Shell>
  );
}

import { useState, type FormEvent } from 'react';
import { ModuleKpis } from '../../components/ModuleKpis';
import { Link } from 'react-router';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { CalendarCheck, Copy, ExternalLink, Plus, X } from 'lucide-react';
import { Button, EmptyState, Field } from '../../components/ui';
import { useMe } from '../../lib/api';
import { useSubmit } from '../../lib/forms';
import { getJson } from '../../lib/jobs';
import { moduleOn } from '../../lib/modules';
import { companiesWhere, memberCompanies } from '../../lib/permissions';
import { sendJson } from '../../lib/quotes';
import { toMinor } from '../../lib/stock';
import {
  dayLabel,
  length,
  nextDays,
  rand,
  TZ,
  useBookingList,
  useBookingSetup,
  WEEKDAYS,
  type BookingPageSettings,
  type BookingRow,
  type Hours,
  type ServiceSettings,
  type Slots,
} from '../../lib/bookings';
import { FormMessage } from '../auth/AuthLayout';
import { Dialog } from '../../components/ui/Dialog';
import { confirmAction } from '../../lib/confirm';

const time = (iso: string) =>
  new Date(iso).toLocaleTimeString('en-ZA', {
    hour: '2-digit',
    minute: '2-digit',
    hour12: false,
    timeZone: TZ,
  });

/** Bookings for the team (Sprint 43A): the next two weeks, booking a client in, and setting up the page. */
export function BookingsPage() {
  const me = useMe();
  const companies = memberCompanies(me.data).filter((c) => moduleOn(me.data, 'bookings', c.id));
  const [companyId, setCompanyId] = useState('');
  const company = companyId || companies[0]?.id || '';
  const manages = companiesWhere(me.data, 'bookings.page.manage').includes(company);
  const [tab, setTab] = useState<'list' | 'page'>('list');
  const [today] = useState(() => new Date().toLocaleDateString('en-CA', { timeZone: TZ }));
  const list = useBookingList(company, today);
  const setup = useBookingSetup(company);
  const [booking, setBooking] = useState(false);
  const queryClient = useQueryClient();
  if (me.data && companies.length === 0)
    return (
      <EmptyState
        icon={CalendarCheck}
        title="Online bookings are off"
        message="An owner can switch them on in Settings → Modules."
      />
    );
  const link = new URL(
    `/book/${encodeURIComponent(company)}`,
    globalThis.location?.origin ?? 'http://localhost',
  ).toString();
  const rows = (list.data ?? []).filter((b) => b.status === 'booked');
  const days = [
    ...new Set(
      rows.map((b) => new Date(b.starts_at).toLocaleDateString('en-CA', { timeZone: TZ })),
    ),
  ];
  const enabled = setup.data?.page.enabled ?? false;

  async function cancel(b: BookingRow) {
    if (!(await confirmAction(`Cancel ${b.name}’s booking?`))) return;
    await sendJson('DELETE', `bookings/${b.id}`);
    void queryClient.invalidateQueries({ queryKey: ['bookings'] });
  }

  return (
    <div className="flex flex-col gap-4">
      <header className="flex flex-wrap items-center gap-3">
        <h1 className="flex-1 text-2xl font-semibold">Bookings</h1>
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
        {(setup.data?.services ?? []).some((s) => s.active) ? (
          <Button onClick={() => setBooking(true)}>
            <Plus aria-hidden className="h-4 w-4" /> Book a client
          </Button>
        ) : null}
      </header>
      {company ? <ModuleKpis module="bookings" companyId={company} /> : null}

      <section
        className={`flex flex-wrap items-center gap-3 rounded-lg border p-3 text-sm ${enabled ? 'border-emerald-300 bg-emerald-50' : 'border-amber-300 bg-amber-50'}`}
      >
        <span className="flex-1">
          {enabled ? (
            <>
              <span className="font-semibold">Your booking page is open.</span> Put the link on your
              website, WhatsApp status or Google profile.
            </>
          ) : (
            <>
              <span className="font-semibold">Your booking page is closed.</span>{' '}
              {manages ? 'Add what people can book and open it.' : 'Ask an owner to open it.'}
            </>
          )}
        </span>
        {enabled ? (
          <>
            <code className="rounded bg-surface px-2 py-1 text-xs ring-1 ring-border">
              {link.replace(/^https?:\/\//, '')}
            </code>
            <Button
              variant="secondary"
              className="min-h-9 px-3"
              onClick={() => void navigator.clipboard?.writeText(link)}
            >
              <Copy aria-hidden className="h-4 w-4" /> Copy
            </Button>
            <a
              href={link}
              target="_blank"
              rel="noreferrer"
              className="inline-flex min-h-9 items-center gap-1 text-sm font-semibold text-brand hover:underline"
            >
              Open <ExternalLink aria-hidden className="h-3.5 w-3.5" />
            </a>
          </>
        ) : manages ? (
          <Button className="min-h-9 px-3" onClick={() => setTab('page')}>
            Set it up
          </Button>
        ) : null}
      </section>

      {manages ? (
        <div
          role="tablist"
          className="flex self-start rounded-full border border-border bg-surface p-0.5"
        >
          {(['list', 'page'] as const).map((t) => (
            <button
              key={t}
              type="button"
              role="tab"
              aria-selected={tab === t}
              onClick={() => setTab(t)}
              className={`min-h-9 rounded-full px-4 text-sm ${tab === t ? 'bg-brand font-semibold text-brand-contrast' : ''}`}
            >
              {t === 'list' ? 'Next two weeks' : 'Booking page'}
            </button>
          ))}
        </div>
      ) : null}

      {tab === 'list' ? (
        rows.length === 0 ? (
          <p className="rounded-lg border border-dashed border-border p-6 text-center text-sm text-text-muted">
            No bookings in the next two weeks yet.
          </p>
        ) : (
          <div className="flex flex-col gap-4">
            {days.map((d) => {
              const l = dayLabel(d);
              return (
                <section key={d} className="flex flex-col gap-2">
                  <h2 className="font-semibold">
                    {d === today ? 'Today' : `${l.dow} ${l.day} ${l.month}`}
                  </h2>
                  <ul className="divide-y divide-border rounded-lg border border-border bg-surface">
                    {rows
                      .filter(
                        (b) =>
                          new Date(b.starts_at).toLocaleDateString('en-CA', { timeZone: TZ }) === d,
                      )
                      .map((b) => (
                        <li
                          key={b.id}
                          className="flex flex-wrap items-center gap-x-3 gap-y-1 px-3 py-2.5 text-sm"
                        >
                          <span className="w-24 font-semibold tabular-nums">
                            {time(b.starts_at)}–{time(b.ends_at)}
                          </span>
                          <span className="min-w-[12rem] flex-1">
                            <span className="font-medium">{b.name}</span> · {b.service}
                            <span className="block text-xs text-text-muted">
                              With {b.staff}
                              {b.phone ? ` · ${b.phone}` : ''}
                              {b.address ? ` · ${b.address}` : ''}
                              {b.note ? ` · “${b.note}”` : ''}
                            </span>
                          </span>
                          <span
                            className={`rounded-full px-2 py-0.5 text-xs font-semibold ${b.via === 'online' ? 'bg-brand/10 text-brand' : 'bg-surface ring-1 ring-border'}`}
                          >
                            {b.via === 'online' ? 'Booked online' : 'Booked by us'}
                          </span>
                          {b.job_id ? (
                            <Link
                              to={`/jobs/${b.job_id}`}
                              className="text-xs font-semibold text-brand hover:underline"
                            >
                              Job
                            </Link>
                          ) : null}
                          <Button
                            variant="ghost"
                            className="min-h-8 px-2 text-xs"
                            onClick={() => void cancel(b)}
                            aria-label={`Cancel ${b.name}'s booking`}
                          >
                            <X aria-hidden className="h-3.5 w-3.5" /> Cancel
                          </Button>
                        </li>
                      ))}
                  </ul>
                </section>
              );
            })}
          </div>
        )
      ) : setup.data ? (
        <PageSetup
          companyId={company}
          page={setup.data.page}
          services={setup.data.services}
          staff={setup.data.staff}
        />
      ) : null}
      {booking && setup.data ? (
        <BookClient
          companyId={company}
          services={setup.data.services.filter((s) => s.active)}
          onClose={() => setBooking(false)}
        />
      ) : null}
    </div>
  );
}

function PageSetup({
  companyId,
  page,
  services,
  staff,
}: {
  companyId: string;
  page: BookingPageSettings;
  services: ServiceSettings[];
  staff: { id: string; name: string }[];
}) {
  const submit = useSubmit();
  const queryClient = useQueryClient();
  const [p, setP] = useState<BookingPageSettings>(page);
  const [editing, setEditing] = useState<ServiceSettings | 'new' | null>(null);
  const hourOf = (day: string): [string, string] | null => p.hours[day]?.[0] ?? null;
  const setDay = (day: string, v: [string, string] | null) =>
    setP((x) => ({ ...x, hours: { ...x.hours, ...{ [day]: v ? [v] : [] } } as Hours }));
  async function save(patch: Partial<BookingPageSettings> = {}) {
    const next = { ...p, ...patch };
    const hours = Object.fromEntries(Object.entries(next.hours).filter(([, v]) => v.length > 0));
    const r = await submit.run(() =>
      sendJson('PUT', 'bookings/page', { ...next, company_id: companyId, hours }),
    );
    if (r) {
      setP(next);
      void queryClient.invalidateQueries({ queryKey: ['bookings', 'setup'] });
    }
  }
  return (
    <div className="grid gap-4 lg:grid-cols-2">
      <section className="flex flex-col gap-3 rounded-xl border border-border bg-surface p-4">
        <h2 className="font-semibold">What people can book</h2>
        {services.length === 0 ? (
          <p className="text-sm text-text-muted">
            Nothing yet. Add your first service, like a consultation or a repair check.
          </p>
        ) : null}
        <ul className="flex flex-col gap-2">
          {services.map((s) => (
            <li key={s.id}>
              <button
                type="button"
                onClick={() => setEditing(s)}
                className={`flex w-full items-center gap-3 rounded-lg border border-border p-3 text-left text-sm ${s.active ? '' : 'opacity-60'}`}
              >
                <span className="flex-1">
                  <span className="font-semibold">{s.name}</span>
                  <span className="block text-xs text-text-muted">
                    {length(s.minutes)}
                    {s.buffer_minutes ? ` + ${s.buffer_minutes} min gap` : ''} ·{' '}
                    {s.place === 'theirs' ? 'we go to them' : 'at our place'} ·{' '}
                    {s.staff_ids.length === 0
                      ? 'anyone'
                      : s.staff.map((x) => x.name.split(' ')[0]).join(', ')}
                    {s.active ? '' : ' · hidden'}
                  </span>
                </span>
                {s.price_minor !== null ? (
                  <span className="font-semibold">{rand(s.price_minor)}</span>
                ) : null}
              </button>
            </li>
          ))}
        </ul>
        <Button variant="secondary" className="self-start" onClick={() => setEditing('new')}>
          <Plus aria-hidden className="h-4 w-4" /> Add a service
        </Button>
      </section>
      <section className="flex flex-col gap-3 rounded-xl border border-border bg-surface p-4">
        <div className="flex items-center gap-2">
          <h2 className="flex-1 font-semibold">Opening times for bookings</h2>
          <label className="flex items-center gap-2 text-sm font-semibold">
            <input
              type="checkbox"
              checked={p.enabled}
              onChange={(e) => void save({ enabled: e.target.checked })}
            />{' '}
            Page open
          </label>
        </div>
        <ul className="flex flex-col gap-1.5">
          {WEEKDAYS.map(([d, name]) => {
            const h = hourOf(d);
            return (
              <li key={d} className="flex flex-wrap items-center gap-2 text-sm">
                <label className="flex w-32 items-center gap-2">
                  <input
                    type="checkbox"
                    checked={h !== null}
                    onChange={(e) => setDay(d, e.target.checked ? ['08:00', '17:00'] : null)}
                  />{' '}
                  {name}
                </label>
                {h ? (
                  <>
                    <input
                      aria-label={`${name} from`}
                      type="time"
                      value={h[0]}
                      onChange={(e) => setDay(d, [e.target.value, h[1]])}
                      className="min-h-9 rounded-md border border-border bg-background px-2"
                    />
                    <span>to</span>
                    <input
                      aria-label={`${name} until`}
                      type="time"
                      value={h[1]}
                      onChange={(e) => setDay(d, [h[0], e.target.value])}
                      className="min-h-9 rounded-md border border-border bg-background px-2"
                    />
                  </>
                ) : (
                  <span className="text-text-muted">Closed</span>
                )}
              </li>
            );
          })}
        </ul>
        <div className="grid gap-3 sm:grid-cols-2">
          <Field
            label="Hours’ notice"
            type="number"
            min={0}
            max={168}
            value={String(p.notice_hours)}
            onChange={(e) => setP({ ...p, notice_hours: Number(e.target.value) })}
            hint="The soonest someone can book from now."
          />
          <Field
            label="Days ahead"
            type="number"
            min={1}
            max={365}
            value={String(p.days_ahead)}
            onChange={(e) => setP({ ...p, days_ahead: Number(e.target.value) })}
            hint="How far ahead people can book."
          />
        </div>
        <label className="flex items-center gap-2 text-sm">
          <input
            type="checkbox"
            checked={p.choose_staff}
            onChange={(e) => setP({ ...p, choose_staff: e.target.checked })}
          />{' '}
          Let clients choose who they see (first names only)
        </label>
        <label className="flex items-center gap-2 text-sm">
          <input
            type="checkbox"
            checked={p.phone_required}
            onChange={(e) => setP({ ...p, phone_required: e.target.checked })}
          />{' '}
          Ask for a cell number
        </label>
        <Field
          label="A line at the top of the page"
          value={p.intro ?? ''}
          onChange={(e) => setP({ ...p, intro: e.target.value || null })}
          placeholder="Book a time that suits you. We’ll confirm by email."
        />
        <FormMessage message={submit.message} />
        {submit.fieldErrors.enabled ? (
          <p className="text-sm text-red-700">{submit.fieldErrors.enabled}</p>
        ) : null}
        <Button className="self-end" onClick={() => void save()} disabled={submit.busy}>
          Save
        </Button>
      </section>
      {editing ? (
        <ServiceDialog
          companyId={companyId}
          service={editing === 'new' ? undefined : editing}
          staff={staff}
          onClose={() => setEditing(null)}
        />
      ) : null}
    </div>
  );
}

function ServiceDialog({
  companyId,
  service,
  staff,
  onClose,
}: {
  companyId: string;
  service?: ServiceSettings;
  staff: { id: string; name: string }[];
  onClose: () => void;
}) {
  const submit = useSubmit();
  const queryClient = useQueryClient();
  const [who, setWho] = useState<string[]>(service?.staff_ids ?? []);
  async function save(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const f = new FormData(e.currentTarget);
    const body = {
      company_id: companyId,
      name: String(f.get('name') ?? '').trim(),
      description: String(f.get('description') ?? '').trim() || null,
      minutes: Number(f.get('minutes')),
      buffer_minutes: Number(f.get('buffer_minutes')),
      price_minor:
        String(f.get('price') ?? '').trim() === '' ? null : toMinor(String(f.get('price'))),
      place: String(f.get('place')),
      staff_ids: who,
      active: f.get('active') === 'on',
    };
    const r = await submit.run(() =>
      service
        ? sendJson('PATCH', `bookings/services/${service.id}`, body)
        : sendJson('POST', 'bookings/services', body),
    );
    if (r) {
      void queryClient.invalidateQueries({ queryKey: ['bookings', 'setup'] });
      onClose();
    }
  }
  const sel = 'min-h-11 rounded-md border border-border bg-surface px-2 font-normal';
  return (
    <Dialog title={service ? `Change ${service.name}` : 'Add a service'} onClose={onClose} wide>
      <form onSubmit={save} className="grid gap-3 sm:grid-cols-2">
        <div className="sm:col-span-2">
          <Field
            label="Name"
            name="name"
            required
            defaultValue={service?.name ?? ''}
            placeholder="Laptop repair check"
            error={submit.fieldErrors.name}
          />
        </div>
        <div className="sm:col-span-2">
          <Field
            label="A line about it (optional)"
            name="description"
            defaultValue={service?.description ?? ''}
            placeholder="We look at it and quote before we fix anything"
          />
        </div>
        <label className="flex flex-col gap-1.5 text-sm font-semibold">
          How long
          <select name="minutes" defaultValue={String(service?.minutes ?? 60)} className={sel}>
            {[15, 30, 45, 60, 90, 120, 180, 240].map((m) => (
              <option key={m} value={m}>
                {length(m)}
              </option>
            ))}
          </select>
        </label>
        <label className="flex flex-col gap-1.5 text-sm font-semibold">
          Gap after it
          <select
            name="buffer_minutes"
            defaultValue={String(service?.buffer_minutes ?? 0)}
            className={sel}
          >
            {[0, 5, 10, 15, 30, 45, 60].map((m) => (
              <option key={m} value={m}>
                {m === 0 ? 'No gap' : `${m} min`}
              </option>
            ))}
          </select>
        </label>
        <Field
          label="Price (optional)"
          name="price"
          inputMode="decimal"
          defaultValue={service?.price_minor ? String(service.price_minor / 100) : ''}
          placeholder="R 0.00"
        />
        <label className="flex flex-col gap-1.5 text-sm font-semibold">
          Where
          <select name="place" defaultValue={service?.place ?? 'ours'} className={sel}>
            <option value="ours">At our place</option>
            <option value="theirs">We go to them (asks for an address)</option>
          </select>
        </label>
        <fieldset className="flex flex-col gap-1.5 sm:col-span-2">
          <legend className="text-sm font-semibold">Who does it</legend>
          <div className="flex flex-wrap gap-2">
            {staff.map((p) => {
              const on = who.includes(p.id);
              return (
                <button
                  key={p.id}
                  type="button"
                  aria-pressed={on}
                  onClick={() => setWho((w) => (on ? w.filter((x) => x !== p.id) : [...w, p.id]))}
                  className={`min-h-9 rounded-full border px-3 text-sm ${on ? 'border-brand bg-brand/10 font-semibold' : 'border-border'}`}
                >
                  {p.name}
                </button>
              );
            })}
          </div>
          <span className="text-xs text-text-muted">
            {who.length === 0
              ? 'Nobody picked: anyone who can be given work.'
              : 'Open times follow these people’s calendars and leave.'}
          </span>
        </fieldset>
        <label className="flex items-center gap-2 text-sm sm:col-span-2">
          <input type="checkbox" name="active" defaultChecked={service?.active ?? true} /> Show it
          on the booking page
        </label>
        <div className="flex justify-end gap-2 sm:col-span-2">
          <FormMessage message={submit.message} />
          <Button type="button" variant="secondary" onClick={onClose}>
            Cancel
          </Button>
          <Button type="submit" disabled={submit.busy}>
            Save
          </Button>
        </div>
      </form>
    </Dialog>
  );
}

function BookClient({
  companyId,
  services,
  onClose,
}: {
  companyId: string;
  services: ServiceSettings[];
  onClose: () => void;
}) {
  const submit = useSubmit();
  const queryClient = useQueryClient();
  const [serviceId, setServiceId] = useState(services[0]?.id ?? '');
  const [today] = useState(() => new Date().toLocaleDateString('en-CA', { timeZone: TZ }));
  const [date, setDate] = useState(today);
  const [at, setAt] = useState<string | null>(null);
  const service = services.find((s) => s.id === serviceId);
  const slots = useQuery({
    enabled: serviceId !== '',
    queryKey: ['bookings', 'slots', companyId, serviceId, date],
    queryFn: async () =>
      (
        await getJson<{ data: Slots }>(
          `bookings/slots?company_id=${companyId}&service_id=${serviceId}&date=${date}`,
        )
      ).data,
  });
  async function book(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const f = new FormData(e.currentTarget);
    const text = (k: string) => String(f.get(k) ?? '').trim() || null;
    const r = await submit.run(() =>
      sendJson('POST', 'bookings', {
        company_id: companyId,
        service_id: serviceId,
        at,
        name: text('name'),
        phone: text('phone'),
        email: text('email'),
        address: text('address'),
        note: text('note'),
      }),
    );
    if (r) {
      void queryClient.invalidateQueries({ queryKey: ['bookings'] });
      onClose();
    }
  }
  return (
    <Dialog
      title="Book a client"
      subtitle="Same open times as the booking page, without the notice period."
      onClose={onClose}
      wide
    >
      <form onSubmit={book} className="flex flex-col gap-3">
        <label className="flex flex-col gap-1.5 text-sm font-semibold">
          What
          <select
            value={serviceId}
            onChange={(e) => {
              setServiceId(e.target.value);
              setAt(null);
            }}
            className="min-h-11 rounded-md border border-border bg-surface px-2 font-normal"
          >
            {services.map((s) => (
              <option key={s.id} value={s.id}>
                {s.name} · {length(s.minutes)}
              </option>
            ))}
          </select>
        </label>
        <div className="-mx-1 flex gap-2 overflow-x-auto px-1 pb-1">
          {nextDays(today).map((d) => {
            const l = dayLabel(d);
            return (
              <button
                key={d}
                type="button"
                onClick={() => {
                  setDate(d);
                  setAt(null);
                }}
                className={`flex w-14 shrink-0 flex-col items-center rounded-lg border py-1.5 text-xs ${date === d ? 'border-brand bg-brand text-brand-contrast' : 'border-border bg-surface'}`}
              >
                {l.dow}
                <span className="text-base font-semibold">{l.day}</span>
              </button>
            );
          })}
        </div>
        <div className="grid grid-cols-4 gap-2 sm:grid-cols-6">
          {(slots.data?.slots ?? []).map((s) => (
            <button
              key={s.at}
              type="button"
              aria-pressed={at === s.at}
              onClick={() => setAt(s.at)}
              className={`min-h-10 rounded-md border text-sm font-semibold ${at === s.at ? 'border-brand bg-brand text-brand-contrast' : 'border-border bg-surface'}`}
            >
              {s.time}
            </button>
          ))}
          {slots.data && slots.data.slots.length === 0 ? (
            <p className="col-span-full text-sm text-text-muted">Nothing open this day.</p>
          ) : null}
        </div>
        <div className="grid gap-3 sm:grid-cols-2">
          <Field label="Client’s name" name="name" required error={submit.fieldErrors.name} />
          <Field
            label="Cell number"
            name="phone"
            inputMode="tel"
            error={submit.fieldErrors.phone}
          />
          <Field
            label="Email (for the confirmation)"
            name="email"
            type="email"
            error={submit.fieldErrors.email}
          />
          {service?.place === 'theirs' ? (
            <Field label="Address" name="address" required error={submit.fieldErrors.address} />
          ) : null}
          <div className="sm:col-span-2">
            <Field label="Note" name="note" />
          </div>
        </div>
        {submit.fieldErrors.at ? (
          <p className="text-sm text-red-700">{submit.message}</p>
        ) : (
          <FormMessage message={submit.message} />
        )}
        <div className="flex justify-end gap-2">
          <Button type="button" variant="secondary" onClick={onClose}>
            Cancel
          </Button>
          <Button type="submit" disabled={submit.busy || !at}>
            Book
          </Button>
        </div>
      </form>
    </Dialog>
  );
}

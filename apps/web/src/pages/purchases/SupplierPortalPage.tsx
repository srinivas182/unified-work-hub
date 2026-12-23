import { useState, type FormEvent, type ReactNode } from 'react';
import { Link, useParams } from 'react-router';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { ArrowLeft, CheckCircle2, Download, FileText, Upload, XCircle } from 'lucide-react';
import { apiOrigin } from '../../lib/api';
import { getJson } from '../../lib/jobs';
import { formatQuantity, money, sendForm, sendJson } from '../../lib/quotes';
import {
  banks,
  docStateTone,
  docStateWords,
  documentKinds,
  orderLabel,
  type PortalHome,
  type PortalOrder,
} from '../../lib/purchasing';
import { OrderThread } from './OrderThread';
import { PortalConnect } from './PortalConnect';

function Shell({ children }: { children: ReactNode }) {
  return (
    <main className="min-h-dvh bg-slate-100 px-3 py-6 text-slate-900 sm:py-10">
      <div className="mx-auto flex max-w-3xl flex-col gap-4">{children}</div>
    </main>
  );
}

const card = 'rounded-xl bg-white p-4 shadow-sm sm:p-6';
const input = 'min-h-11 rounded-md border border-slate-300 bg-white px-3 font-normal';
const button =
  'inline-flex min-h-11 items-center justify-center gap-2 rounded-md px-4 text-sm font-semibold disabled:opacity-50';

function usePortal(token: string) {
  return useQuery({
    queryKey: ['supplier-portal', token],
    queryFn: async () => (await getJson<{ data: PortalHome }>(`supplier-links/${token}`)).data,
    retry: false,
  });
}

function NotFound() {
  return (
    <Shell>
      <div className={card}>
        <h1 className="text-lg font-bold">This link isn’t valid any more</h1>
        <p className="mt-1 text-sm text-slate-600">
          Ask the company to send you a new one. Each order email has a fresh link.
        </p>
      </div>
    </Shell>
  );
}

/** The supplier's home in the portal: every order from the group, their details and documents (Sprint 23B). Free; no account needed. */
export function SupplierPortalPage() {
  const { token = '' } = useParams();
  const home = usePortal(token);
  if (home.isLoading)
    return (
      <Shell>
        <p className="text-sm text-slate-500">Opening…</p>
      </Shell>
    );
  const h = home.data;
  if (!h) return <NotFound />;
  const waiting = h.orders.filter((o) => o.needs_answer).length;
  return (
    <Shell>
      <header className={card}>
        <p className="text-sm text-slate-500">Supplier portal{h.group ? ` · ${h.group}` : ''}</p>
        <h1 className="text-2xl font-bold">{h.supplier.name}</h1>
        <p className="text-sm text-slate-600">
          {waiting > 0
            ? `${waiting} ${waiting === 1 ? 'order needs' : 'orders need'} your answer.`
            : 'You’re up to date.'}
        </p>
      </header>

      <section className={card} aria-label="Orders">
        <h2 className="mb-2 font-semibold">Orders</h2>
        {h.orders.length === 0 ? <p className="text-sm text-slate-500">No orders yet.</p> : null}
        <ul className="divide-y divide-slate-200">
          {h.orders.map((o) => (
            <li key={o.id}>
              <Link
                to={`/s/${token}/orders/${o.id}`}
                className="flex flex-wrap items-center gap-x-3 gap-y-1 py-3"
              >
                <span className="min-w-0 flex-1">
                  <span className="block font-semibold">
                    {o.number} · {o.company}
                  </span>
                  <span className="text-sm text-slate-500">
                    {o.expected_on
                      ? `Needed by ${new Date(o.expected_on).toLocaleDateString('en-ZA', { day: 'numeric', month: 'short' })}`
                      : orderLabel[o.status]}
                  </span>
                </span>
                {o.needs_answer ? (
                  <span className="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-900">
                    Needs your answer
                  </span>
                ) : o.answer === 'accepted' ? (
                  <span className="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-semibold text-emerald-800">
                    Accepted
                  </span>
                ) : o.answer === 'declined' ? (
                  <span className="rounded-full bg-red-100 px-2 py-0.5 text-xs font-semibold text-red-800">
                    Declined
                  </span>
                ) : (
                  <span className="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-semibold text-slate-600">
                    {orderLabel[o.status]}
                  </span>
                )}
                <span className="w-28 text-right font-semibold tabular-nums">
                  {money(o.total_minor)}
                </span>
              </Link>
            </li>
          ))}
        </ul>
      </section>

      <PortalDocuments token={token} home={h} />
      <PortalBank token={token} home={h} />
      <PortalConnect token={token} />
      <PortalDetails token={token} home={h} />
    </Shell>
  );
}

function PortalDocuments({ token, home: h }: { token: string; home: PortalHome }) {
  const queryClient = useQueryClient();
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string>();
  async function submit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const form = e.currentTarget;
    setBusy(true);
    setError(undefined);
    try {
      await sendForm(`supplier-links/${token}/documents`, new FormData(form));
      form.reset();
      await queryClient.invalidateQueries({ queryKey: ['supplier-portal', token] });
    } catch (err) {
      setError((err as { detail?: string }).detail ?? 'That didn’t upload. Try again.');
    } finally {
      setBusy(false);
    }
  }
  const status = [
    ['B-BBEE certificate', h.document_status.bbbee],
    ['Tax clearance', h.document_status.tax_clearance],
  ] as const;
  return (
    <section className={card} aria-label="Your documents">
      <h2 className="font-semibold">Your documents</h2>
      <ul className="mt-2 flex flex-wrap gap-2">
        {status.map(([label, state]) => (
          <li
            key={label}
            className={`rounded-full px-2 py-0.5 text-xs font-semibold ${docStateTone[state]}`}
          >
            {label}: {docStateWords[state]}
          </li>
        ))}
      </ul>
      {h.documents.length ? (
        <ul className="mt-3 divide-y divide-slate-200 text-sm">
          {h.documents.map((d) => (
            <li key={d.id} className="flex items-center gap-2 py-2">
              <FileText aria-hidden className="h-4 w-4 text-slate-500" />
              <span className="flex-1">{documentKinds[d.kind] ?? d.kind}</span>
              {d.expires_on ? (
                <span className="text-slate-500">
                  until{' '}
                  {new Date(d.expires_on).toLocaleDateString('en-ZA', {
                    day: 'numeric',
                    month: 'short',
                    year: 'numeric',
                  })}
                </span>
              ) : null}
            </li>
          ))}
        </ul>
      ) : null}
      <form
        onSubmit={(e) => void submit(e)}
        className="mt-3 grid gap-2 sm:grid-cols-[1fr_auto_auto]"
        aria-label="Send a document"
      >
        <select name="kind" aria-label="Which document" className={input}>
          {Object.entries(documentKinds).map(([k, v]) => (
            <option key={k} value={k}>
              {v}
            </option>
          ))}
        </select>
        <input name="expires_on" type="date" aria-label="Runs out on" className={input} />
        <input
          name="file"
          type="file"
          required
          accept="application/pdf,image/*"
          aria-label="File"
          className="text-sm sm:col-span-3"
        />
        {error ? (
          <p role="alert" className="text-sm text-red-700 sm:col-span-3">
            {error}
          </p>
        ) : null}
        <button
          type="submit"
          disabled={busy}
          className={`${button} bg-slate-900 text-white sm:col-span-3 sm:justify-self-start`}
        >
          <Upload aria-hidden className="h-4 w-4" /> {busy ? 'Sending…' : 'Send the document'}
        </button>
      </form>
    </section>
  );
}

function PortalDetails({ token, home: h }: { token: string; home: PortalHome }) {
  const queryClient = useQueryClient();
  const [state, setState] = useState<'idle' | 'busy' | 'saved'>('idle');
  const [error, setError] = useState<string>();
  async function submit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const f = new FormData(e.currentTarget);
    const text = (k: string) => String(f.get(k) ?? '').trim() || null;
    const level = String(f.get('bbbee_level') ?? '');
    setState('busy');
    setError(undefined);
    try {
      const res = await sendJson<{ data: PortalHome }>('PUT', `supplier-links/${token}/details`, {
        contact_name: text('contact_name'),
        email: text('email'),
        phone: text('phone'),
        address: text('address'),
        vat_number: text('vat_number'),
        registration_number: text('registration_number'),
        bbbee_level: level === '' ? null : Number(level),
      });
      queryClient.setQueryData(['supplier-portal', token], res.data);
      setState('saved');
    } catch (err) {
      const p = err as { detail?: string; errors?: Record<string, string[]> };
      setError(Object.values(p.errors ?? {})[0]?.[0] ?? p.detail ?? 'That didn’t save.');
      setState('idle');
    }
  }
  const s = h.supplier;
  const field = (name: keyof PortalHome['supplier'], label: string, type = 'text') => (
    <label className="flex flex-col gap-1 text-sm font-medium">
      {label}
      <input
        name={name}
        type={type}
        defaultValue={(s[name] as string | null) ?? ''}
        className={input}
      />
    </label>
  );
  return (
    <form
      onSubmit={(e) => void submit(e)}
      className={`${card} flex flex-col gap-3`}
      aria-label="Your details"
    >
      <h2 className="font-semibold">Your details</h2>
      <div className="grid gap-3 sm:grid-cols-2">
        {field('contact_name', 'Contact person')}
        {field('email', 'Email for orders', 'email')}
        {field('phone', 'Phone', 'tel')}
        {field('vat_number', 'VAT number')}
        {field('registration_number', 'Company registration number')}
        <label className="flex flex-col gap-1 text-sm font-medium">
          B-BBEE level
          <select name="bbbee_level" defaultValue={s.bbbee_level ?? ''} className={input}>
            <option value="">Not sure</option>
            {[1, 2, 3, 4, 5, 6, 7, 8].map((n) => (
              <option key={n} value={n}>
                Level {n}
              </option>
            ))}
            <option value={0}>Non-compliant</option>
          </select>
        </label>
      </div>
      <label className="flex flex-col gap-1 text-sm font-medium">
        Address
        <textarea
          name="address"
          defaultValue={s.address ?? ''}
          rows={2}
          className="rounded-md border border-slate-300 px-3 py-2 font-normal"
        />
      </label>
      <p className="text-xs text-slate-500">
        Bank details can’t be changed here. Phone the company if they change.
      </p>
      {error ? (
        <p role="alert" className="text-sm text-red-700">
          {error}
        </p>
      ) : null}
      <button
        type="submit"
        disabled={state === 'busy'}
        className={`${button} self-start bg-slate-900 text-white`}
      >
        {state === 'saved' ? 'Saved' : 'Save my details'}
      </button>
    </form>
  );
}

/** One order in the portal: the lines, accept or decline, and messages with the company. */
export function SupplierPortalOrderPage() {
  const { token = '', orderId = '' } = useParams();
  const queryClient = useQueryClient();
  const order = useQuery({
    queryKey: ['supplier-portal', token, orderId],
    queryFn: async () =>
      (await getJson<{ data: PortalOrder }>(`supplier-links/${token}/orders/${orderId}`)).data,
    retry: false,
  });
  const [name, setName] = useState(
    () => globalThis.localStorage?.getItem('uwh.supplier.name') ?? '',
  );
  const [promised, setPromised] = useState('');
  const [declining, setDeclining] = useState(false);
  const [reason, setReason] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string>();

  if (order.isLoading)
    return (
      <Shell>
        <p className="text-sm text-slate-500">Opening the order…</p>
      </Shell>
    );
  const o = order.data;
  if (!o) return <NotFound />;

  function remember(n: string) {
    try {
      globalThis.localStorage?.setItem('uwh.supplier.name', n);
    } catch {
      /* private browsing: fine */
    }
  }

  async function post<T>(path: string, body: unknown): Promise<T | null> {
    if (!name.trim()) {
      setError('Add your name first.');
      return null;
    }
    setBusy(true);
    setError(undefined);
    remember(name.trim());
    try {
      const res = await sendJson<{ data: T }>(
        'POST',
        `supplier-links/${token}/orders/${orderId}/${path}`,
        body,
      );
      return res.data;
    } catch (err) {
      const p = err as { detail?: string; errors?: Record<string, string[]> };
      setError(Object.values(p.errors ?? {})[0]?.[0] ?? p.detail ?? 'That didn’t work. Try again.');
      return null;
    } finally {
      setBusy(false);
    }
  }

  async function answer(accept: boolean) {
    const d = await post<PortalOrder>('answer', {
      accept,
      name: name.trim(),
      promised_on: accept ? promised || null : null,
      note: accept ? null : reason,
    });
    if (d) {
      queryClient.setQueryData(['supplier-portal', token, orderId], d);
      void queryClient.invalidateQueries({ queryKey: ['supplier-portal', token], exact: true });
    }
  }

  return (
    <Shell>
      <Link to={`/s/${token}`} className="inline-flex items-center gap-1 text-sm text-slate-600">
        <ArrowLeft aria-hidden className="h-4 w-4" /> All your orders
      </Link>
      <header className={card}>
        <p className="text-sm text-slate-500">Purchase order from {o.company}</p>
        <h1 className="text-2xl font-bold">{o.number}</h1>
        {o.title ? <p className="text-slate-600">{o.title}</p> : null}
        <a
          href={`${apiOrigin}/api/v1/supplier-links/${token}/orders/${o.id}/pdf`}
          className="mt-2 inline-flex items-center gap-1 text-sm font-medium underline"
        >
          <Download aria-hidden className="h-4 w-4" /> Download the PDF
        </a>
      </header>

      <section className={card} aria-label="Your answer">
        {o.answer === 'accepted' ? (
          <p className="flex items-start gap-2 text-emerald-800">
            <CheckCircle2 aria-hidden className="mt-0.5 h-5 w-5 shrink-0" />
            You accepted this order
            {o.promised_on
              ? ` and will deliver by ${new Date(o.promised_on).toLocaleDateString('en-ZA', { day: 'numeric', month: 'long' })}`
              : ''}
            . Thank you.
          </p>
        ) : o.answer === 'declined' ? (
          <p className="flex items-start gap-2 text-red-800">
            <XCircle aria-hidden className="mt-0.5 h-5 w-5 shrink-0" /> You said you can’t fill this
            order{o.answer_note ? `: ${o.answer_note}` : '.'}
          </p>
        ) : null}
        {o.can_answer ? (
          <div className="mt-2 flex flex-col gap-3">
            {!o.answer ? (
              <h2 className="font-semibold">Can you fill this order?</h2>
            ) : (
              <p className="text-sm text-slate-500">
                You can change your answer until goods arrive.
              </p>
            )}
            <label className="flex flex-col gap-1 text-sm font-medium">
              Your name
              <input
                value={name}
                onChange={(e) => setName(e.target.value)}
                maxLength={120}
                className={input}
                autoComplete="name"
              />
            </label>
            {declining ? (
              <>
                <label className="flex flex-col gap-1 text-sm font-medium">
                  Why not?
                  <input
                    value={reason}
                    onChange={(e) => setReason(e.target.value)}
                    maxLength={500}
                    placeholder="e.g. Out of stock until February"
                    className={input}
                  />
                </label>
                <div className="flex flex-wrap gap-2">
                  <button
                    type="button"
                    onClick={() => void answer(false)}
                    disabled={busy || !reason.trim()}
                    className={`${button} bg-red-700 text-white`}
                  >
                    Decline the order
                  </button>
                  <button
                    type="button"
                    onClick={() => setDeclining(false)}
                    className={`${button} border border-slate-300`}
                  >
                    Back
                  </button>
                </div>
              </>
            ) : (
              <>
                <label className="flex flex-col gap-1 text-sm font-medium">
                  We’ll deliver by
                  <input
                    type="date"
                    value={promised}
                    onChange={(e) => setPromised(e.target.value)}
                    className={input}
                  />
                </label>
                <div className="flex flex-wrap gap-2">
                  <button
                    type="button"
                    onClick={() => void answer(true)}
                    disabled={busy}
                    className={`${button} bg-emerald-700 text-white`}
                  >
                    <CheckCircle2 aria-hidden className="h-4 w-4" /> Accept the order
                  </button>
                  <button
                    type="button"
                    onClick={() => setDeclining(true)}
                    className={`${button} border border-slate-300`}
                  >
                    We can’t fill it
                  </button>
                </div>
              </>
            )}
            {error ? (
              <p role="alert" className="text-sm text-red-700">
                {error}
              </p>
            ) : null}
          </div>
        ) : null}
      </section>

      <section className={card}>
        <ul className="divide-y divide-slate-200">
          {o.lines.map((l, i) => (
            <li key={i} className="flex items-baseline justify-between gap-3 py-2">
              <span className="min-w-0">
                <span className="block">{l.description}</span>
                <span className="text-sm text-slate-500">
                  {formatQuantity(l.quantity_milli)} × {money(l.unit_price_minor)}
                  {l.received_milli > 0 ? ` · ${formatQuantity(l.received_milli)} received` : ''}
                </span>
              </span>
              <span className="font-semibold tabular-nums">{money(l.total_minor)}</span>
            </li>
          ))}
        </ul>
        <p className="mt-2 flex justify-between border-t border-slate-200 pt-2">
          <span className="text-sm text-slate-500">
            Total{o.vat_registered ? ` (VAT ${money(o.totals.vat_minor)})` : ''}
          </span>
          <span className="text-xl font-bold tabular-nums">{money(o.totals.total_minor)}</span>
        </p>
        <dl className="mt-3 grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-sm">
          {o.expected_on ? (
            <>
              <dt className="text-slate-500">Needed by</dt>
              <dd>
                {new Date(o.expected_on).toLocaleDateString('en-ZA', {
                  day: 'numeric',
                  month: 'long',
                  year: 'numeric',
                })}
              </dd>
            </>
          ) : null}
          {o.deliver_to ? (
            <>
              <dt className="text-slate-500">Deliver to</dt>
              <dd className="whitespace-pre-wrap">{o.deliver_to}</dd>
            </>
          ) : null}
          {o.terms ? (
            <>
              <dt className="text-slate-500">Terms</dt>
              <dd className="whitespace-pre-wrap">{o.terms}</dd>
            </>
          ) : null}
        </dl>
        <p className="mt-3 rounded-md bg-slate-100 px-3 py-2 text-sm">
          Please put {o.number} on your delivery note and invoice.
        </p>
      </section>

      <PortalInvoice
        token={token}
        order={o}
        onSent={(d) => queryClient.setQueryData(['supplier-portal', token, orderId], d)}
      />

      <OrderThread
        messages={o.messages}
        canWrite
        busy={busy}
        ourSide="supplier"
        placeholder={`Ask ${o.company} a question about this order`}
        onSend={async (body) => {
          const d = await post<PortalOrder>('messages', { name: name.trim(), body });
          if (d) queryClient.setQueryData(['supplier-portal', token, orderId], d);
          return Boolean(d);
        }}
      />
    </Shell>
  );
}

/** Send your invoice for the order (PDF or photo), and see where it got to. */
function PortalInvoice({
  token,
  order: o,
  onSent,
}: {
  token: string;
  order: PortalOrder;
  onSent: (o: PortalOrder) => void;
}) {
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string>();
  const words: Record<string, string> = {
    reading: 'Received',
    to_check: 'Being checked',
    confirmed: 'Accepted',
    rejected: 'Not accepted',
  };
  async function send(file: File) {
    setBusy(true);
    setError(undefined);
    try {
      const body = new FormData();
      body.append('file', file);
      const res = await sendForm<{ data: PortalOrder }>(
        `supplier-links/${token}/orders/${o.id}/invoice`,
        body,
      );
      onSent(res.data);
    } catch (err) {
      setError((err as { detail?: string }).detail ?? 'That didn’t send. Try again.');
    } finally {
      setBusy(false);
    }
  }
  return (
    <section className={card} aria-label="Your invoice">
      <h2 className="font-semibold">Your invoice</h2>
      {(o.invoices ?? []).length ? (
        <ul className="mt-2 divide-y divide-slate-200 text-sm">
          {o.invoices!.map((i) => (
            <li
              key={i.reference}
              className="flex flex-wrap items-center justify-between gap-2 py-2"
            >
              <span>
                {i.invoice_number ?? 'Invoice'} · sent{' '}
                {new Date(i.sent_at).toLocaleDateString('en-ZA', {
                  day: 'numeric',
                  month: 'short',
                })}
              </span>
              <span
                className={`rounded-full px-2 py-0.5 text-xs font-semibold ${i.status === 'confirmed' ? 'bg-emerald-100 text-emerald-800' : i.status === 'rejected' ? 'bg-red-100 text-red-800' : 'bg-slate-100 text-slate-700'}`}
              >
                {words[i.status] ?? i.status}
              </span>
              {i.rejected_reason ? (
                <span className="w-full text-red-700">{i.rejected_reason}</span>
              ) : null}
            </li>
          ))}
        </ul>
      ) : (
        <p className="mt-1 text-sm text-slate-600">
          Send your invoice for {o.number} here. It goes straight to {o.company}.
        </p>
      )}
      <label className={`${button} mt-3 cursor-pointer border border-slate-300 bg-white`}>
        <Upload aria-hidden className="h-4 w-4" />{' '}
        {busy ? 'Sending…' : 'Send an invoice (PDF or photo)'}
        <input
          type="file"
          accept="application/pdf,image/*"
          hidden
          disabled={busy}
          onChange={(e) => {
            const f = e.target.files?.[0];
            e.target.value = '';
            if (f) void send(f);
          }}
        />
      </label>
      {error ? (
        <p role="alert" className="mt-2 text-sm text-red-700">
          {error}
        </p>
      ) : null}
    </section>
  );
}

/** Bank details in the portal: ending digits only; a change needs the bank's letter and a phone call from the company. */
function PortalBank({ token, home: h }: { token: string; home: PortalHome }) {
  const queryClient = useQueryClient();
  const [open, setOpen] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string>();
  const b = h.bank;
  async function submit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    setBusy(true);
    setError(undefined);
    try {
      const res = await sendForm<{ data: PortalHome }>(
        `supplier-links/${token}/bank`,
        new FormData(e.currentTarget),
      );
      queryClient.setQueryData(['supplier-portal', token], res.data);
      setOpen(false);
    } catch (err) {
      const p = err as { detail?: string; errors?: Record<string, string[]> };
      setError(Object.values(p.errors ?? {})[0]?.[0] ?? p.detail ?? 'That didn’t send. Try again.');
    } finally {
      setBusy(false);
    }
  }
  return (
    <section className={card} aria-label="Bank details">
      <h2 className="font-semibold">Bank details</h2>
      <p className="mt-1 text-sm text-slate-600">
        {b?.current
          ? `${b.current.bank}, account ending ${b.current.account_ending}.`
          : 'No bank details on file yet.'}
      </p>
      {b?.pending ? (
        <p role="status" className="mt-2 rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-900">
          A change to the account ending {b.pending.account_ending} is being checked.{' '}
          {h.group ?? 'The company'} will phone you on the number they have before using it.
        </p>
      ) : null}
      {!open ? (
        <button
          type="button"
          onClick={() => setOpen(true)}
          className={`${button} mt-3 border border-slate-300`}
        >
          Change bank details
        </button>
      ) : (
        <form onSubmit={(e) => void submit(e)} className="mt-3 grid gap-3 sm:grid-cols-2">
          <label className="flex flex-col gap-1 text-sm font-medium">
            Bank
            <select name="bank" required className={input}>
              {banks.map((x) => (
                <option key={x}>{x}</option>
              ))}
            </select>
          </label>
          <label className="flex flex-col gap-1 text-sm font-medium">
            Account holder
            <input
              name="account_holder"
              required
              defaultValue={h.supplier.name}
              maxLength={160}
              className={input}
            />
          </label>
          <label className="flex flex-col gap-1 text-sm font-medium">
            Account number
            <input
              name="account_number"
              required
              inputMode="numeric"
              autoComplete="off"
              pattern="[0-9 ]{6,20}"
              className={input}
            />
          </label>
          <label className="flex flex-col gap-1 text-sm font-medium">
            Branch code
            <input name="branch_code" inputMode="numeric" pattern="\d{6}" className={input} />
          </label>
          <label className="flex flex-col gap-1 text-sm font-medium">
            Your name
            <input name="name" required maxLength={120} autoComplete="name" className={input} />
          </label>
          <label className="flex flex-col gap-1 text-sm font-medium">
            Your bank’s confirmation letter
            <input
              name="letter"
              type="file"
              required
              accept="application/pdf,image/*"
              className="text-sm"
            />
          </label>
          <p className="text-xs text-slate-500 sm:col-span-2">
            For your safety, the company phones you on the number they already have before paying
            into a new account, and we email your contact on file.
          </p>
          {error ? (
            <p role="alert" className="text-sm text-red-700 sm:col-span-2">
              {error}
            </p>
          ) : null}
          <div className="flex gap-2 sm:col-span-2">
            <button type="submit" disabled={busy} className={`${button} bg-slate-900 text-white`}>
              {busy ? 'Sending…' : 'Send for checking'}
            </button>
            <button
              type="button"
              onClick={() => setOpen(false)}
              className={`${button} border border-slate-300`}
            >
              Cancel
            </button>
          </div>
        </form>
      )}
    </section>
  );
}

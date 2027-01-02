import { useEffect, useState } from 'react';
import { useParams, useSearchParams } from 'react-router';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { CheckCircle2, CreditCard, Download, Landmark } from 'lucide-react';
import { apiOrigin } from '../../lib/api';
import { getJson } from '../../lib/jobs';
import { methodNames, type PublicInvoice } from '../../lib/invoices';
import { formatQuantity, money, sendJson } from '../../lib/quotes';

/**
 * The client's invoice page (Sprint 22D), made for a phone: what's owed, pay
 * online with the company's provider, or pay by EFT with the reference.
 * After paying online the page checks with the provider before saying "paid".
 */
export function PublicInvoicePage() {
  const { token = '' } = useParams();
  const [params, setParams] = useSearchParams();
  const queryClient = useQueryClient();
  const paidRef = params.get('paid');
  const invoice = useQuery({
    queryKey: ['public-invoice', token],
    queryFn: async () => (await getJson<{ data: PublicInvoice }>(`invoice-links/${token}`)).data,
    retry: false,
    staleTime: Infinity,
    enabled: !paidRef,
  });
  const [checking, setChecking] = useState<'idle' | 'checking' | 'paid' | 'pending'>(
    paidRef ? 'checking' : 'idle',
  );

  // Back from the payment provider: confirm with the provider, then show the result.
  useEffect(() => {
    if (!paidRef) return;
    void (async () => {
      const res = await getJson<{ data: PublicInvoice }>(
        `invoice-links/${token}/returned?reference=${encodeURIComponent(paidRef)}`,
      ).catch(() => null);
      if (res) queryClient.setQueryData(['public-invoice', token], res.data);
      setChecking(res?.data.attempt === 'paid' ? 'paid' : 'pending');
      setParams({}, { replace: true });
    })();
  }, [paidRef, token, queryClient, setParams]);

  const data = queryClient.getQueryData<PublicInvoice>(['public-invoice', token]) ?? invoice.data;
  if (checking === 'checking' || (invoice.isLoading && !data)) {
    return (
      <Shell>
        <p className="text-sm text-slate-500">
          {checking === 'checking' ? 'Checking your payment…' : 'Opening the invoice…'}
        </p>
      </Shell>
    );
  }
  if (!data) {
    return (
      <Shell>
        <div className="rounded-lg bg-white p-6 text-center shadow-sm">
          <h1 className="text-lg font-semibold">This link doesn’t work</h1>
          <p className="mt-1 text-sm text-slate-600">
            Check the message you received, or ask whoever sent the invoice for a new link.
          </p>
        </div>
      </Shell>
    );
  }
  return (
    <Shell>
      {checking === 'paid' || data.owed_minor === 0 ? (
        <p
          role="status"
          className="flex items-center gap-2 rounded-lg bg-emerald-50 p-4 text-emerald-800"
        >
          <CheckCircle2 aria-hidden className="h-5 w-5" /> Paid. Thank you! {data.company.name} has
          been told.
        </p>
      ) : checking === 'pending' ? (
        <p role="status" className="rounded-lg bg-amber-50 p-4 text-amber-900">
          We haven’t had confirmation of your payment yet. If you completed it, there’s nothing more
          to do: this page updates once the payment provider confirms it.
        </p>
      ) : null}
      <Pay token={token} inv={data} />
      <Paper token={token} inv={data} />
    </Shell>
  );
}

function Shell({ children }: { children: React.ReactNode }) {
  return (
    <main className="min-h-dvh bg-slate-100 px-3 py-6 text-slate-900 sm:py-10">
      <div className="mx-auto flex max-w-3xl flex-col gap-4">{children}</div>
    </main>
  );
}

function Pay({ token, inv }: { token: string; inv: PublicInvoice }) {
  const [email, setEmail] = useState(inv.bill_to.email ?? '');
  const [busy, setBusy] = useState<string>();
  const [error, setError] = useState<string>();
  const [part, setPart] = useState(false);
  const [amount, setAmount] = useState('');
  if (inv.owed_minor === 0) return null;
  const partCents = Math.round(Number(amount.replace(/\s/g, '').replace(',', '.')) * 100);

  async function pay(provider: string) {
    setBusy(provider);
    setError(undefined);
    try {
      const res = await sendJson<{ data: { url: string } }>('POST', `invoice-links/${token}/pay`, {
        provider,
        ...(email.trim() ? { email: email.trim() } : {}),
        ...(part && partCents > 0 ? { amount: partCents } : {}),
      });
      if (/^https:\/\//.test(res.data.url)) window.location.assign(res.data.url);
    } catch (e) {
      const p = e as { errors?: Record<string, string[]>; detail?: string };
      setError(
        Object.values(p.errors ?? {})[0]?.[0] ?? p.detail ?? 'That didn’t start. Please try again.',
      );
      setBusy(undefined);
    }
  }

  return (
    <section
      aria-label="Pay this invoice"
      className="flex flex-col gap-3 rounded-lg bg-white p-5 shadow-sm"
    >
      <h1 className="text-lg font-semibold">
        {money(inv.owed_minor)} to pay
        {inv.due_on ? `${inv.overdue ? ', due' : ' by'} ${longDate(inv.due_on)}` : ''}
      </h1>
      {inv.pay_with.length > 0 ? (
        <>
          {inv.pay_with.some((p) => p === 'paystack' || p === 'stripe') && !inv.bill_to.email ? (
            <label className="flex flex-col gap-1 text-sm">
              <span>Your email, for the receipt</span>
              <input
                type="email"
                value={email}
                onChange={(e) => setEmail(e.target.value)}
                autoComplete="email"
                className="min-h-11 rounded-md border border-slate-300 px-3"
              />
            </label>
          ) : null}
          {inv.part_payments ? (
            <div className="flex flex-col gap-2 text-sm">
              <label className="inline-flex items-center gap-2">
                <input
                  type="checkbox"
                  checked={part}
                  onChange={(e) => setPart(e.target.checked)}
                  className="h-4 w-4"
                />
                <span>Pay part of it now</span>
              </label>
              {part ? (
                <label className="flex flex-col gap-1">
                  <span>
                    How much (from {money(inv.part_payments.min_minor)} to {money(inv.owed_minor)})
                  </span>
                  <input
                    inputMode="decimal"
                    value={amount}
                    onChange={(e) => setAmount(e.target.value)}
                    placeholder="e.g. 2000"
                    className="min-h-11 rounded-md border border-slate-300 px-3"
                  />
                </label>
              ) : null}
            </div>
          ) : null}
          <div className={`grid gap-2 ${inv.pay_with.length > 1 ? 'sm:grid-cols-2' : ''}`}>
            {inv.pay_with.map((p) => (
              <button
                key={p}
                type="button"
                disabled={busy !== undefined}
                onClick={() => void pay(p)}
                className="inline-flex min-h-12 items-center justify-center gap-2 rounded-md px-5 font-semibold text-white disabled:opacity-60"
                style={{ background: inv.company.color }}
              >
                <CreditCard aria-hidden className="h-5 w-5" />{' '}
                {busy === p ? 'Opening…' : `Pay with ${methodNames[p] ?? p}`}
              </button>
            ))}
          </div>
          <p className="text-xs text-slate-500">
            You’ll finish on the provider’s own secure page. Card and bank details never reach us.
          </p>
        </>
      ) : null}
      {error ? (
        <p role="alert" className="text-sm text-rose-700">
          {error}
        </p>
      ) : null}
      {inv.bank_details ? (
        <div className="flex gap-3 rounded-md bg-slate-50 p-3 text-sm">
          <Landmark aria-hidden className="mt-0.5 h-5 w-5 text-slate-500" />
          <div>
            <p className="font-semibold">Or pay by EFT</p>
            <p className="whitespace-pre-line">{inv.bank_details}</p>
            <p>
              Reference: <strong>{inv.reference}</strong>
            </p>
          </div>
        </div>
      ) : null}
    </section>
  );
}

function Paper({ token, inv }: { token: string; inv: PublicInvoice }) {
  const c = inv.company;
  return (
    <article
      aria-label={`Invoice ${inv.number}`}
      className="rounded-lg bg-white p-5 shadow-sm sm:p-8"
    >
      <header
        className="flex flex-wrap items-start justify-between gap-4 border-b-4 pb-4"
        style={{ borderColor: c.color }}
      >
        <div className="text-sm leading-5">
          <p className="text-base font-bold">{c.name}</p>
          {c.address ? <p className="whitespace-pre-line text-slate-600">{c.address}</p> : null}
          {c.vat_number ? <p className="text-slate-600">VAT no. {c.vat_number}</p> : null}
        </div>
        <div className="text-right text-sm">
          <p className="text-2xl font-bold" style={{ color: c.color }}>
            {inv.vat_registered ? 'TAX INVOICE' : 'INVOICE'}
          </p>
          <p className="font-mono text-slate-600">{inv.number}</p>
          <p className="text-slate-600">{longDate(inv.issued_on)}</p>
        </div>
      </header>
      <p className="pt-4 text-sm">
        <span className="text-xs font-semibold uppercase tracking-wide text-slate-500">
          Bill to
        </span>
        <br />
        <strong>{inv.bill_to.name}</strong>
        {inv.title ? <span className="block text-slate-600">{inv.title}</span> : null}
      </p>
      <ul className="mt-3 divide-y divide-slate-100 border-y border-slate-200 text-sm">
        {inv.lines.map((l) =>
          l.kind === 'heading' ? (
            <li key={l.id} className="pt-4 pb-1 font-bold uppercase tracking-wide">
              {l.description}
            </li>
          ) : (
            <li key={l.id} className="flex items-start gap-3 py-3">
              <span className="flex-1">
                <span className="block whitespace-pre-line">{l.description}</span>
                <span className="text-xs text-slate-500">
                  {formatQuantity(l.quantity_milli)} × {money(l.unit_price_minor)}
                </span>
              </span>
              <span className="font-medium tabular-nums">
                {money(inv.prices_include_vat || !inv.vat_registered ? l.total_minor : l.net_minor)}
              </span>
            </li>
          ),
        )}
      </ul>
      <div className="mt-4 flex flex-col items-end gap-1 text-sm">
        {inv.vat_registered ? (
          <>
            <Row label="Total before VAT" value={inv.totals.subtotal_minor} />
            <Row label={`VAT ${inv.vat_rate_bp / 100}%`} value={inv.totals.vat_minor} />
          </>
        ) : null}
        <Row label="Total" value={inv.totals.total_minor} strong />
        {inv.paid_minor > 0 ? <Row label="Paid or credited" value={-inv.paid_minor} /> : null}
      </div>
      <a
        href={`${apiOrigin}/api/v1/invoice-links/${token}/pdf`}
        className="mt-6 inline-flex items-center gap-1 text-sm text-slate-600 underline"
      >
        <Download aria-hidden className="h-4 w-4" /> Download the PDF
      </a>
    </article>
  );
}

function Row({ label, value, strong }: { label: string; value: number; strong?: boolean }) {
  return (
    <div className={`flex w-64 justify-between ${strong ? 'text-lg font-bold' : ''}`}>
      <span>{label}</span>
      <span className="tabular-nums">{money(value)}</span>
    </div>
  );
}

function longDate(iso: string): string {
  return new Date(`${iso}T12:00:00`).toLocaleDateString('en-ZA', {
    day: 'numeric',
    month: 'long',
    year: 'numeric',
  });
}

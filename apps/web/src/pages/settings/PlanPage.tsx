import { useEffect, useRef, useState } from 'react';
import { Link, useSearchParams } from 'react-router';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import {
  AlertTriangle,
  Check,
  CreditCard,
  Download,
  Gift,
  Landmark,
  Minus,
  Plus,
} from 'lucide-react';
import { Button } from '../../components/ui';
import { api, unwrap, useMe } from '../../lib/api';
import { useSubmit } from '../../lib/forms';
import {
  rand,
  shortDate,
  usePlan,
  type PlanAddon,
  type PlanQuote,
  type PlanSummary,
  type Rewards,
} from '../../lib/plan';
import { FormMessage } from '../auth/AuthLayout';
import { AiCreditsCard } from './AiCreditsCard';

type DetailField = 'billing_name' | 'email' | 'vat_number' | 'address';

const input = 'min-h-11 rounded-md border border-border bg-surface px-3 text-sm font-normal';

/**
 * Your package (Sprint 29C, ADR-0076): what you're on, choosing or changing
 * a package with the price for today and each month (VAT shown), paying by
 * card or debit order, fixing a failed payment in one tap, and invoices.
 */
export function PlanPage() {
  const plan = usePlan();
  const [params, setParams] = useSearchParams();
  const queryClient = useQueryClient();
  const [result, setResult] = useState<{ tone: 'success' | 'danger'; text: string }>();
  const reference = params.get('reference') ?? params.get('trxref');
  const pay = params.get('pay');
  const started = useRef(false);

  // Back from the payment page, or "pay with another card" from an email.
  useEffect(() => {
    if (started.current || (!reference && !pay)) return;
    started.current = true;
    let tries = 0;
    async function check(ref: string) {
      const r = unwrap(await api.POST('/subscription/confirm', { body: { reference: ref } })).data;
      if (r.status === 'pending' && tries++ < 10) {
        setResult({ tone: 'success', text: r.message });
        setTimeout(() => void check(ref), 3000);
        return;
      }
      setResult({ tone: r.status === 'paid' ? 'success' : 'danger', text: r.message });
      setParams({}, { replace: true });
      void queryClient.invalidateQueries({ queryKey: ['plan'] });
      void queryClient.invalidateQueries({ queryKey: ['me'] });
    }
    if (reference) void check(reference);
    else if (pay === 'card' || pay === 'debit_order')
      void api.POST('/subscription/payment-method', { body: { method: pay } }).then((r) => {
        const url = r.data?.data.url;
        if (url) window.location.assign(url);
      });
  }, [reference, pay, setParams, queryClient]);

  const p = plan.data;
  return (
    <div className="mx-auto flex max-w-4xl flex-col gap-5">
      <header>
        <h1 className="text-2xl font-bold">Your package</h1>
        <p className="text-sm text-text-muted">
          Prices are per person a month{p?.vat_registered ? ', plus 15% VAT' : ''}. Change or stop
          any time.
        </p>
      </header>
      {result ? <FormMessage tone={result.tone} message={result.text} /> : null}
      {plan.isError ? (
        <FormMessage message="Only owners and admins see the package, or billing is busy. Try again in a minute." />
      ) : null}
      {p ? (
        <>
          {p.owing ? <Owing plan={p} /> : null}
          <Current plan={p} />
          {p.owing ? null : <Choose key={`${p.package?.key}-${p.seats}`} plan={p} />}
          {p.addons?.length ? <AddonsCard plan={p} addons={p.addons} /> : null}
          <AiCreditsCard />
          {p.rewards ? <RewardsCard rewards={p.rewards} /> : null}
          <Invoices plan={p} />
        </>
      ) : null}
    </div>
  );
}

function Owing({ plan }: { plan: PlanSummary }) {
  const o = plan.owing!;
  const form = useSubmit();
  async function fix(method: 'card' | 'debit_order') {
    const r = await form.run(async () =>
      unwrap(await api.POST('/subscription/payment-method', { body: { method } })),
    );
    if (r) window.location.assign(r.data.url);
  }
  return (
    <section
      role="alert"
      className="flex flex-col gap-3 rounded-xl border border-red-200 bg-red-50 p-4 text-red-900"
    >
      <p className="flex items-start gap-2">
        <AlertTriangle aria-hidden className="mt-0.5 h-5 w-5 shrink-0" />
        <span>
          <strong>
            Invoice {o.number} for {rand(o.total)} didn’t go through
          </strong>
          {o.failure ? `: ${o.failure.replace(/\.$/, '')}.` : '.'}{' '}
          {o.next_attempt_on
            ? `We’ll try again on ${shortDate(o.next_attempt_on)}. Nothing changes in your hub meanwhile.`
            : 'That was our last try; pay now to keep your package.'}
        </span>
      </p>
      <FormMessage message={form.message} />
      <div className="flex flex-wrap gap-2">
        <Button loading={form.busy} onClick={() => void fix('card')}>
          <CreditCard aria-hidden className="h-4 w-4" /> Pay with another card
        </Button>
        {plan.methods.includes('debit_order') ? (
          <Button variant="secondary" loading={form.busy} onClick={() => void fix('debit_order')}>
            <Landmark aria-hidden className="h-4 w-4" /> Switch to a debit order
          </Button>
        ) : null}
      </div>
    </section>
  );
}

function Current({ plan }: { plan: PlanSummary }) {
  const queryClient = useQueryClient();
  const form = useSubmit();
  async function stop(cancel: boolean) {
    const r = await form.run(async () =>
      unwrap(await api.POST('/subscription/cancel', { body: { cancel } })),
    );
    if (r) void queryClient.invalidateQueries({ queryKey: ['plan'] });
  }
  async function method(kind: 'card' | 'debit_order') {
    const r = await form.run(async () =>
      unwrap(await api.POST('/subscription/payment-method', { body: { method: kind } })),
    );
    if (r) window.location.assign(r.data.url);
  }
  const p = plan;
  let line: string;
  if (p.status === 'trial')
    line = `Free trial of ${p.package?.name ?? 'everything'}${p.trial_ends_on ? ` until ${shortDate(p.trial_ends_on)}` : ''}. No card on file.`;
  else if (p.paying && p.monthly)
    line = `${p.package?.name} · ${p.seats} people · ${rand(p.monthly.total)} a month${p.vat_registered ? ' incl. VAT' : ''}.`;
  else line = `${p.package?.name ?? 'No package'}. Nothing is charged.`;
  return (
    <section className="flex flex-col gap-2 rounded-xl border border-border bg-surface p-4">
      <p className="text-lg font-semibold">{line}</p>
      {p.next_charge ? (
        <p className="text-sm text-text-muted">
          Next charge {rand(p.next_charge.total)} on {shortDate(p.next_charge.on)}
          {p.method?.label ? ` by ${p.method.label}` : ''}
          {p.next_charge.rewards_off ? `, after ${rand(p.next_charge.rewards_off)} in rewards` : ''}
          .
        </p>
      ) : null}
      {p.pending ? (
        <p className="text-sm">
          From {shortDate(p.pending.on)}: {p.pending.package} for {p.pending.seats} people.
        </p>
      ) : null}
      {p.ends_on ? (
        <p className="text-sm">
          Your paid package ends on {shortDate(p.ends_on)}. Your work stays.{' '}
          <button
            type="button"
            className="font-semibold underline"
            onClick={() => void stop(false)}
          >
            Keep my package
          </button>
        </p>
      ) : null}
      <FormMessage message={form.message} />
      {p.paying ? (
        <div className="flex flex-wrap gap-3 text-sm">
          <button type="button" className="underline" onClick={() => void method('card')}>
            Change card
          </button>
          {p.methods.includes('debit_order') && p.method?.kind !== 'debit_order' ? (
            <button type="button" className="underline" onClick={() => void method('debit_order')}>
              Pay by debit order instead
            </button>
          ) : null}
          {!p.cancel_at_period_end ? (
            <button
              type="button"
              className="text-text-muted underline"
              onClick={() => void stop(true)}
            >
              Stop at the end of this month
            </button>
          ) : null}
        </div>
      ) : null}
    </section>
  );
}

function Choose({ plan }: { plan: PlanSummary }) {
  const me = useMe();
  const paid = plan.offers.filter((o) => o.price_per_seat > 0);
  const [key, setKey] = useState(
    plan.status === 'trial' ? (plan.package?.key ?? paid[0]?.key ?? '') : (plan.package?.key ?? ''),
  );
  const [seats, setSeats] = useState(plan.seats ?? 1);
  const [method, setMethod] = useState<'card' | 'debit_order'>(
    plan.method?.kind ?? plan.methods[0] ?? 'card',
  );
  // Typed values win; otherwise what HQ has, otherwise the workspace and the person's own email.
  const [typed, setTyped] = useState<Partial<Record<DetailField, string>>>({});
  const fallback: Record<DetailField, string> = {
    billing_name: plan.details?.billing_name ?? me.data?.workspace?.name ?? '',
    email: plan.details?.email ?? me.data?.user.email ?? '',
    vat_number: plan.details?.vat_number ?? '',
    address: plan.details?.address ?? '',
  };
  const details = { ...fallback, ...typed };
  const setDetails = (next: Record<DetailField, string>) => setTyped(next);
  const [more, setMore] = useState(false);
  const [done, setDone] = useState<string>();
  const queryClient = useQueryClient();
  const form = useSubmit();
  const offer = paid.find((o) => o.key === key);
  const count = Math.max(seats, offer?.min_seats ?? 1);
  const same = plan.paying && plan.package?.key === key && plan.seats === count;
  const quote = useQuery({
    queryKey: ['plan-quote', key, count],
    enabled: Boolean(offer) && !same,
    retry: false,
    queryFn: async () =>
      unwrap(await api.POST('/subscription/quote', { body: { package: key, seats: count } }))
        .data as unknown as PlanQuote,
  });
  const q = quote.data;

  async function go() {
    setDone(undefined);
    const r = await form.run(async () =>
      unwrap(
        await api.POST('/subscription/checkout', {
          body: {
            package: key,
            seats: count,
            method,
            email: details.email.trim(),
            billing_name: details.billing_name.trim(),
            vat_number: details.vat_number.trim() || null,
            address: details.address.trim() || null,
          },
        }),
      ),
    );
    if (!r) return;
    if (r.data.url) window.location.assign(r.data.url);
    else {
      setDone(r.data.message ?? 'Done.');
      void queryClient.invalidateQueries({ queryKey: ['plan'] });
      void queryClient.invalidateQueries({ queryKey: ['me'] });
    }
  }

  if (paid.length === 0) return null;
  return (
    <section className="flex flex-col gap-4 rounded-xl border border-border bg-surface p-4">
      <h2 className="text-lg font-semibold">
        {plan.paying ? 'Change your package' : 'Choose a package'}
      </h2>
      <div className="grid gap-3 sm:grid-cols-3" role="radiogroup" aria-label="Package">
        {paid.map((o) => (
          <button
            key={o.key}
            type="button"
            role="radio"
            aria-checked={o.key === key}
            onClick={() => setKey(o.key)}
            className={`flex flex-col gap-1 rounded-lg border p-3 text-left ${o.key === key ? 'border-brand ring-2 ring-brand/30' : 'border-border'}`}
          >
            <span className="flex items-center justify-between font-semibold">
              {o.name}
              {o.key === key ? <Check aria-hidden className="h-4 w-4 text-brand" /> : null}
            </span>
            <span className="text-sm">
              <strong>{rand(o.price_per_seat)}</strong> per person a month
            </span>
            {o.description ? (
              <span className="text-xs text-text-muted">{o.description}</span>
            ) : null}
            {plan.package?.key === o.key ? (
              <span className="text-xs font-medium text-brand">
                {plan.status === 'trial' ? 'You’re trying this' : 'Your package'}
              </span>
            ) : null}
          </button>
        ))}
      </div>
      <div className="flex flex-wrap items-center gap-3">
        <span className="text-sm font-semibold">People</span>
        <div className="flex items-center rounded-md border border-border">
          <button
            type="button"
            aria-label="Fewer people"
            className="grid h-11 w-11 place-items-center"
            onClick={() => setSeats(Math.max(1, count - 1))}
          >
            <Minus aria-hidden className="h-4 w-4" />
          </button>
          <input
            aria-label="People"
            inputMode="numeric"
            className="h-11 w-14 border-x border-border text-center"
            value={count}
            onChange={(e) => setSeats(Math.max(1, Number(e.target.value.replace(/\D/g, '')) || 1))}
          />
          <button
            type="button"
            aria-label="More people"
            className="grid h-11 w-11 place-items-center"
            onClick={() => setSeats(count + 1)}
          >
            <Plus aria-hidden className="h-4 w-4" />
          </button>
        </div>
        <span className="text-xs text-text-muted">Guests (clients, contractors) are free.</span>
      </div>
      {plan.methods.length > 1 ? (
        <div className="flex flex-wrap gap-2" role="radiogroup" aria-label="How to pay">
          {plan.methods.map((m) => (
            <button
              key={m}
              type="button"
              role="radio"
              aria-checked={method === m}
              onClick={() => setMethod(m)}
              className={`flex min-h-11 items-center gap-2 rounded-md border px-3 text-sm ${method === m ? 'border-brand bg-brand/5 font-semibold' : 'border-border'}`}
            >
              {m === 'card' ? (
                <CreditCard aria-hidden className="h-4 w-4" />
              ) : (
                <Landmark aria-hidden className="h-4 w-4" />
              )}
              {m === 'card' ? 'Card' : 'Debit order'}
            </button>
          ))}
        </div>
      ) : null}
      <div className="flex flex-col gap-2">
        <p className="text-sm">
          Invoice to <strong>{details.billing_name || '…'}</strong>, sent to{' '}
          <strong>{details.email || '…'}</strong>.{' '}
          <button type="button" className="underline" onClick={() => setMore(!more)}>
            {more ? 'Done' : 'Change, or add a VAT number'}
          </button>
        </p>
        {more ? (
          <div className="grid gap-2 sm:grid-cols-2">
            {(
              [
                ['billing_name', 'Company name on the invoice'],
                ['email', 'Send invoices to'],
                ['vat_number', 'Your VAT number (optional)'],
                ['address', 'Address (optional)'],
              ] as const
            ).map(([f, label]) => (
              <label key={f} className="flex flex-col gap-1 text-sm font-semibold">
                {label}
                <input
                  className={input}
                  value={details[f]}
                  onChange={(e) => setDetails({ ...details, [f]: e.target.value })}
                />
                <FormMessage message={form.fieldErrors[f]} />
              </label>
            ))}
          </div>
        ) : null}
      </div>
      {q && !same ? (
        <div className="rounded-lg bg-background p-3 text-sm">
          <p className="text-base font-semibold">
            {q.when === 'now'
              ? `${rand(q.today.total)} today`
              : `Nothing today · ${rand(q.monthly.total)} a month from ${shortDate(q.next_charge_on)}`}
          </p>
          <p className="text-text-muted">{q.explain}</p>
          {plan.vat_registered && q.when === 'now' ? (
            <p className="text-xs text-text-muted">
              {rand(q.today.subtotal)} + VAT {rand(q.today.vat)}
            </p>
          ) : null}
        </div>
      ) : null}
      <FormMessage message={form.message ?? form.fieldErrors.package ?? form.fieldErrors.seats} />
      <FormMessage tone="success" message={done} />
      <div className="flex flex-wrap items-center gap-3">
        <Button disabled={!offer || same || !q} loading={form.busy} onClick={() => void go()}>
          {q?.when === 'next_charge'
            ? `Change from ${shortDate(q.next_charge_on)}`
            : q
              ? `Pay ${rand(q.today.total)}${method === 'debit_order' ? ' by debit order' : ''}`
              : 'Choose a package'}
        </Button>
        {plan.test_mode ? (
          <span className="text-xs text-text-muted">Test payments: no money moves.</span>
        ) : (
          <span className="text-xs text-text-muted">
            {method === 'card'
              ? 'You’ll pay on Paystack’s secure page. Your card is saved there, not here.'
              : 'You approve the debit order with your bank.'}
          </span>
        )}
      </div>
    </section>
  );
}

const rewardKind: Record<Rewards['lines'][number]['kind'], string> = {
  idea: 'Idea accepted',
  bug: 'Bug confirmed',
  goodwill: 'Thank you from us',
  applied: 'Used',
  returned: 'Given back',
};

/** Rewards (Sprint 30D): what you've earned for ideas and bugs, taken off the next invoice on its own. */
/**
 * Add-ons (Sprint 57H, ADR-0165): extras on top of the package, such as payroll on Starter.
 * On a trial they're on straight away; when paying, the days left this month are charged now.
 */
function AddonsCard({ plan, addons }: { plan: PlanSummary; addons: PlanAddon[] }) {
  const queryClient = useQueryClient();
  const form = useSubmit();
  const [done, setDone] = useState<string>();
  async function change(a: PlanAddon, add: boolean) {
    const r = await form.run(async () =>
      unwrap(
        await api.POST(
          (add ? '/subscription/addons' : '/subscription/addons/remove') as never,
          { body: { key: a.key } } as never,
        ),
      ),
    );
    const data = (r as { data?: { url?: string; message?: string } } | undefined)?.data;
    if (data?.url) window.location.assign(data.url);
    else if (data) {
      setDone(data.message);
      void queryClient.invalidateQueries({ queryKey: ['plan'] });
      void queryClient.invalidateQueries({ queryKey: ['me'] });
    }
  }
  const vat = plan.vat_registered ? ' + VAT' : '';
  return (
    <section className="flex flex-col gap-3 rounded-xl border border-border bg-surface p-4">
      <div>
        <h2 className="text-lg font-semibold">Add-ons</h2>
        <p className="text-sm text-text-muted">
          Extras on top of your package.{' '}
          {plan.paying
            ? 'Adding one charges the days left this month; removing one keeps it until your next charge.'
            : 'On a trial they’re free until you start paying.'}
        </p>
      </div>
      {done ? <FormMessage tone="success" message={done} /> : null}
      <FormMessage message={form.message} />
      <ul className="flex flex-col divide-y divide-border">
        {addons.map((a) => (
          <li key={a.key} className="flex flex-wrap items-center justify-between gap-3 py-3">
            <span className="text-sm">
              <span className="font-semibold">{a.name}</span>{' '}
              <span className="text-text-muted">
                · {rand(a.price)}
                {a.pricing === 'per_person' ? ' a person' : ''} a month{vat}
              </span>
              {a.description ? (
                <span className="block text-text-muted">{a.description}</span>
              ) : null}
              {a.ends_on ? (
                <span className="block">Stays until {shortDate(a.ends_on)}.</span>
              ) : null}
            </span>
            {a.included ? (
              <span className="inline-flex items-center gap-1 text-sm text-success">
                <Check aria-hidden className="h-4 w-4" /> In your package
              </span>
            ) : a.active && !a.ends_on ? (
              <Button variant="ghost" loading={form.busy} onClick={() => void change(a, false)}>
                Remove {a.name}
              </Button>
            ) : a.on_sale || a.active ? (
              <Button variant="secondary" loading={form.busy} onClick={() => void change(a, true)}>
                {a.ends_on ? `Keep ${a.name}` : `Add ${a.name}`}
              </Button>
            ) : null}
          </li>
        ))}
      </ul>
    </section>
  );
}

function RewardsCard({ rewards }: { rewards: Rewards }) {
  return (
    <section
      aria-label="Rewards"
      className="flex flex-col gap-3 rounded-xl border border-border bg-surface p-4"
    >
      <div className="flex flex-wrap items-start gap-3">
        <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-amber-100 text-amber-700">
          <Gift aria-hidden className="h-5 w-5" />
        </span>
        <div className="min-w-0 flex-1">
          <h2 className="text-lg font-semibold">
            {rewards.balance > 0
              ? `${rand(rewards.balance)} in rewards`
              : 'Earn money off your package'}
          </h2>
          <p className="text-sm text-text-muted">
            {rand(rewards.idea)} for every idea we accept and {rand(rewards.bug)} for every bug we
            confirm, before VAT.{' '}
            {rewards.balance > 0 ? 'It comes off your next invoice on its own.' : ''}
          </p>
        </div>
        <Link
          to="/ideas?new=idea"
          className="inline-flex min-h-10 items-center rounded-md border border-border px-3 text-sm font-semibold hover:border-brand"
        >
          Suggest an idea
        </Link>
      </div>
      {rewards.lines.length > 0 ? (
        <ul className="flex flex-col divide-y divide-border text-sm">
          {rewards.lines.map((l, i) => (
            <li key={`${l.date}-${i}`} className="flex items-center gap-3 py-2">
              <span className="w-24 shrink-0 text-text-muted">{shortDate(l.date)}</span>
              <span className="min-w-0 flex-1 truncate">
                <span className="font-medium">{rewardKind[l.kind]}</span>
                {l.note ? <span className="text-text-muted"> · {l.note}</span> : null}
              </span>
              <span className={l.amount > 0 ? 'font-semibold text-success' : 'text-text-muted'}>
                {l.amount > 0 ? '+' : '−'}
                {rand(Math.abs(l.amount))}
              </span>
            </li>
          ))}
        </ul>
      ) : null}
    </section>
  );
}

function Invoices({ plan }: { plan: PlanSummary }) {
  if (plan.invoices.length === 0) return null;
  return (
    <section className="flex flex-col gap-2 rounded-xl border border-border bg-surface p-4">
      <h2 className="text-lg font-semibold">Invoices</h2>
      <table className="w-full text-sm">
        <thead className="text-left text-xs text-text-muted">
          <tr>
            <th className="py-1">Invoice</th>
            <th>Date</th>
            <th className="hidden sm:table-cell">Period</th>
            <th className="text-right">Total</th>
            <th className="text-right">Status</th>
            <th />
          </tr>
        </thead>
        <tbody>
          {plan.invoices.map((i) => (
            <tr key={i.id} className="border-t border-border">
              <td className="py-2 font-medium">{i.number}</td>
              <td>{shortDate(i.date)}</td>
              <td className="hidden sm:table-cell">{i.period}</td>
              <td className="text-right">{rand(i.total)}</td>
              <td className="text-right">
                {i.state === 'refunded' ? (
                  <span className="text-text-muted">Refunded</span>
                ) : i.state === 'part_refunded' ? (
                  <span className="text-warning">Part refunded</span>
                ) : i.state === 'confirming' ? (
                  <span className="text-warning">Checking with the bank</span>
                ) : i.status === 'paid' ? (
                  <span className="text-success">Paid</span>
                ) : (
                  <span className="text-danger">Not paid</span>
                )}
              </td>
              <td className="text-right">
                <a
                  href={`/api/v1/subscription/invoices/${i.id}/pdf`}
                  className="inline-flex items-center gap-1 underline"
                  aria-label={`Download ${i.number}`}
                >
                  <Download aria-hidden className="h-4 w-4" /> PDF
                </a>
              </td>
            </tr>
          ))}
        </tbody>
      </table>
    </section>
  );
}

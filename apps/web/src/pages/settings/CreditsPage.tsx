import { useEffect, useRef, useState } from 'react';
import { useSearchParams } from 'react-router';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { ArrowRightLeft, Download, MessageCircle, Settings2, Wallet } from 'lucide-react';
import { Button } from '../../components/ui';
import { api, unwrap } from '../../lib/api';
import { useSubmit } from '../../lib/forms';
import { rand } from '../../lib/plan';
import { FormMessage } from '../auth/AuthLayout';

type Category = 'marketing' | 'utility' | 'authentication' | 'service';

interface CreditWallet {
  id: string;
  company_id: string | null;
  name: string;
  balance: number;
  low_alert: number;
  auto_topup: number | null;
  usage: Partial<Record<Category, { messages: number; spent: number }>>;
}

interface Overview {
  enabled: boolean;
  can_manage: boolean;
  wallets: CreditWallet[];
  free_service: { phone_number_id: string; used: number; of: number }[];
  rates: Record<'ZA' | 'XX', Record<Category, number>>;
  min_topup: number;
}

const input = 'min-h-11 rounded-md border border-border bg-surface px-3 text-sm';
const categoryNames: Record<Category, string> = {
  marketing: 'Marketing',
  utility: 'Updates',
  authentication: 'Codes',
  service: 'Replies',
};
const chips = [20000, 50000, 100000, 200000];

/** 1 440 */
function count(n: number): string {
  return String(n).replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
}

function cents(rands: string): number {
  return Math.round(Number(rands.replace(/[^\d.]/g, '') || '0') * 100);
}

/**
 * WhatsApp credit (Sprint 29D, ADR-0077): each company's balance in rand,
 * what this month cost, the cost of a send before sending, top-ups split
 * between companies, moving credit, alerts, automatic top-up and statements.
 */
export function CreditsPage() {
  const queryClient = useQueryClient();
  const [params, setParams] = useSearchParams();
  const [back, setBack] = useState<string>();
  const checked = useRef(false);
  const data = useQuery({
    queryKey: ['credits'],
    retry: false,
    queryFn: async () => unwrap(await api.GET('/credits')).data as unknown as Overview,
  });
  const reference = params.get('reference') ?? params.get('trxref');

  // Back from paying for a top-up.
  useEffect(() => {
    if (!reference || checked.current) return;
    checked.current = true;
    void api.POST('/subscription/confirm', { body: { reference } }).then((r) => {
      setBack(r.data?.data.message ?? 'We’re checking the payment.');
      setParams({}, { replace: true });
      setTimeout(() => void queryClient.invalidateQueries({ queryKey: ['credits'] }), 1500);
    });
  }, [reference, setParams, queryClient]);

  // The group inbox only shows once it's used.
  const o = data.data
    ? {
        ...data.data,
        wallets: data.data.wallets.filter(
          (w) => w.company_id !== null || w.balance !== 0 || Object.keys(w.usage).length > 0,
        ),
      }
    : undefined;
  return (
    <div className="mx-auto flex max-w-4xl flex-col gap-5">
      <header>
        <h1 className="flex items-center gap-2 text-2xl font-bold">
          <MessageCircle aria-hidden className="h-6 w-6" /> WhatsApp credit
        </h1>
        <p className="text-sm text-text-muted">
          Meta charges for each delivered message. Replies to customers are free for the first 1,000
          a month on each number. You see the cost before anything is sent.
        </p>
      </header>
      <FormMessage tone="success" message={back} />
      {data.isError ? <FormMessage message="You can’t see WhatsApp credit here." /> : null}
      {o && !o.enabled ? (
        <p className="rounded-lg bg-background p-3 text-sm">
          Your WhatsApp messages are billed by Meta to your own card. Ask us to switch to credit
          bought here; then you pay in rand, with VAT invoices, from one place.
        </p>
      ) : null}
      {o ? (
        <>
          <div className="grid gap-3 sm:grid-cols-2">
            {o.wallets.map((w) => (
              <WalletCard key={w.id} wallet={w} manage={o.can_manage} min={o.min_topup} />
            ))}
          </div>
          {o.can_manage ? <TopUp overview={o} /> : null}
          <Estimate overview={o} />
          {o.can_manage && o.wallets.length > 1 ? <Move overview={o} /> : null}
          {o.free_service.length > 0 ? (
            <section className="rounded-xl border border-border bg-surface p-4 text-sm">
              <h2 className="mb-2 font-semibold">Free replies this month</h2>
              {o.free_service.map((f) => (
                <p key={f.phone_number_id}>
                  Number {f.phone_number_id}: {count(f.used)} of {count(f.of)} used
                </p>
              ))}
            </section>
          ) : null}
        </>
      ) : null}
    </div>
  );
}

function WalletCard({
  wallet,
  manage,
  min,
}: {
  wallet: CreditWallet;
  manage: boolean;
  min: number;
}) {
  const queryClient = useQueryClient();
  const form = useSubmit();
  const [open, setOpen] = useState(false);
  const [alert, setAlert] = useState(String(wallet.low_alert / 100));
  const [auto, setAuto] = useState(wallet.auto_topup ? String(wallet.auto_topup / 100) : '');
  const [month] = useState(() => new Date().toISOString().slice(0, 7));
  const low = wallet.balance < wallet.low_alert;
  const spent = Object.values(wallet.usage).reduce((a, u) => a + (u?.spent ?? 0), 0);
  const messages = Object.values(wallet.usage).reduce((a, u) => a + (u?.messages ?? 0), 0);

  async function save() {
    const r = await form.run(async () =>
      unwrap(
        await api.PUT('/credits/wallets/{wallet}/settings', {
          params: { path: { wallet: wallet.id } },
          body: { low_alert: cents(alert), auto_topup: auto.trim() ? cents(auto) : null },
        }),
      ),
    );
    if (r) {
      setOpen(false);
      void queryClient.invalidateQueries({ queryKey: ['credits'] });
    }
  }

  return (
    <section
      aria-label={wallet.name}
      className={`flex flex-col gap-2 rounded-xl border bg-surface p-4 ${low ? 'border-amber-300' : 'border-border'}`}
    >
      <div className="flex items-center justify-between">
        <h2 className="font-semibold">{wallet.name}</h2>
        <Wallet aria-hidden className="h-5 w-5 text-text-muted" />
      </div>
      <p className={`text-3xl font-bold ${low ? 'text-amber-700' : ''}`}>{rand(wallet.balance)}</p>
      <p className="text-sm text-text-muted">
        This month: {count(messages)} messages, {rand(spent)}
        {low ? ' · running low' : ''}
        {wallet.auto_topup ? ` · tops up ${rand(wallet.auto_topup)} by itself` : ''}
      </p>
      <div className="flex flex-wrap gap-1.5">
        {(Object.keys(categoryNames) as Category[])
          .filter((c) => wallet.usage[c])
          .map((c) => (
            <span key={c} className="rounded-full bg-background px-2 py-0.5 text-xs">
              {categoryNames[c]} {wallet.usage[c]?.messages} · {rand(wallet.usage[c]?.spent ?? 0)}
            </span>
          ))}
      </div>
      <div className="flex flex-wrap gap-3 text-sm">
        <a
          className="inline-flex items-center gap-1 underline"
          href={`/api/v1/credits/wallets/${wallet.id}/statement?month=${month}&format=csv`}
        >
          <Download aria-hidden className="h-4 w-4" /> This month’s statement
        </a>
        {manage ? (
          <button
            type="button"
            className="inline-flex items-center gap-1 underline"
            onClick={() => setOpen(!open)}
          >
            <Settings2 aria-hidden className="h-4 w-4" /> Alerts and top-up
          </button>
        ) : null}
      </div>
      {open ? (
        <div className="flex flex-col gap-2 rounded-lg bg-background p-3 text-sm">
          <label className="flex items-center justify-between gap-2">
            Tell me when it’s under (R)
            <input
              className={`${input} w-28`}
              inputMode="decimal"
              value={alert}
              onChange={(e) => setAlert(e.target.value)}
            />
          </label>
          <label className="flex items-center justify-between gap-2">
            Then top up by itself (R, empty for no)
            <input
              className={`${input} w-28`}
              inputMode="decimal"
              value={auto}
              placeholder={String(min / 100)}
              onChange={(e) => setAuto(e.target.value)}
            />
          </label>
          <FormMessage message={form.message ?? form.fieldErrors.auto_topup} />
          <Button className="self-start" loading={form.busy} onClick={() => void save()}>
            Save
          </Button>
        </div>
      ) : null}
    </section>
  );
}

function TopUp({ overview }: { overview: Overview }) {
  const queryClient = useQueryClient();
  const form = useSubmit();
  const companies = overview.wallets;
  // Start with R500 for whoever is lowest, the one most likely to need it.
  const lowest = [...companies].sort((a, b) => a.balance - b.balance)[0];
  const [amounts, setAmounts] = useState<Record<string, string>>(() =>
    Object.fromEntries(
      companies.map((w) => [w.company_id ?? 'group', w.id === lowest?.id ? '500' : '']),
    ),
  );
  const [done, setDone] = useState<string>();
  const split = Object.fromEntries(
    Object.entries(amounts)
      .map(([k, v]) => [k, cents(v)] as const)
      .filter(([, v]) => v > 0),
  );
  const total = Object.values(split).reduce((a, b) => a + b, 0);
  const vat = Math.round(total * 0.15);

  async function go() {
    setDone(undefined);
    const r = await form.run(async () =>
      unwrap(await api.POST('/credits/topup', { body: { split } as never })),
    );
    if (!r) return;
    if (r.data.url) window.location.assign(r.data.url);
    else {
      setDone(r.data.message ?? 'Done.');
      void queryClient.invalidateQueries({ queryKey: ['credits'] });
    }
  }

  return (
    <section className="flex flex-col gap-3 rounded-xl border border-border bg-surface p-4">
      <h2 className="text-lg font-semibold">Top up</h2>
      <div className="flex flex-col gap-2">
        {companies.map((w) => {
          const key = w.company_id ?? 'group';
          return (
            <div key={key} className="flex flex-wrap items-center gap-2 text-sm">
              <span className="w-44 font-medium">{w.name}</span>
              {chips.map((c) => (
                <button
                  key={c}
                  type="button"
                  aria-pressed={cents(amounts[key] ?? '') === c}
                  onClick={() => setAmounts({ ...amounts, [key]: String(c / 100) })}
                  className={`min-h-9 rounded-full border px-3 text-xs ${cents(amounts[key] ?? '') === c ? 'border-brand bg-brand/10 font-semibold' : 'border-border'}`}
                >
                  {rand(c).replace('.00', '')}
                </button>
              ))}
              <input
                aria-label={`Amount for ${w.name}`}
                className={`${input} w-28`}
                inputMode="decimal"
                placeholder="R"
                value={amounts[key] ?? ''}
                onChange={(e) => setAmounts({ ...amounts, [key]: e.target.value })}
              />
            </div>
          );
        })}
      </div>
      {total > 0 ? (
        <p className="text-sm">
          <strong>{rand(total)}</strong> of credit · invoice {rand(total + vat)} with VAT. Paid by
          the card or debit order on your package.
        </p>
      ) : null}
      <FormMessage message={form.message ?? form.fieldErrors.split} />
      <FormMessage tone="success" message={done} />
      <Button
        className="self-start"
        disabled={total === 0}
        loading={form.busy}
        onClick={() => void go()}
      >
        Top up {total > 0 ? rand(total) : ''}
      </Button>
    </section>
  );
}

function Estimate({ overview }: { overview: Overview }) {
  const [wallet, setWallet] = useState(
    [...overview.wallets].sort((a, b) => a.balance - b.balance)[0]?.company_id ?? null,
  );
  const [category, setCategory] = useState<Category>('marketing');
  const [count, setCount] = useState('240');
  const n = Math.max(1, Number(count.replace(/\D/g, '')) || 1);
  const q = useQuery({
    queryKey: ['credit-estimate', wallet, category, n],
    retry: false,
    queryFn: async () =>
      unwrap(
        await api.POST('/credits/estimate', {
          body: { company_id: wallet, category, count: n } as never,
        }),
      ).data,
  });
  return (
    <section className="flex flex-col gap-3 rounded-xl border border-border bg-surface p-4">
      <h2 className="text-lg font-semibold">What will a send cost?</h2>
      <div className="flex flex-wrap items-center gap-2 text-sm">
        <select
          aria-label="Company"
          className={input}
          value={wallet ?? 'group'}
          onChange={(e) => setWallet(e.target.value === 'group' ? null : e.target.value)}
        >
          {overview.wallets.map((w) => (
            <option key={w.id} value={w.company_id ?? 'group'}>
              {w.name}
            </option>
          ))}
        </select>
        <select
          aria-label="Kind of message"
          className={input}
          value={category}
          onChange={(e) => setCategory(e.target.value as Category)}
        >
          <option value="marketing">Marketing (offers, news)</option>
          <option value="utility">Updates (bookings, invoices)</option>
          <option value="service">Replies to customers</option>
        </select>
        <label className="flex items-center gap-2">
          to
          <input
            aria-label="How many people"
            className={`${input} w-24`}
            inputMode="numeric"
            value={count}
            onChange={(e) => setCount(e.target.value)}
          />
          people
        </label>
      </div>
      {q.data ? (
        <p className={`text-base font-semibold ${q.data.enough ? '' : 'text-amber-700'}`}>
          {q.data.sentence}
          {q.data.enough ? '' : ' Top up first.'}
        </p>
      ) : null}
    </section>
  );
}

function Move({ overview }: { overview: Overview }) {
  const queryClient = useQueryClient();
  const form = useSubmit();
  // From the fullest to the emptiest.
  const sorted = [...overview.wallets].sort((a, b) => b.balance - a.balance);
  const [from, setFrom] = useState(sorted[0]?.id ?? '');
  const [to, setTo] = useState(sorted[sorted.length - 1]?.id ?? '');
  const [amount, setAmount] = useState('');
  async function go() {
    const r = await form.run(async () =>
      unwrap(await api.POST('/credits/move', { body: { from, to, amount: cents(amount) } })),
    );
    if (r) {
      setAmount('');
      void queryClient.invalidateQueries({ queryKey: ['credits'] });
    }
  }
  return (
    <section className="flex flex-col gap-3 rounded-xl border border-border bg-surface p-4">
      <h2 className="flex items-center gap-2 text-lg font-semibold">
        <ArrowRightLeft aria-hidden className="h-5 w-5" /> Move credit
      </h2>
      <div className="flex flex-wrap items-center gap-2 text-sm">
        <select
          aria-label="From"
          className={input}
          value={from}
          onChange={(e) => setFrom(e.target.value)}
        >
          {overview.wallets.map((w) => (
            <option key={w.id} value={w.id}>
              {w.name} ({rand(w.balance)})
            </option>
          ))}
        </select>
        to
        <select
          aria-label="To"
          className={input}
          value={to}
          onChange={(e) => setTo(e.target.value)}
        >
          {overview.wallets.map((w) => (
            <option key={w.id} value={w.id}>
              {w.name}
            </option>
          ))}
        </select>
        <input
          aria-label="Amount to move"
          className={`${input} w-28`}
          inputMode="decimal"
          placeholder="R"
          value={amount}
          onChange={(e) => setAmount(e.target.value)}
        />
        <Button
          variant="secondary"
          loading={form.busy}
          disabled={!amount}
          onClick={() => void go()}
        >
          Move
        </Button>
      </div>
      <FormMessage message={form.message ?? form.fieldErrors.amount} />
    </section>
  );
}

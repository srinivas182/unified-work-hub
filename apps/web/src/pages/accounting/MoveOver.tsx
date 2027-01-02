import { useState } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { CheckCircle2, CircleAlert, FileUp, Landmark, ReceiptText, Users } from 'lucide-react';
import { longDate, useAccounts, type OpeningProposal, type SideBySide } from '../../lib/accounting';
import { useSubmit } from '../../lib/forms';
import { getJson } from '../../lib/jobs';
import { money, sendForm, sendJson } from '../../lib/quotes';
import { FormMessage } from '../auth/AuthLayout';

const q = (companyId: string, extra: Record<string, string> = {}) =>
  new URLSearchParams({ company_id: companyId, ...extra }).toString();

function Step({
  icon: Icon,
  title,
  text,
  children,
  done,
}: {
  icon: typeof Users;
  title: string;
  text: string;
  children: React.ReactNode;
  done?: string | null;
}) {
  return (
    <li className="flex flex-col gap-3 py-4 sm:flex-row sm:items-start">
      <span className="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-brand/10 text-brand">
        <Icon aria-hidden className="h-4 w-4" />
      </span>
      <div className="min-w-0 flex-1">
        <p className="font-semibold">{title}</p>
        <p className="text-sm text-text-muted">{text}</p>
        {done ? (
          <p role="status" className="mt-1 flex items-center gap-1.5 text-sm text-emerald-800">
            <CheckCircle2 aria-hidden className="h-4 w-4" /> {done}
          </p>
        ) : null}
      </div>
      <div className="flex shrink-0 flex-wrap gap-2">{children}</div>
    </li>
  );
}

const button =
  'min-h-10 rounded-md border border-border bg-surface px-3 text-sm font-semibold hover:bg-background disabled:opacity-60';

/**
 * Moving over (Sprint 36C): bring customers, the invoices still owed from
 * before the books start, and the opening balances from the other system,
 * or the balances from a file when nothing is connected.
 */
export function MoveOver({
  companyId,
  name,
  startsOn,
  connected,
  canPost,
}: {
  companyId: string;
  name: string | null;
  startsOn: string;
  connected: boolean;
  canPost: boolean;
}) {
  const form = useSubmit();
  const [customers, setCustomers] = useState<string | null>(null);
  const [invoices, setInvoices] = useState<string | null>(null);
  const [proposal, setProposal] = useState<OpeningProposal | null>(null);
  const [applied, setApplied] = useState<string | null>(null);
  const day = new Date(`${startsOn}T00:00:00Z`);
  day.setUTCDate(day.getUTCDate() - 1);
  const asAt = day.toISOString().slice(0, 10);

  async function bringCustomers() {
    const r = await form.run(() =>
      sendJson<{ data: { brought: number } }>('POST', 'accounting/move-over/customers', {
        company_id: companyId,
      }),
    );
    if (r)
      setCustomers(
        r.data.brought === 0
          ? 'Your client list already had them all.'
          : `Brought ${r.data.brought} new customer${r.data.brought === 1 ? '' : 's'} into your client list.`,
      );
  }
  async function bringInvoices() {
    const r = await form.run(() =>
      sendJson<{ data: { brought: number; owed_minor: number } }>(
        'POST',
        'accounting/move-over/invoices',
        { company_id: companyId },
      ),
    );
    if (r)
      setInvoices(
        r.data.brought === 0
          ? 'Nothing new to bring: every unpaid invoice is already here.'
          : `Brought ${r.data.brought} invoice${r.data.brought === 1 ? '' : 's'}, ${money(r.data.owed_minor)} still owed.`,
      );
  }
  async function balancesFromSystem() {
    const r = await form.run(() =>
      getJson<{ data: OpeningProposal }>(`accounting/move-over/opening-balances?${q(companyId)}`),
    );
    if (r) setProposal(r.data);
  }
  async function balancesFromFile(file: File) {
    const body = new FormData();
    body.set('company_id', companyId);
    body.set('file', file);
    const r = await form.run(() =>
      sendForm<{ data: OpeningProposal }>('accounting/move-over/opening-balances/file', body),
    );
    if (r) setProposal(r.data);
  }

  return (
    <section className="rounded-lg border border-border bg-surface p-4">
      <h3 className="text-base font-semibold">
        {connected && name ? `Moving over from ${name}` : 'Moving over from other software'}
      </h3>
      <p className="text-sm text-text-muted">
        Bring what you need once. The books here start on {longDate(startsOn)}.
      </p>
      <ol className="divide-y divide-border">
        {connected && name ? (
          <>
            <Step
              icon={Users}
              title="Customers"
              text={`Your ${name} customers in your client list, with their email addresses.`}
              done={customers}
            >
              <button
                type="button"
                className={button}
                disabled={form.busy}
                onClick={() => void bringCustomers()}
              >
                Bring customers
              </button>
            </Step>
            <Step
              icon={ReceiptText}
              title={`Unpaid invoices from before ${longDate(startsOn)}`}
              text="With what was already paid, so statements and ageing are right from day one. They aren’t posted again: your opening balances cover them."
              done={invoices}
            >
              <button
                type="button"
                className={button}
                disabled={form.busy}
                onClick={() => void bringInvoices()}
              >
                Bring unpaid invoices
              </button>
            </Step>
          </>
        ) : null}
        <Step
          icon={Landmark}
          title={`Opening balances on ${longDate(asAt)}`}
          text="Each account’s balance the day before the books start here. You check which account each one goes to before anything is set."
          done={applied}
        >
          {canPost ? (
            <>
              {connected && name ? (
                <button
                  type="button"
                  className={button}
                  disabled={form.busy}
                  onClick={() => void balancesFromSystem()}
                >
                  Get balances from {name}
                </button>
              ) : null}
              <label className={`${button} inline-flex cursor-pointer items-center gap-1.5`}>
                <FileUp aria-hidden className="h-4 w-4" /> Use a trial balance file
                <input
                  type="file"
                  accept=".csv,text/csv"
                  className="sr-only"
                  onChange={(e) => {
                    const f = e.target.files?.[0];
                    if (f) void balancesFromFile(f);
                    e.target.value = '';
                  }}
                />
              </label>
            </>
          ) : (
            <span className="text-sm text-text-muted">Finance people and owners set these.</span>
          )}
        </Step>
      </ol>
      <FormMessage message={form.message} />
      {proposal ? (
        <OpeningReview
          companyId={companyId}
          proposal={proposal}
          onDone={(m) => {
            setProposal(null);
            setApplied(m);
          }}
        />
      ) : null}
    </section>
  );
}

function OpeningReview({
  companyId,
  proposal,
  onDone,
}: {
  companyId: string;
  proposal: OpeningProposal;
  onDone: (message: string) => void;
}) {
  const accounts = useAccounts(companyId);
  const queryClient = useQueryClient();
  const form = useSubmit();
  const [chosen, setChosen] = useState<Record<number, string>>(() =>
    Object.fromEntries(
      proposal.rows.map((r, i) => [i, r.account_id ?? '']).filter(([, v]) => v !== ''),
    ),
  );
  const list = accounts.data ?? [];
  const byId = Object.fromEntries(list.map((a) => [a.id, a]));
  const missing = proposal.rows.filter((_, i) => !chosen[i]).length;
  const difference = proposal.debits_minor - proposal.credits_minor;

  async function apply() {
    const r = await form.run(() =>
      sendJson('PUT', 'accounting/move-over/opening-balances', {
        company_id: companyId,
        rows: proposal.rows.map((row, i) => ({
          account_id: chosen[i],
          amount_minor: row.amount_minor,
        })),
      }),
    );
    if (r === undefined) return;
    void queryClient.invalidateQueries({ queryKey: ['accounting-opening'] });
    onDone(`Opening balances set from ${proposal.source}.`);
  }

  return (
    <div className="mt-3 rounded-md border border-border">
      <div className="flex flex-wrap items-baseline justify-between gap-2 border-b border-border px-3 py-2 text-sm">
        <span className="font-semibold">
          {proposal.rows.length} balances from {proposal.source} on {longDate(proposal.as_at)}
        </span>
        <span className="text-text-muted">
          Debits {money(proposal.debits_minor)} · Credits {money(proposal.credits_minor)}
        </span>
      </div>
      <div className="overflow-x-auto">
        <table className="w-full text-sm">
          <thead className="text-left text-xs text-text-muted">
            <tr>
              <th className="px-3 py-1.5 font-normal">In {proposal.source}</th>
              <th className="px-3 text-right font-normal">Balance</th>
              <th className="px-3 font-normal">Goes to here</th>
            </tr>
          </thead>
          <tbody>
            {proposal.rows.map((row, i) => {
              const a = chosen[i] ? byId[chosen[i]] : undefined;
              const folds = a ? a.type === 'income' || a.type === 'expense' : row.folds;
              return (
                <tr key={i} className={`border-t border-border ${chosen[i] ? '' : 'bg-amber-50'}`}>
                  <td className="px-3 py-1.5">
                    {row.code ? (
                      <span className="mr-2 text-xs text-text-muted">{row.code}</span>
                    ) : null}
                    {row.name}
                  </td>
                  <td className="whitespace-nowrap px-3 text-right tabular-nums">
                    {money(Math.abs(row.amount_minor))} {row.amount_minor >= 0 ? 'Dr' : 'Cr'}
                  </td>
                  <td className="px-3 py-1">
                    <select
                      aria-label={`Account for ${row.name}`}
                      value={chosen[i] ?? ''}
                      onChange={(e) => setChosen({ ...chosen, [i]: e.target.value })}
                      className="min-h-9 w-full min-w-48 rounded-md border border-border bg-surface px-2"
                    >
                      <option value="">Choose an account</option>
                      {list.map((acc) => (
                        <option key={acc.id} value={acc.id}>
                          {acc.code} · {acc.name}
                        </option>
                      ))}
                    </select>
                    {folds ? (
                      <span className="text-xs text-text-muted">
                        Last year’s income and costs are added into retained earnings.
                      </span>
                    ) : null}
                  </td>
                </tr>
              );
            })}
          </tbody>
        </table>
      </div>
      <div className="flex flex-wrap items-center gap-3 border-t border-border px-3 py-2 text-sm">
        {missing > 0 ? (
          <span className="flex items-center gap-1.5 text-amber-900">
            <CircleAlert aria-hidden className="h-4 w-4" /> Choose an account for {missing} line
            {missing === 1 ? '' : 's'}.
          </span>
        ) : difference !== 0 ? (
          <span className="text-text-muted">
            The balances are {money(Math.abs(difference))} apart; that goes to the opening balances
            account.
          </span>
        ) : (
          <span className="flex items-center gap-1.5 text-emerald-800">
            <CheckCircle2 aria-hidden className="h-4 w-4" /> Debits and credits agree.
          </span>
        )}
        <button
          type="button"
          onClick={() => void apply()}
          disabled={missing > 0 || form.busy}
          className="ml-auto min-h-10 rounded-md bg-brand px-4 font-semibold text-white disabled:opacity-50"
        >
          Use these balances
        </button>
      </div>
      <FormMessage message={form.message} />
    </div>
  );
}

/** The last six months, newest first, as YYYY-MM. */
function lastMonths(): string[] {
  const now = new Date();
  return Array.from({ length: 6 }, (_, i) => {
    const d = new Date(Date.UTC(now.getUTCFullYear(), now.getUTCMonth() - i, 1));
    return d.toISOString().slice(0, 7);
  });
}

/**
 * Side by side (Sprint 36C): while both systems are in use, compare a month's
 * invoices here and there until they agree, then stop bringing from there.
 */
export function SideBySideCheck({
  companyId,
  name,
  bringing,
  canManage,
  onSwitch,
}: {
  companyId: string;
  name: string;
  bringing: boolean;
  canManage: boolean;
  onSwitch: () => Promise<void>;
}) {
  const [months] = useState(lastMonths);
  const [month, setMonth] = useState(months[0]!);
  const [switching, setSwitching] = useState(false);
  const check = useQuery({
    throwOnError: false, // shows its own message when this fails
    queryKey: ['accounting-side-by-side', companyId, month],
    queryFn: async () =>
      (
        await getJson<{ data: SideBySide }>(
          `accounting/move-over/compare?${q(companyId, { month })}`,
        )
      ).data,
  });
  const c = check.data;
  const issues = c ? c.only_here.length + c.only_there.length + c.different.length : 0;

  return (
    <section className="rounded-lg border border-border bg-surface p-4">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h3 className="text-base font-semibold">Side by side</h3>
          <p className="text-sm text-text-muted">
            Using both while you move over? Check a month’s invoices agree before you switch.
          </p>
        </div>
        <label className="flex flex-col gap-1 text-sm">
          <span className="text-xs text-text-muted">Month</span>
          <select
            value={month}
            onChange={(e) => setMonth(e.target.value)}
            className="min-h-10 rounded-md border border-border bg-surface px-2"
          >
            {months.map((m) => (
              <option key={m} value={m}>
                {new Date(`${m}-01T00:00:00Z`).toLocaleString('en-ZA', {
                  month: 'long',
                  year: 'numeric',
                  timeZone: 'UTC',
                })}
              </option>
            ))}
          </select>
        </label>
      </div>
      {check.isLoading ? <p className="mt-3 text-sm text-text-muted">Comparing…</p> : null}
      {check.error ? (
        <p className="mt-3 text-sm text-amber-900">
          We couldn’t ask {name} just now. Try again in a minute.
        </p>
      ) : null}
      {c ? (
        <div className="mt-3 flex flex-col gap-3">
          <div className="grid gap-3 sm:grid-cols-3">
            <div className="rounded-md bg-background p-3">
              <p className="text-xs text-text-muted">Here</p>
              <p className="font-semibold tabular-nums">
                {c.here.count} invoices · {money(c.here.total_minor)}
              </p>
            </div>
            <div className="rounded-md bg-background p-3">
              <p className="text-xs text-text-muted">In {name}</p>
              <p className="font-semibold tabular-nums">
                {c.there.count} invoices · {money(c.there.total_minor)}
              </p>
            </div>
            <div
              className={`rounded-md p-3 ${c.in_step ? 'bg-emerald-50 text-emerald-900' : 'bg-amber-50 text-amber-900'}`}
            >
              <p className="text-xs">{c.month}</p>
              <p className="flex items-center gap-1.5 font-semibold">
                {c.in_step ? (
                  <>
                    <CheckCircle2 aria-hidden className="h-4 w-4" /> In step: {c.matched} match
                  </>
                ) : (
                  <>
                    <CircleAlert aria-hidden className="h-4 w-4" /> {issues} to look at, {c.matched}{' '}
                    match
                  </>
                )}
              </p>
            </div>
          </div>
          {issues > 0 ? (
            <ul className="divide-y divide-border rounded-md border border-border text-sm">
              {c.only_here.map((d) => (
                <li key={`h${d.number}`} className="flex flex-wrap gap-x-3 px-3 py-2">
                  <span className="font-semibold">{d.number}</span>
                  <span className="flex-1">Only here, not in {name} yet</span>
                  <span className="tabular-nums">{money(d.total_minor)}</span>
                </li>
              ))}
              {c.only_there.map((d) => (
                <li key={`t${d.number}`} className="flex flex-wrap gap-x-3 px-3 py-2">
                  <span className="font-semibold">{d.number}</span>
                  <span className="flex-1">Only in {name}, not here</span>
                  <span className="tabular-nums">{money(d.total_minor)}</span>
                </li>
              ))}
              {c.different.map((d) => (
                <li key={`d${d.number}`} className="flex flex-wrap gap-x-3 px-3 py-2">
                  <span className="font-semibold">{d.number}</span>
                  <span className="flex-1">Different amounts</span>
                  <span className="tabular-nums">
                    {money(d.here_minor)} here · {money(d.there_minor)} in {name}
                  </span>
                </li>
              ))}
            </ul>
          ) : null}
          {!c.in_step ? (
            <p className="text-xs text-text-muted">
              Usually a sync now settles “only here” and “only in {name}”. Different amounts need a
              credit note on one side.
            </p>
          ) : null}
          {c.in_step && bringing && canManage ? (
            <div className="flex flex-wrap items-center gap-3 rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm">
              <span className="flex-1">
                Ready to switch? Make invoices here from now on: we stop bringing invoices and
                payments from {name}, and keep sending everything made here.
              </span>
              <button
                type="button"
                disabled={switching}
                onClick={() => {
                  setSwitching(true);
                  void onSwitch().finally(() => setSwitching(false));
                }}
                className="min-h-10 rounded-md bg-brand px-3 font-semibold text-white disabled:opacity-60"
              >
                Switch to invoicing here
              </button>
            </div>
          ) : null}
        </div>
      ) : null}
    </section>
  );
}

import { Fragment, useState, type FormEvent } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { Building2, CheckCheck, FileUp, Search, Sparkles, Undo2 } from 'lucide-react';
import { Button, Card, EmptyState } from '../../components/ui';
import {
  bankNames,
  longDate,
  useBankAccounts,
  useBankLines,
  matchLabels,
  type BankAccountView,
  type BankLine,
  type BankKey,
  type BankLineStatus,
} from '../../lib/accounting';
import { useSubmit } from '../../lib/forms';
import { money, sendJson } from '../../lib/quotes';
import { FormMessage } from '../auth/AuthLayout';
import { FeedBar } from './FeedBar';
import { MatchPanel } from './MatchPanel';
import { Reconcile } from './Reconcile';
import { BankRules } from './BankRules';
import { StatementImport } from './StatementImport';

const filters: { key: BankLineStatus | 'all'; label: string }[] = [
  { key: 'new', label: 'To match' },
  { key: 'matched', label: 'Matched' },
  { key: 'ignored', label: 'Left out' },
  { key: 'all', label: 'All' },
];

/**
 * Bank (Sprint 33A): each bank account, its statement lines, and bringing in
 * statements. Matching the lines to the books comes in 33B.
 */
export function Bank({
  companyId,
  canManage,
  canReopen = false,
}: {
  companyId: string;
  canManage: boolean;
  canReopen?: boolean;
}) {
  const accounts = useBankAccounts(companyId);
  const [selected, setSelected] = useState<string>();
  const [adding, setAdding] = useState(false);
  const [rules, setRules] = useState(false);
  const list = accounts.data ?? [];
  const current = list.find((a) => a.id === selected) ?? list[0];

  if (accounts.isLoading) return <p className="text-sm text-text-muted">Opening your bank…</p>;

  if (list.length === 0 || adding) {
    return list.length === 0 && !canManage ? (
      <EmptyState
        icon={Building2}
        title="No bank accounts yet"
        message="Someone who manages the books adds the company’s bank accounts here."
      />
    ) : (
      <AddBankAccount
        companyId={companyId}
        first={list.length === 0}
        onDone={(id) => {
          setAdding(false);
          if (id) setSelected(id);
        }}
      />
    );
  }

  return (
    <div className="flex flex-col gap-4">
      <div className="flex flex-wrap items-stretch gap-3">
        {list.map((a) => (
          <BankCard
            key={a.id}
            account={a}
            active={a.id === current?.id}
            onClick={() => setSelected(a.id)}
          />
        ))}
        {canManage ? (
          <button
            type="button"
            onClick={() => setAdding(true)}
            className="min-h-24 rounded-lg border border-dashed border-border px-4 text-sm text-text-muted hover:border-brand hover:text-brand"
          >
            + Add a bank account
          </button>
        ) : null}
        <button
          type="button"
          onClick={() => setRules(true)}
          className="ml-auto self-end text-sm underline"
        >
          Bank rules
        </button>
      </div>
      {rules ? (
        <BankRules companyId={companyId} canManage={canManage} onClose={() => setRules(false)} />
      ) : null}
      {current ? <BankLines account={current} canManage={canManage} canReopen={canReopen} /> : null}
    </div>
  );
}

function BankCard({
  account,
  active,
  onClick,
}: {
  account: BankAccountView;
  active: boolean;
  onClick: () => void;
}) {
  const s = account.summary;
  return (
    <button
      type="button"
      onClick={onClick}
      aria-pressed={active}
      className={`flex min-h-24 min-w-56 flex-col items-start gap-1 rounded-lg border bg-surface p-4 text-left shadow-sm ${active ? 'border-brand ring-2 ring-brand/30' : 'border-border hover:border-brand/50'}`}
    >
      <span className="flex items-center gap-2 text-xs font-semibold uppercase tracking-wide text-text-muted">
        <BankMark bank={account.bank} /> {account.bank_label}
        {account.number_last4 ? (
          <span className="font-normal">•• {account.number_last4}</span>
        ) : null}
      </span>
      <span className="font-semibold">{account.name}</span>
      {s && s.statement_balance_minor !== null ? (
        <span className="whitespace-nowrap text-sm tabular-nums">
          {money(s.statement_balance_minor)}{' '}
          <span className="text-xs text-text-muted">on {longDate(s.last_date)}</span>
        </span>
      ) : (
        <span className="text-sm text-text-muted">
          {s?.last_date ? `Up to ${longDate(s.last_date)}` : 'No statement yet'}
        </span>
      )}
      {s && s.new > 0 ? (
        <span className="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-900">
          {s.new} to match
        </span>
      ) : s && s.matched > 0 ? (
        <span className="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-semibold text-emerald-900">
          All matched
        </span>
      ) : null}
    </button>
  );
}

/** A small coloured square with the bank's initials (not its logo). */
function BankMark({ bank }: { bank: BankKey }) {
  const initials: Record<BankKey, string> = {
    fnb: 'FN',
    absa: 'AB',
    standard: 'SB',
    nedbank: 'NB',
    capitec: 'CA',
    investec: 'IN',
    tyme: 'TY',
    discovery: 'DI',
    other: '··',
  };
  return (
    <span
      aria-hidden
      className="inline-flex h-5 w-5 items-center justify-center rounded bg-brand/10 text-[9px] font-bold text-brand"
    >
      {initials[bank]}
    </span>
  );
}

function BankLines({
  account,
  canManage,
  canReopen,
}: {
  account: BankAccountView;
  canManage: boolean;
  canReopen: boolean;
}) {
  const [view, setView] = useState<'lines' | 'reconcile'>('lines');
  const queryClient = useQueryClient();
  const [filter, setFilter] = useState<BankLineStatus | 'all'>('new');
  const [search, setSearch] = useState('');
  const [open, setOpen] = useState<BankLine | null>(null);
  const [importing, setImporting] = useState(false);
  const [done, setDone] = useState<{
    id: string;
    added: number;
    duplicates: number;
    auto: number;
  } | null>(null);
  const [sureDone, setSureDone] = useState<number | null>(null);
  const lines = useBankLines(account.id, filter, search);
  const form = useSubmit();
  const s = account.summary;

  function refresh() {
    void queryClient.invalidateQueries({ queryKey: ['bank-lines', account.id] });
    void queryClient.invalidateQueries({ queryKey: ['bank-accounts', account.company_id] });
  }
  async function act(path: string, body?: unknown) {
    if (await form.run(() => sendJson('POST', path, body))) refresh();
  }
  async function matchBest(l: BankLine) {
    if (!l.best) return;
    await act(`accounting/bank-lines/${l.id}/match`, { type: l.best.type, ref: l.best.ref });
  }
  async function matchSure() {
    const r = await form.run(() =>
      sendJson<{ data: { matched: number } }>(
        'POST',
        `accounting/bank-accounts/${account.id}/match-sure`,
      ),
    );
    if (r) {
      setSureDone(r.data.matched);
      refresh();
    }
  }
  async function undo() {
    if (!done) return;
    if (await form.run(() => sendJson('DELETE', `accounting/bank-imports/${done.id}`))) {
      setDone(null);
      refresh();
    }
  }
  const counts: Record<string, number | undefined> = {
    new: s?.new,
    matched: s?.matched,
    ignored: s?.ignored,
    all: s ? s.new + s.matched + s.ignored : undefined,
  };

  return (
    <Card
      title={`${account.name} · in the books as ${account.account.code} ${account.account.name}`}
      actions={
        canManage ? (
          <Button onClick={() => setImporting(true)}>
            <FileUp aria-hidden className="h-4 w-4" /> Bring in a statement
          </Button>
        ) : null
      }
    >
      {done ? (
        <div
          role="status"
          className="mb-3 flex flex-wrap items-center justify-between gap-2 rounded-md bg-emerald-50 px-3 py-2 text-sm text-emerald-900"
        >
          <span>
            {done.added === 0
              ? 'Everything in that statement was already here. Nothing was added twice.'
              : `${done.added} new transaction${done.added === 1 ? '' : 's'} brought in${done.duplicates > 0 ? `; ${done.duplicates} already here were skipped` : ''}${done.auto > 0 ? `. ${done.auto} matched by themselves` : ''}.`}
          </span>
          {done.added > 0 ? (
            <button
              type="button"
              onClick={() => void undo()}
              className="inline-flex items-center gap-1 font-semibold underline"
            >
              <Undo2 aria-hidden className="h-4 w-4" /> Undo
            </button>
          ) : null}
        </div>
      ) : null}
      <FeedBar account={account} canManage={canManage} />
      <div
        role="tablist"
        aria-label="View"
        className="mb-3 flex gap-4 border-b border-border text-sm"
      >
        {(
          [
            ['lines', 'Lines'],
            ['reconcile', 'Reconcile a month'],
          ] as const
        ).map(([k, label]) => (
          <button
            key={k}
            role="tab"
            type="button"
            aria-selected={view === k}
            onClick={() => setView(k)}
            className={`-mb-px border-b-2 pb-2 ${view === k ? 'border-brand font-semibold text-text' : 'border-transparent text-text-muted hover:text-text'}`}
          >
            {label}
          </button>
        ))}
      </div>
      {view === 'reconcile' ? (
        <Reconcile
          account={account}
          canManage={canManage}
          canReopen={canReopen}
          onShowToMatch={() => {
            setView('lines');
            setFilter('new');
          }}
        />
      ) : (
        <>
          <FormMessage message={form.message} />
          {sureDone !== null ? (
            <p
              role="status"
              className="mb-3 rounded-md bg-emerald-50 px-3 py-2 text-sm text-emerald-900"
            >
              {sureDone} line{sureDone === 1 ? '' : 's'} matched. Anything that could be two things
              is left for you.
            </p>
          ) : null}
          {canManage && filter === 'new' && (lines.data?.meta.sure ?? 0) > 0 ? (
            <div className="mb-3 flex flex-wrap items-center justify-between gap-2 rounded-lg border border-brand/30 bg-brand/5 px-4 py-3">
              <p className="text-sm">
                <span className="font-semibold">{lines.data?.meta.sure} lines</span> can only be one
                thing: the document number is in the line, a rule fits, or the amount is already in
                the books.
              </p>
              <Button onClick={() => void matchSure()} loading={form.busy}>
                <CheckCheck aria-hidden className="h-4 w-4" /> Match the {lines.data?.meta.sure}{' '}
                sure ones
              </Button>
            </div>
          ) : null}
          <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
            <div role="tablist" aria-label="Show lines" className="flex flex-wrap gap-1">
              {filters.map((f) => (
                <button
                  key={f.key}
                  role="tab"
                  type="button"
                  aria-selected={filter === f.key}
                  onClick={() => setFilter(f.key)}
                  className={`min-h-9 rounded-full border px-3 text-sm ${filter === f.key ? 'border-brand bg-brand text-white' : 'border-border hover:bg-background'}`}
                >
                  {f.label}
                  {counts[f.key] !== undefined ? (
                    <span className="ml-1 opacity-75">{counts[f.key]}</span>
                  ) : null}
                </button>
              ))}
            </div>
            <label className="flex min-h-9 items-center gap-2 rounded-md border border-border px-2 text-sm">
              <Search aria-hidden className="h-4 w-4 text-text-muted" />
              <span className="sr-only">Search lines</span>
              <input
                value={search}
                onChange={(e) => setSearch(e.target.value)}
                placeholder="Search descriptions"
                className="w-48 bg-transparent outline-none"
              />
            </label>
          </div>

          {lines.data && lines.data.data.length === 0 ? (
            <p className="py-6 text-center text-sm text-text-muted">
              {s && s.new + s.matched + s.ignored === 0
                ? 'No statement yet. Download one from your online banking (OFX is best, CSV works too) and bring it in.'
                : filter === 'new'
                  ? 'Nothing left to match here.'
                  : 'No lines here.'}
            </p>
          ) : (
            <div className="overflow-x-auto">
              <table className="w-full text-sm">
                <thead className="text-left text-xs text-text-muted">
                  <tr>
                    <th className="py-2">Date</th>
                    <th>Description</th>
                    <th className="whitespace-nowrap pl-3 text-right">Money in</th>
                    <th className="whitespace-nowrap pl-3 text-right">Money out</th>
                    <th className="pl-3" />
                  </tr>
                </thead>
                <tbody className="divide-y divide-border">
                  {(lines.data?.data ?? []).map((l) => (
                    <Fragment key={l.id}>
                      <tr className={l.status === 'ignored' ? 'text-text-muted' : ''}>
                        <td className="whitespace-nowrap py-2 pr-3">{longDate(l.date)}</td>
                        <td>
                          <span className={l.status === 'ignored' ? 'line-through' : ''}>
                            {l.description}
                          </span>
                          {l.reference ? (
                            <span className="ml-2 text-xs text-text-muted">{l.reference}</span>
                          ) : null}
                          {l.note ? (
                            <span className="block text-xs text-text-muted">
                              Left out: {l.note}
                            </span>
                          ) : null}
                          {l.status === 'matched' ? (
                            <span className="ml-2 whitespace-nowrap rounded-full bg-emerald-100 px-2 text-xs text-emerald-900">
                              Matched{l.match_type ? ` · ${matchLabels[l.match_type]}` : ''}
                            </span>
                          ) : null}
                          {l.status === 'new' && l.best ? (
                            <span
                              className={`mt-1 flex items-center gap-1 text-xs ${l.best.sure ? 'text-emerald-800' : 'text-text-muted'}`}
                            >
                              {l.best.sure ? (
                                <CheckCheck aria-hidden className="h-3.5 w-3.5" />
                              ) : (
                                <Sparkles aria-hidden className="h-3.5 w-3.5" />
                              )}
                              <span className="font-semibold">
                                {l.best.sure ? 'Sure:' : 'Maybe:'}
                              </span>{' '}
                              {l.best.label}
                            </span>
                          ) : null}
                        </td>
                        <td className="whitespace-nowrap pl-3 text-right tabular-nums text-emerald-800">
                          {l.amount_minor > 0 ? money(l.amount_minor) : ''}
                        </td>
                        <td className="whitespace-nowrap pl-3 text-right tabular-nums">
                          {l.amount_minor < 0 ? money(-l.amount_minor) : ''}
                        </td>
                        <td className="whitespace-nowrap pl-3 text-right">
                          {canManage && l.status === 'new' ? (
                            <span className="inline-flex items-center gap-2">
                              {l.best ? (
                                <button
                                  type="button"
                                  onClick={() => void matchBest(l)}
                                  aria-label={`Match: ${l.best.label}`}
                                  disabled={form.busy}
                                  className={`min-h-8 rounded-md px-3 text-sm font-semibold disabled:opacity-50 ${l.best.sure ? 'bg-brand text-brand-contrast hover:opacity-90' : 'border border-border hover:bg-background'}`}
                                >
                                  Match
                                </button>
                              ) : null}
                              <button
                                type="button"
                                className="text-xs underline"
                                onClick={() => setOpen(l)}
                              >
                                {l.best ? 'Something else' : 'Find a match'}
                              </button>
                            </span>
                          ) : canManage && l.status === 'matched' ? (
                            <button
                              type="button"
                              className="text-xs text-text-muted underline hover:text-text"
                              onClick={() => void act(`accounting/bank-lines/${l.id}/unmatch`)}
                            >
                              Undo match
                            </button>
                          ) : canManage && l.status === 'ignored' ? (
                            <button
                              type="button"
                              className="text-xs underline"
                              onClick={() => void act(`accounting/bank-lines/${l.id}/restore`)}
                            >
                              Put back
                            </button>
                          ) : null}
                        </td>
                      </tr>
                    </Fragment>
                  ))}
                </tbody>
              </table>
              {lines.data && lines.data.meta.total > lines.data.data.length ? (
                <p className="pt-2 text-xs text-text-muted">
                  Showing the newest {lines.data.data.length} of {lines.data.meta.total}. Search to
                  find older ones.
                </p>
              ) : null}
            </div>
          )}
        </>
      )}
      {open ? (
        <MatchPanel
          account={account}
          line={open}
          onClose={() => setOpen(null)}
          onDone={() => {
            setOpen(null);
            refresh();
          }}
        />
      ) : null}
      {importing ? (
        <StatementImport
          account={account}
          onClose={() => setImporting(false)}
          onDone={(r) => {
            setImporting(false);
            setDone(r);
            setSureDone(null);
            setFilter('new');
            refresh();
          }}
        />
      ) : null}
    </Card>
  );
}

function AddBankAccount({
  companyId,
  first,
  onDone,
}: {
  companyId: string;
  first: boolean;
  onDone: (id?: string) => void;
}) {
  const queryClient = useQueryClient();
  const form = useSubmit();
  const [bank, setBank] = useState<BankKey>('fnb');
  async function submit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const data = new FormData(e.currentTarget);
    const last4 = String(data.get('number_last4') ?? '').trim();
    const r = await form.run(() =>
      sendJson<{ data: BankAccountView }>('POST', 'accounting/bank-accounts', {
        company_id: companyId,
        bank,
        name: String(data.get('name') ?? ''),
        number_last4: last4 || null,
      }),
    );
    if (r) {
      await queryClient.invalidateQueries({ queryKey: ['bank-accounts', companyId] });
      onDone(r.data.id);
    }
  }
  return (
    <Card title={first ? 'Add your business bank account' : 'Add another bank account'}>
      <p className="mb-4 text-sm text-text-muted">
        {first
          ? 'Bring in its statements and we’ll match them to your invoices and bills. It links to your books’ Bank account.'
          : 'It gets its own account in your books, next to your main bank.'}
      </p>
      <form onSubmit={(e) => void submit(e)} className="flex flex-col gap-4">
        <fieldset>
          <legend className="mb-2 text-sm font-semibold">Which bank?</legend>
          <div className="grid grid-cols-2 gap-2 sm:grid-cols-3 md:grid-cols-5">
            {(Object.keys(bankNames) as BankKey[]).map((k) => (
              <label
                key={k}
                className={`flex min-h-11 cursor-pointer items-center gap-2 rounded-md border px-3 text-sm ${bank === k ? 'border-brand bg-brand/5 font-semibold' : 'border-border hover:border-brand/50'}`}
              >
                <input
                  type="radio"
                  name="bank"
                  value={k}
                  checked={bank === k}
                  onChange={() => setBank(k)}
                  className="sr-only"
                />
                <BankMark bank={k} /> {bankNames[k]}
              </label>
            ))}
          </div>
        </fieldset>
        <div className="grid gap-3 sm:grid-cols-[1fr_10rem]">
          <label className="flex flex-col gap-1 text-sm">
            <span className="font-semibold">What you call it</span>
            <input
              name="name"
              required
              minLength={2}
              maxLength={80}
              defaultValue={first ? `${bankNames[bank]} Business` : ''}
              key={bank}
              className="min-h-11 rounded-md border border-border bg-surface px-3"
            />
            {form.fieldErrors.name ? (
              <span className="text-xs text-danger">{form.fieldErrors.name}</span>
            ) : null}
          </label>
          <label className="flex flex-col gap-1 text-sm">
            <span className="font-semibold">Last 4 digits</span>
            <input
              name="number_last4"
              inputMode="numeric"
              pattern="[0-9]{4}"
              maxLength={4}
              placeholder="Optional"
              className="min-h-11 rounded-md border border-border bg-surface px-3"
            />
          </label>
        </div>
        <p className="text-xs text-text-muted">
          We only keep the last 4 digits, so you can tell accounts apart. Never the full number.
        </p>
        <FormMessage message={form.message} />
        <div className="flex gap-2">
          <Button type="submit" loading={form.busy}>
            Add bank account
          </Button>
          {!first ? (
            <Button type="button" variant="secondary" onClick={() => onDone()}>
              Cancel
            </Button>
          ) : null}
        </div>
      </form>
    </Card>
  );
}

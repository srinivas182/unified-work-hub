import { useMemo, useState } from 'react';
import { Link, useNavigate } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import { AlertTriangle, Banknote, Check, ChevronRight, Landmark, PartyPopper } from 'lucide-react';
import { Button, EmptyState } from '../../components/ui';
import { useSubmit } from '../../lib/forms';
import { money, sendJson } from '../../lib/quotes';
import {
  bucketWords,
  dueWords,
  payTone,
  shortDate,
  today,
  useOwedBySupplier,
  useToPay,
  type BatchDetail,
  type Bucket,
  type PayRow,
  type PayState,
  type ToPay,
} from '../../lib/payables';
import { FormMessage } from '../auth/AuthLayout';

type View = 'to_pay' | 'suppliers' | 'paid';

/** The order the lists show in: what can be acted on first. */
const sections: { state: PayState; title: string; help: string }[] = [
  {
    state: 'ready',
    title: 'Ready to pay',
    help: 'Tick the ones to pay and make a bank batch. You’ll get one file to upload to your bank.',
  },
  {
    state: 'new',
    title: 'New',
    help: 'Confirmed invoices nobody has okayed for paying yet. Big ones go for approval first.',
  },
  {
    state: 'waiting',
    title: 'Waiting for approval',
    help: 'Someone who approves supplier payments has been asked. You’ll see them here once they answer.',
  },
  {
    state: 'in_batch',
    title: 'In a bank batch',
    help: 'Open the batch to download the bank file or mark it paid.',
  },
];

/** The "To pay" page (Sprint R3): what we owe suppliers, and getting it paid through the bank. */
export function ToPayPage() {
  const [companyId, setCompanyId] = useState<string>();
  const [view, setView] = useState<View>('to_pay');
  const data = useToPay(companyId, view === 'paid');
  const owed = useOwedBySupplier(companyId, view === 'suppliers');
  const page = data.data;
  const company = companyId ?? page?.company_id;

  if (data.isError) {
    return (
      <EmptyState
        title="You can’t see what’s owed to suppliers"
        message="Ask an admin to let you see what’s to pay."
        icon={Banknote}
      />
    );
  }

  return (
    <div className="flex flex-col gap-4">
      <header className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="flex items-center gap-2 text-2xl font-bold">
            <Banknote aria-hidden className="h-6 w-6 text-brand" /> To pay
          </h1>
          <p className="text-sm text-text-muted">
            Supplier invoices you’ve confirmed and still owe. The hub never moves money: you upload
            one file to your bank.
          </p>
        </div>
        {page && page.companies.length > 1 ? (
          <select
            aria-label="Company"
            value={company}
            onChange={(e) => setCompanyId(e.target.value)}
            className="min-h-10 rounded-md border border-border bg-surface px-2 text-sm"
          >
            {page.companies.map((c) => (
              <option key={c.id} value={c.id}>
                {c.name}
              </option>
            ))}
          </select>
        ) : null}
      </header>

      {!page ? (
        <p className="text-sm text-text-muted">Loading what’s to pay…</p>
      ) : (
        <>
          <Totals page={page} />
          <BatchList page={page} />
          <nav aria-label="Show" className="flex flex-wrap gap-1 border-b border-border">
            {(
              [
                ['to_pay', `To pay (${page.invoices.length})`],
                ['suppliers', 'What we owe each supplier'],
                ['paid', 'Paid lately'],
              ] as [View, string][]
            ).map(([key, label]) => (
              <button
                key={key}
                type="button"
                aria-current={view === key ? 'page' : undefined}
                onClick={() => setView(key)}
                className={`-mb-px border-b-2 px-3 py-2 text-sm font-semibold ${
                  view === key
                    ? 'border-brand text-text'
                    : 'border-transparent text-text-muted hover:text-text'
                }`}
              >
                {label}
              </button>
            ))}
          </nav>
          {view === 'to_pay' ? <ToPayList page={page} /> : null}
          {view === 'suppliers' ? (
            owed.data ? (
              <OwedTable owed={owed.data} />
            ) : (
              <p className="text-sm text-text-muted">Adding up what we owe…</p>
            )
          ) : null}
          {view === 'paid' ? <PaidList rows={page.paid} manage={page.can_manage} /> : null}
        </>
      )}
    </div>
  );
}

/** Totals at a glance: overdue, due this week, and everything we owe. */
function Totals({ page }: { page: ToPay }) {
  const t = page.totals;
  return (
    <section aria-label="Totals" className="grid gap-3 sm:grid-cols-3">
      <div
        className={`rounded-xl border p-4 shadow-sm ${t.overdue_minor > 0 ? 'border-red-200 bg-red-50' : 'border-border bg-surface'}`}
      >
        <p className="text-sm font-semibold text-text-muted">Overdue</p>
        <p
          className={`text-2xl font-bold tabular-nums ${t.overdue_minor > 0 ? 'text-danger' : ''}`}
        >
          {money(t.overdue_minor)}
        </p>
        <p className="text-xs text-text-muted">
          {t.overdue_count === 0
            ? 'Nothing late. Well done.'
            : `${t.overdue_count} ${t.overdue_count === 1 ? 'invoice' : 'invoices'} past the due date`}
        </p>
      </div>
      <div className="rounded-xl border border-border bg-surface p-4 shadow-sm">
        <p className="text-sm font-semibold text-text-muted">Due in the next 7 days</p>
        <p className="text-2xl font-bold tabular-nums">{money(t.due_week_minor)}</p>
        <p className="text-xs text-text-muted">
          {t.due_week_count} {t.due_week_count === 1 ? 'invoice' : 'invoices'}
        </p>
      </div>
      <div className="rounded-xl border border-border bg-surface p-4 shadow-sm">
        <p className="text-sm font-semibold text-text-muted">What we owe suppliers</p>
        <p className="text-2xl font-bold tabular-nums">{money(t.owed_minor)}</p>
        <p className="text-xs text-text-muted">{money(t.ready_minor)} of it is ready to pay</p>
      </div>
    </section>
  );
}

/** Bank batches that aren't paid yet, each one tap away. */
function BatchList({ page }: { page: ToPay }) {
  if (page.batches.length === 0) return null;
  return (
    <ul aria-label="Bank batches" className="flex flex-col gap-2">
      {page.batches.map((b) => (
        <li key={b.id}>
          <Link
            to={`/to-pay/batches/${b.id}`}
            className="flex flex-wrap items-center gap-3 rounded-xl border border-sky-200 bg-sky-50 px-4 py-3 text-sm hover:bg-background"
          >
            <Landmark aria-hidden className="h-5 w-5 text-brand" />
            <span className="min-w-0 flex-1">
              <span className="font-semibold">Bank batch {b.number}</span> · {b.invoice_count}{' '}
              {b.invoice_count === 1 ? 'invoice' : 'invoices'} · {money(b.total_minor)}
            </span>
            <span
              className={`rounded-full px-2 py-0.5 text-xs font-semibold ${payTone[b.status] ?? ''}`}
            >
              {b.status_words}
            </span>
            <span className="inline-flex items-center gap-1 font-semibold text-brand">
              {b.status === 'open' ? 'Download the bank file' : 'Mark it paid'}
              <ChevronRight aria-hidden className="h-4 w-4" />
            </span>
          </Link>
        </li>
      ))}
    </ul>
  );
}

/** The list, grouped by what happens next. */
function ToPayList({ page }: { page: ToPay }) {
  const queryClient = useQueryClient();
  const navigate = useNavigate();
  const act = useSubmit();
  const [done, setDone] = useState<string>();
  const readyRows = page.invoices.filter((r) => r.state === 'ready');
  const payable = (r: PayRow) => r.has_bank_details && !r.on_hold && !r.copy_of;
  const [unticked, setUnticked] = useState<Set<string>>(new Set());
  const picked = readyRows.filter((r) => payable(r) && !unticked.has(r.id));
  const pickedTotal = picked.reduce((n, r) => n + r.owed_minor, 0);

  const refresh = () => void queryClient.invalidateQueries({ queryKey: ['purchasing'] });

  async function markReady(ids: string[]) {
    setDone(undefined);
    const r = await act.run(() =>
      sendJson<{ data: { words: string; skipped: { why: string }[] } }>(
        'POST',
        'purchasing/to-pay/ready',
        { invoice_ids: ids },
      ),
    );
    if (r) {
      setDone(
        r.data.skipped.length > 0
          ? `${r.data.words} ${r.data.skipped[0]?.why ?? ''}`
          : r.data.words,
      );
      refresh();
    }
  }

  async function makeBatch() {
    const r = await act.run(() =>
      sendJson<{ data: BatchDetail }>('POST', 'purchasing/payment-batches', {
        company_id: page.company_id,
        invoice_ids: picked.map((p) => p.id),
      }),
    );
    if (r) {
      refresh();
      navigate(`/to-pay/batches/${r.data.id}`);
    }
  }

  if (page.invoices.length === 0) {
    return (
      <EmptyState
        title="Nothing to pay"
        message="When you confirm a supplier invoice, it shows here until it’s paid. Start by checking the invoices suppliers sent."
        icon={PartyPopper}
        action={
          <Link
            to="/purchases?tab=invoices"
            className="inline-flex min-h-11 items-center justify-center rounded-md bg-brand px-4 text-sm font-semibold text-brand-contrast"
          >
            Check supplier invoices
          </Link>
        }
      />
    );
  }

  return (
    <div className="flex flex-col gap-4">
      <FormMessage message={act.message} />
      {done ? (
        <p
          role="status"
          className="flex items-center gap-2 rounded-lg bg-emerald-50 px-3 py-2 text-sm text-emerald-800"
        >
          <Check aria-hidden className="h-4 w-4" /> {done}
        </p>
      ) : null}
      {!page.has_approval_rule && page.can_manage ? (
        <p className="text-xs text-text-muted">
          Anyone who pays suppliers can mark invoices ready. Want big payments okayed first?{' '}
          <Link to="/settings/approvals" className="font-semibold text-brand underline">
            Set a limit in Who approves what
          </Link>
          .
        </p>
      ) : null}
      {sections.map((s) => {
        const rows = page.invoices.filter((r) => r.state === s.state);
        if (rows.length === 0) return null;
        const isReady = s.state === 'ready';
        const newOnes = rows.filter((r) => r.state === 'new' && !r.copy_of);
        return (
          <section
            key={s.state}
            aria-labelledby={`sec-${s.state}`}
            className="flex flex-col gap-2 rounded-xl border border-border bg-surface p-4 shadow-sm"
          >
            <header className="flex flex-wrap items-start justify-between gap-2">
              <div>
                <h2 id={`sec-${s.state}`} className="font-semibold">
                  {s.title} <span className="font-normal text-text-muted">({rows.length})</span>
                </h2>
                <p className="text-xs text-text-muted">{s.help}</p>
              </div>
              {isReady && page.can_manage ? (
                <Button
                  type="button"
                  onClick={() => void makeBatch()}
                  loading={act.busy}
                  disabled={picked.length === 0}
                >
                  <Landmark aria-hidden className="h-4 w-4" /> Make a bank batch
                  {picked.length > 0 ? ` · ${money(pickedTotal)}` : ''}
                </Button>
              ) : null}
              {s.state === 'new' && page.can_manage && newOnes.length > 1 ? (
                <Button
                  type="button"
                  variant="secondary"
                  onClick={() => void markReady(newOnes.map((r) => r.id))}
                  loading={act.busy}
                >
                  Mark all {newOnes.length} ready to pay
                </Button>
              ) : null}
            </header>
            <ul className="divide-y divide-border">
              {rows.map((r) => (
                <PayLine
                  key={r.id}
                  row={r}
                  manage={page.can_manage}
                  busy={act.busy}
                  tick={
                    isReady && page.can_manage
                      ? {
                          checked: payable(r) && !unticked.has(r.id),
                          disabled: !payable(r),
                          toggle: () =>
                            setUnticked((u) => {
                              const next = new Set(u);
                              if (next.has(r.id)) next.delete(r.id);
                              else next.add(r.id);
                              return next;
                            }),
                        }
                      : undefined
                  }
                  onReady={() => void markReady([r.id])}
                  onChanged={refresh}
                />
              ))}
            </ul>
          </section>
        );
      })}
    </div>
  );
}

/** One invoice: who, how much, when it's due, and what's in the way. */
function PayLine({
  row: r,
  manage,
  busy,
  tick,
  onReady,
  onChanged,
}: {
  row: PayRow;
  manage: boolean;
  busy: boolean;
  tick?: { checked: boolean; disabled: boolean; toggle: () => void } | undefined;
  onReady: () => void;
  onChanged: () => void;
}) {
  const [paying, setPaying] = useState(false);
  const label = `${r.supplier.name} ${r.invoice_number ?? r.reference}`;
  return (
    <li className="flex flex-col gap-2 py-3">
      <div className="flex flex-wrap items-center gap-x-4 gap-y-1">
        {tick ? (
          <input
            type="checkbox"
            aria-label={`Pay ${label}`}
            checked={tick.checked}
            disabled={tick.disabled}
            onChange={tick.toggle}
            className="h-5 w-5 accent-brand"
          />
        ) : null}
        <span className="min-w-0 flex-1">
          <Link to={`/purchases/invoices/${r.id}`} className="block truncate font-semibold">
            {r.supplier.name}
            <span className="font-normal text-text-muted">
              {' '}
              · {r.invoice_number ?? r.reference}
            </span>
          </Link>
          <span
            className={`block text-sm ${r.overdue ? 'font-semibold text-danger' : 'text-text-muted'}`}
          >
            {dueWords(r)} · {r.due_date_given ? 'due' : 'due (30 days after the invoice)'}{' '}
            {shortDate(r.due_date)}
            {r.paid_minor > 0 ? ` · ${money(r.paid_minor)} already paid` : ''}
          </span>
        </span>
        <span className="flex flex-wrap items-center gap-1">
          {r.on_hold ? (
            <Flag words="On hold: new bank details to check" link={r.supplier.id} />
          ) : null}
          {!r.has_bank_details && !r.on_hold ? (
            <Flag words="No bank details yet" link={r.supplier.id} />
          ) : null}
          {r.copy_of ? <Flag words={`Copy of ${r.copy_of}`} link={null} /> : null}
          {r.needs_approval ? (
            <span className="rounded-full bg-amber-50 px-2 py-0.5 text-xs font-semibold text-amber-900">
              Needs approval
            </span>
          ) : null}
          <span
            className={`rounded-full px-2 py-0.5 text-xs font-semibold whitespace-nowrap ${payTone[r.state] ?? ''}`}
          >
            {r.state === 'in_batch' && r.batch ? `In batch ${r.batch.number}` : r.state_words}
          </span>
        </span>
        <span className="w-28 text-right font-semibold tabular-nums">{money(r.owed_minor)}</span>
      </div>
      {r.note ? <p className="text-sm text-amber-900">{r.note}</p> : null}
      {manage && (r.state === 'new' || r.state === 'ready') && !r.copy_of ? (
        <div className="flex flex-wrap items-center gap-2">
          {r.state === 'new' ? (
            <Button type="button" variant="secondary" onClick={onReady} loading={busy}>
              {r.needs_approval ? 'Send for approval' : 'Mark ready to pay'}
            </Button>
          ) : null}
          {!r.needs_approval && !r.on_hold ? (
            <Button type="button" variant="ghost" onClick={() => setPaying((p) => !p)}>
              Already paid it?
            </Button>
          ) : null}
        </div>
      ) : null}
      {r.state === 'in_batch' && r.batch ? (
        <Link to={`/to-pay/batches/${r.batch.id}`} className="text-sm font-semibold text-brand">
          Open batch {r.batch.number}
        </Link>
      ) : null}
      {paying ? <PaidByHand row={r} onDone={onChanged} /> : null}
    </li>
  );
}

function Flag({ words, link }: { words: string; link: string | null }) {
  const body = (
    <>
      <AlertTriangle aria-hidden className="h-3.5 w-3.5" /> {words}
    </>
  );
  const cls =
    'inline-flex items-center gap-1 rounded-full bg-red-50 px-2 py-0.5 text-xs font-semibold text-danger';
  return link ? (
    <Link to={`/purchases/suppliers/${link}`} className={cls} title="Open the supplier">
      {body}
    </Link>
  ) : (
    <span className={cls}>{body}</span>
  );
}

/** "I paid it myself": the day and the bank's reference. */
function PaidByHand({ row, onDone }: { row: PayRow; onDone: () => void }) {
  const [paidOn, setPaidOn] = useState(today());
  const [reference, setReference] = useState('');
  const save = useSubmit();
  async function submit() {
    const r = await save.run(() =>
      sendJson('POST', `purchasing/supplier-invoices/${row.id}/paid`, {
        paid_on: paidOn,
        reference: reference.trim() || null,
      }),
    );
    if (r) onDone();
  }
  return (
    <form
      noValidate
      onSubmit={(e) => {
        e.preventDefault();
        void submit();
      }}
      className="flex flex-wrap items-end gap-2 rounded-lg bg-background p-3"
    >
      <label className="flex flex-col gap-1 text-sm font-medium">
        Day the bank paid it
        <input
          type="date"
          name="paid_on"
          value={paidOn}
          max={today()}
          onChange={(e) => setPaidOn(e.target.value)}
          className="min-h-11 rounded-md border border-border bg-surface px-3 text-sm"
        />
      </label>
      <label className="flex flex-col gap-1 text-sm font-medium">
        Bank reference (if you have it)
        <input
          name="reference"
          value={reference}
          maxLength={60}
          onChange={(e) => setReference(e.target.value)}
          className="min-h-11 rounded-md border border-border bg-surface px-3 text-sm"
        />
      </label>
      <Button type="submit" loading={save.busy}>
        Mark paid · {money(row.owed_minor)}
      </Button>
      <p className="w-full text-xs text-text-muted">
        We’ll email {row.supplier.name} to say it’s paid.
      </p>
      <FormMessage message={save.message ?? Object.values(save.fieldErrors)[0]} />
    </form>
  );
}

/** What we owe each supplier, by how late it is. */
function OwedTable({ owed }: { owed: NonNullable<ReturnType<typeof useOwedBySupplier>['data']> }) {
  const buckets = useMemo(() => Object.keys(bucketWords) as Bucket[], []);
  if (owed.suppliers.length === 0) {
    return (
      <EmptyState
        title="We owe suppliers nothing"
        message="Confirmed supplier invoices that aren’t paid show here, by how late they are."
        icon={PartyPopper}
      />
    );
  }
  return (
    <div className="overflow-x-auto rounded-xl border border-border bg-surface shadow-sm">
      <table className="w-full text-sm">
        <caption className="sr-only">What we owe each supplier, by how late it is</caption>
        <thead className="bg-background text-left text-xs text-text-muted">
          <tr>
            <th scope="col" className="px-3 py-2">
              Supplier
            </th>
            {buckets.map((b) => (
              <th key={b} scope="col" className="px-3 py-2 text-right">
                {bucketWords[b]}
              </th>
            ))}
            <th scope="col" className="px-3 py-2 text-right">
              Total
            </th>
          </tr>
        </thead>
        <tbody className="divide-y divide-border">
          {owed.suppliers.map((s) => (
            <tr key={s.supplier_id ?? s.name}>
              <th scope="row" className="px-3 py-2 text-left font-semibold">
                {s.supplier_id ? (
                  <Link to={`/purchases/suppliers/${s.supplier_id}`}>{s.name}</Link>
                ) : (
                  s.name
                )}
                <span className="block text-xs font-normal text-text-muted">
                  {s.invoices} {s.invoices === 1 ? 'invoice' : 'invoices'}
                </span>
              </th>
              {buckets.map((b) => (
                <td
                  key={b}
                  className={`px-3 py-2 text-right tabular-nums ${b !== 'current' && s.buckets[b] > 0 ? 'font-semibold text-danger' : ''}`}
                >
                  {s.buckets[b] ? money(s.buckets[b]) : '–'}
                </td>
              ))}
              <td className="px-3 py-2 text-right font-semibold tabular-nums">
                {money(s.total_minor)}
              </td>
            </tr>
          ))}
        </tbody>
        <tfoot className="bg-background font-semibold">
          <tr>
            <th scope="row" className="px-3 py-2 text-left">
              Total
            </th>
            {buckets.map((b) => (
              <td key={b} className="px-3 py-2 text-right tabular-nums">
                {money(owed.buckets[b])}
              </td>
            ))}
            <td className="px-3 py-2 text-right tabular-nums">{money(owed.total_minor)}</td>
          </tr>
        </tfoot>
      </table>
    </div>
  );
}

/** Invoices paid in the last 90 days, with Undo for mistakes. */
function PaidList({ rows, manage }: { rows: PayRow[]; manage: boolean }) {
  const queryClient = useQueryClient();
  const undo = useSubmit();
  if (rows.length === 0) {
    return (
      <EmptyState
        title="Nothing paid lately"
        message="Invoices paid in the last 90 days show here."
        icon={Banknote}
      />
    );
  }
  return (
    <div className="flex flex-col gap-2">
      <FormMessage message={undo.message} />
      <ul className="divide-y divide-border overflow-hidden rounded-xl border border-border bg-surface shadow-sm">
        {rows.map((r) => (
          <li key={r.id} className="flex flex-wrap items-center gap-x-4 gap-y-1 px-4 py-3">
            <span className="min-w-0 flex-1">
              <span className="block truncate font-semibold">
                {r.supplier.name}
                <span className="font-normal text-text-muted">
                  {' '}
                  · {r.invoice_number ?? r.reference}
                </span>
              </span>
              <span className="block text-sm text-text-muted">Paid {shortDate(r.paid_on)}</span>
            </span>
            {manage ? (
              <Button
                type="button"
                variant="ghost"
                loading={undo.busy}
                onClick={() =>
                  void undo
                    .run(() => sendJson('POST', `purchasing/supplier-invoices/${r.id}/undo-paid`))
                    .then((ok) => {
                      if (ok) void queryClient.invalidateQueries({ queryKey: ['purchasing'] });
                    })
                }
              >
                Undo
              </Button>
            ) : null}
            <span className="w-28 text-right font-semibold tabular-nums">
              {money(r.total_minor)}
            </span>
          </li>
        ))}
      </ul>
    </div>
  );
}

import { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { X } from 'lucide-react';
import { Link } from 'react-router';
import {
  bucketLabels,
  kindLabels,
  longDate,
  type AgeingRow,
  type ContactAccount,
  type EntryKind,
  type Side,
} from '../../lib/accounting';
import { getJson } from '../../lib/jobs';
import { StatementActions } from './StatementActions';
import { money } from '../../lib/quotes';
import { useKeepTyping } from '../../lib/useKeepTyping';

/** One customer or supplier (Sprint 34A): what's open, and their account from the books. */
export function ContactPanel({
  companyId,
  side,
  row,
  asAt,
  canManage = false,
  onClose,
}: {
  companyId: string;
  side: Side;
  row: AgeingRow;
  asAt: string;
  canManage?: boolean;
  onClose: () => void;
}) {
  const keep = useKeepTyping(onClose); // a stray tap outside doesn't lose typing
  // The last three months by default.
  const [from, setFrom] = useState(() => {
    const d = new Date(`${asAt}T00:00:00Z`);
    d.setUTCMonth(d.getUTCMonth() - 2, 1);
    return d.toISOString().slice(0, 10);
  });
  const account = useQuery({
    queryKey: ['contact-account', side, row.contact_id, from, asAt],
    queryFn: async () =>
      (
        await getJson<{ data: ContactAccount }>(
          `accounting/ageing/${side}/${row.contact_id}?company_id=${companyId}&from=${from}&to=${asAt}`,
        )
      ).data,
    enabled: Boolean(row.contact_id),
  });
  const a = account.data;

  return (
    <>
      <div aria-hidden className="fixed inset-0 z-20 bg-black/20" onClick={keep.closeUnlessTyped} />
      <aside
        {...keep.watch}
        aria-label={row.name}
        className="fixed inset-y-0 right-0 z-30 flex w-full max-w-2xl flex-col gap-4 overflow-y-auto border-l border-border bg-surface p-5 shadow-xl"
      >
        <header className="flex items-start justify-between gap-3">
          <div>
            <p className="text-xs text-text-muted">
              {side === 'debtors' ? 'Customer' : 'Supplier'}
            </p>
            <h2 className="text-lg font-semibold">{row.name}</h2>
            <p className="text-xl font-semibold tabular-nums">
              {money(row.total_minor)}{' '}
              <span className="text-sm font-normal text-text-muted">
                {side === 'debtors' ? 'owed to you' : 'you owe'} on {longDate(asAt)}
              </span>
            </p>
          </div>
          <button
            type="button"
            onClick={onClose}
            aria-label="Close"
            className="rounded p-1 hover:bg-background"
          >
            <X className="h-5 w-5" />
          </button>
        </header>

        <section>
          <h3 className="mb-2 text-sm font-semibold">Still open</h3>
          <ul className="divide-y divide-border rounded-lg border border-border text-sm">
            {row.items.map((it) => (
              <li key={it.id} className="flex items-center justify-between gap-3 px-3 py-2">
                <div>
                  {it.link ? (
                    <Link to={it.link} className="font-semibold underline-offset-2 hover:underline">
                      {it.number}
                    </Link>
                  ) : (
                    <span className="font-semibold">{it.number}</span>
                  )}
                  <span className="block text-xs text-text-muted">
                    {longDate(it.date)} · due {longDate(it.due_on)} ·{' '}
                    {it.days > 0 ? `${it.days} days late` : bucketLabels.current.toLowerCase()}
                  </span>
                </div>
                <span className="text-right tabular-nums">
                  {money(it.owed_minor)}
                  {it.owed_minor !== it.total_minor ? (
                    <span className="block text-xs text-text-muted">
                      of {money(it.total_minor)}
                    </span>
                  ) : null}
                </span>
              </li>
            ))}
          </ul>
        </section>

        {side === 'debtors' ? (
          <StatementActions
            companyId={companyId}
            row={row}
            from={from}
            to={asAt}
            canManage={canManage}
          />
        ) : null}

        {row.contact_id ? (
          <section>
            <div className="mb-2 flex flex-wrap items-center justify-between gap-2">
              <h3 className="text-sm font-semibold">Account from the books</h3>
              <label className="flex items-center gap-2 text-xs">
                From
                <input
                  type="date"
                  value={from}
                  onChange={(e) => e.target.value && setFrom(e.target.value)}
                  className="min-h-9 rounded-md border border-border bg-surface px-2"
                />
                to {longDate(asAt)}
              </label>
            </div>
            {a ? (
              <table className="w-full text-sm">
                <thead className="text-left text-xs text-text-muted">
                  <tr>
                    <th className="py-1">Date</th>
                    <th>What</th>
                    <th className="whitespace-nowrap pl-3 text-right">
                      {side === 'debtors' ? 'Charged' : 'Paid'}
                    </th>
                    <th className="whitespace-nowrap pl-3 text-right">
                      {side === 'debtors' ? 'Paid' : 'Charged'}
                    </th>
                    <th className="whitespace-nowrap pl-3 text-right">Balance</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-border">
                  <tr className="text-text-muted">
                    <td className="whitespace-nowrap py-1.5 pr-3">{longDate(a.from)}</td>
                    <td>Brought forward</td>
                    <td />
                    <td />
                    <td className="whitespace-nowrap pl-3 text-right tabular-nums">
                      {money(a.opening_minor)}
                    </td>
                  </tr>
                  {a.lines.map((l, i) => (
                    <tr key={i}>
                      <td className="whitespace-nowrap py-1.5 pr-3 align-top">
                        {longDate(l.date)}
                      </td>
                      <td>
                        {l.memo}
                        <span className="block text-xs text-text-muted">
                          {kindLabels[l.kind as EntryKind] ?? l.kind} · {l.number}
                        </span>
                      </td>
                      <td className="whitespace-nowrap pl-3 text-right tabular-nums">
                        {l.debit_minor ? money(l.debit_minor) : ''}
                      </td>
                      <td className="whitespace-nowrap pl-3 text-right tabular-nums">
                        {l.credit_minor ? money(l.credit_minor) : ''}
                      </td>
                      <td className="whitespace-nowrap pl-3 text-right tabular-nums">
                        {money(l.balance_minor)}
                      </td>
                    </tr>
                  ))}
                  <tr className="font-semibold">
                    <td className="py-1.5" colSpan={4}>
                      Balance on {longDate(a.to)}
                    </td>
                    <td className="whitespace-nowrap pl-3 text-right tabular-nums">
                      {money(a.closing_minor)}
                    </td>
                  </tr>
                </tbody>
              </table>
            ) : (
              <p className="text-sm text-text-muted">Opening the account…</p>
            )}
          </section>
        ) : null}
      </aside>
    </>
  );
}

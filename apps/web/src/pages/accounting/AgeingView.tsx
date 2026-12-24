import { useState } from 'react';
import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { CheckCircle2, CircleAlert, Download } from 'lucide-react';
import { EmptyState } from '../../components/ui';
import {
  bucketLabels,
  buckets,
  type AgeingReport,
  type AgeingRow,
  type Bucket,
  type Side,
} from '../../lib/accounting';
import { getJson } from '../../lib/jobs';
import { apiOrigin } from '../../lib/api';
import { money } from '../../lib/quotes';
import { ContactPanel } from './ContactPanel';
import { StatementsBar } from './StatementsBar';

const tone: Record<Bucket, string> = {
  current: 'text-text',
  days_1_30: 'text-text',
  days_31_60: 'text-amber-800',
  days_61_90: 'text-orange-800',
  days_90_plus: 'text-red-800',
};

/** Fetches the CSV and saves it; the address is built from checked values only. */
async function downloadCsv(side: Side, companyId: string, asAt: string, basis: 'due' | 'invoice') {
  const params = new URLSearchParams({
    company_id: companyId,
    as_at: /^\d{4}-\d{2}-\d{2}$/.test(asAt) ? asAt : new Date().toISOString().slice(0, 10),
    basis,
    format: 'csv',
  });
  const response = await fetch(
    `${apiOrigin}/api/v1/accounting/ageing/${side}?${params.toString()}`,
    {
      credentials: 'include',
    },
  );
  if (!response.ok) return;
  const url = URL.createObjectURL(await response.blob());
  const link = document.createElement('a');
  link.href = url;
  link.download = `${side === 'debtors' ? 'customers' : 'suppliers'}-ageing.csv`;
  link.click();
  URL.revokeObjectURL(url);
}

/**
 * Customers or suppliers (Sprint 34A): who owes what (or what we owe), how
 * late, and a check that it agrees with Debtors or Creditors in the books.
 */
export function AgeingView({
  companyId,
  side,
  canManage = false,
}: {
  companyId: string;
  side: Side;
  canManage?: boolean;
}) {
  const [asAt, setAsAt] = useState(() => new Date().toISOString().slice(0, 10));
  const [basis, setBasis] = useState<'due' | 'invoice'>('due');
  const [open, setOpen] = useState<AgeingRow | null>(null);
  const report = useQuery({
    queryKey: ['ageing', side, companyId, asAt, basis],
    queryFn: async () =>
      (
        await getJson<{ data: AgeingReport }>(
          `accounting/ageing/${side}?company_id=${companyId}&as_at=${asAt}&basis=${basis}`,
        )
      ).data,
    placeholderData: keepPreviousData,
  });
  const r = report.data;
  const who = side === 'debtors' ? 'customers' : 'suppliers';
  const control = side === 'debtors' ? 'Debtors' : 'Creditors';

  return (
    <div className="flex flex-col gap-4">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div className="flex flex-wrap items-end gap-3 text-sm">
          <label className="flex flex-col gap-1">
            <span className="text-xs text-text-muted">As at</span>
            <input
              type="date"
              value={asAt}
              onChange={(e) => e.target.value && setAsAt(e.target.value)}
              className="min-h-10 rounded-md border border-border bg-surface px-2"
            />
          </label>
          <div
            role="radiogroup"
            aria-label="Count days from"
            className="flex rounded-md border border-border p-0.5"
          >
            {(
              [
                ['due', 'From the due date'],
                ['invoice', 'From the invoice date'],
              ] as const
            ).map(([k, label]) => (
              <button
                key={k}
                type="button"
                role="radio"
                aria-checked={basis === k}
                onClick={() => setBasis(k)}
                className={`min-h-9 rounded px-3 ${basis === k ? 'bg-brand text-white' : 'hover:bg-background'}`}
              >
                {label}
              </button>
            ))}
          </div>
        </div>
        <button
          type="button"
          onClick={() => void downloadCsv(side, companyId, asAt, basis)}
          className="inline-flex min-h-10 items-center gap-1 text-sm underline"
        >
          <Download aria-hidden className="h-4 w-4" /> Download for Excel
        </button>
      </div>

      {side === 'debtors' ? (
        <StatementsBar companyId={companyId} asAt={asAt} canManage={canManage} />
      ) : null}

      {r ? (
        <>
          <div className="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-6">
            {buckets.map((b) => (
              <div key={b} className="rounded-lg border border-border bg-surface p-3">
                <p className="text-xs text-text-muted">{bucketLabels[b]}</p>
                <p
                  className={`whitespace-nowrap text-lg font-semibold tabular-nums ${r.buckets[b] !== 0 ? tone[b] : 'text-text-muted'}`}
                >
                  {money(r.buckets[b])}
                </p>
              </div>
            ))}
            <div className="rounded-lg border border-brand/40 bg-brand/5 p-3">
              <p className="text-xs text-text-muted">
                {side === 'debtors' ? 'Owed to you' : 'You owe'}
              </p>
              <p className="whitespace-nowrap text-lg font-semibold tabular-nums">
                {money(r.total_minor)}
              </p>
            </div>
          </div>

          <div
            role="status"
            className={`flex flex-col gap-1 rounded-md px-3 py-2 text-sm ${r.difference_minor === 0 ? 'bg-emerald-50 text-emerald-900' : 'bg-amber-50 text-amber-900'}`}
          >
            <p className="flex items-center gap-2 font-semibold">
              {r.difference_minor === 0 ? (
                <CheckCircle2 aria-hidden className="h-4 w-4" />
              ) : (
                <CircleAlert aria-hidden className="h-4 w-4" />
              )}
              {r.difference_minor === 0
                ? `Agrees with ${control} in the books: ${money(r.ledger_minor)}`
                : `${money(Math.abs(r.difference_minor))} apart from ${control} in the books (${money(r.ledger_minor)}). Tell support; something didn’t post.`}
            </p>
            {r.other_postings.length > 0 ? (
              <ul className="pl-6 text-xs">
                <li>
                  {money(r.total_minor)} from the {who} below
                </li>
                {r.other_postings.map((o) => (
                  <li key={o.kind}>
                    {o.amount_minor >= 0 ? '+ ' : '− '}
                    {money(Math.abs(o.amount_minor))}{' '}
                    {o.label.charAt(0).toLowerCase() + o.label.slice(1)}
                  </li>
                ))}
              </ul>
            ) : null}
          </div>

          {r.rows.length === 0 ? (
            <EmptyState
              title={side === 'debtors' ? 'Nobody owes you anything' : 'You don’t owe any supplier'}
              message={`On ${r.as_at}, every ${side === 'debtors' ? 'invoice is paid' : 'supplier invoice is paid'}.`}
            />
          ) : (
            <div className="overflow-x-auto rounded-lg border border-border bg-surface">
              <table className="w-full text-sm">
                <thead className="text-left text-xs text-text-muted">
                  <tr>
                    <th className="px-3 py-2">{side === 'debtors' ? 'Customer' : 'Supplier'}</th>
                    {buckets.map((b) => (
                      <th key={b} className="whitespace-nowrap px-3 text-right">
                        {bucketLabels[b]}
                      </th>
                    ))}
                    <th className="px-3 text-right">Total</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-border">
                  {r.rows.map((row) => (
                    <tr key={row.contact_id ?? row.name} className="hover:bg-background">
                      <td className="px-3 py-2">
                        <button
                          type="button"
                          className="text-left font-semibold underline-offset-2 hover:underline"
                          onClick={() => setOpen(row)}
                        >
                          {row.name}
                        </button>
                        <span className="block text-xs text-text-muted">
                          {row.items.length} item{row.items.length === 1 ? '' : 's'}
                          {row.oldest_days > 0 ? ` · oldest ${row.oldest_days} days late` : ''}
                        </span>
                      </td>
                      {buckets.map((b) => (
                        <td
                          key={b}
                          className={`whitespace-nowrap px-3 text-right tabular-nums ${row.buckets[b] !== 0 ? tone[b] : 'text-text-muted'}`}
                        >
                          {row.buckets[b] !== 0 ? money(row.buckets[b]) : '–'}
                        </td>
                      ))}
                      <td className="whitespace-nowrap px-3 text-right font-semibold tabular-nums">
                        {money(row.total_minor)}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </>
      ) : (
        <p className="text-sm text-text-muted">Adding it up…</p>
      )}

      {open ? (
        <ContactPanel
          companyId={companyId}
          side={side}
          row={open}
          asAt={asAt}
          canManage={canManage}
          onClose={() => setOpen(null)}
        />
      ) : null}
    </div>
  );
}

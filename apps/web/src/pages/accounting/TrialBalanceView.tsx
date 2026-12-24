import { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { CheckCircle2, X } from 'lucide-react';
import { Card } from '../../components/ui';
import {
  kindLabels,
  longDate,
  typeLabels,
  useTrialBalance,
  type AccountLedger,
  type AccountType,
} from '../../lib/accounting';
import { getJson } from '../../lib/jobs';
import { money } from '../../lib/quotes';

const order: AccountType[] = ['asset', 'liability', 'equity', 'income', 'expense'];

/** The trial balance at a date (Sprint 32B). Click an account to see what went through it. */
export function TrialBalanceView({ companyId }: { companyId: string }) {
  const [asAt, setAsAt] = useState(() => new Date().toISOString().slice(0, 10));
  const [account, setAccount] = useState<string | null>(null);
  const tb = useTrialBalance(companyId, asAt);
  const t = tb.data;
  return (
    <div className="flex flex-col gap-4">
      <div className="flex flex-wrap items-center gap-3 text-sm">
        <label className="flex items-center gap-2">
          As at
          <input
            type="date"
            value={asAt}
            onChange={(e) => setAsAt(e.target.value)}
            className="min-h-10 rounded-md border border-border bg-surface px-2"
          />
        </label>
        {t ? (
          t.balanced ? (
            <span className="inline-flex items-center gap-1 rounded-full bg-green-50 px-3 py-1 text-success">
              <CheckCircle2 aria-hidden className="h-4 w-4" /> Balances: {money(t.debit_minor)} each
              side
            </span>
          ) : (
            <span className="rounded-full bg-red-50 px-3 py-1 text-danger">
              Out by {money(Math.abs(t.debit_minor - t.credit_minor))}
            </span>
          )
        ) : null}
        {t ? (
          <span className="text-text-muted">Income and costs from {longDate(t.year_from)}</span>
        ) : null}
      </div>
      <Card>
        <table className="w-full text-sm">
          <thead className="text-left text-xs text-text-muted">
            <tr>
              <th className="py-2">Account</th>
              <th className="whitespace-nowrap pl-3 text-right">Debit</th>
              <th className="whitespace-nowrap pl-3 text-right">Credit</th>
            </tr>
          </thead>
          {order.map((type) => {
            const rows = (t?.rows ?? []).filter((r) => r.type === type);
            if (rows.length === 0) return null;
            return (
              <tbody key={type} className="divide-y divide-border">
                <tr>
                  <th
                    colSpan={3}
                    className="pt-4 text-left text-xs uppercase tracking-wide text-text-muted"
                  >
                    {typeLabels[type]}
                  </th>
                </tr>
                {rows.map((r) => (
                  <tr key={r.account_id} className="hover:bg-background">
                    <td className="py-1.5">
                      <button
                        type="button"
                        className="text-left hover:underline"
                        onClick={() => setAccount(r.account_id)}
                      >
                        <span className="mr-2 font-mono text-text-muted">{r.code}</span>
                        {r.name}
                      </button>
                    </td>
                    <td className="whitespace-nowrap pl-3 text-right tabular-nums">
                      {r.debit_minor ? money(r.debit_minor) : ''}
                    </td>
                    <td className="whitespace-nowrap pl-3 text-right tabular-nums">
                      {r.credit_minor ? money(r.credit_minor) : ''}
                    </td>
                  </tr>
                ))}
              </tbody>
            );
          })}
          {t ? (
            <tfoot>
              <tr className="border-t-2 border-text font-semibold">
                <td className="py-2">Total</td>
                <td className="whitespace-nowrap pl-3 text-right tabular-nums">
                  {money(t.debit_minor)}
                </td>
                <td className="whitespace-nowrap pl-3 text-right tabular-nums">
                  {money(t.credit_minor)}
                </td>
              </tr>
            </tfoot>
          ) : null}
        </table>
        {t && t.rows.length === 0 ? (
          <p className="py-4 text-center text-sm text-text-muted">Nothing in the books yet.</p>
        ) : null}
      </Card>
      {account ? (
        <AccountLedgerPanel id={account} to={asAt} onClose={() => setAccount(null)} />
      ) : null}
    </div>
  );
}

function AccountLedgerPanel({ id, to, onClose }: { id: string; to: string; onClose: () => void }) {
  const ledger = useQuery({
    queryKey: ['accounting-ledger', id, to],
    queryFn: async () =>
      (await getJson<{ data: AccountLedger }>(`accounting/accounts/${id}/ledger?to=${to}`)).data,
  });
  const l = ledger.data;
  return (
    <>
      <div aria-hidden className="fixed inset-0 z-20 bg-black/20" onClick={onClose} />
      <aside
        aria-label="Account"
        className="fixed inset-y-0 right-0 z-30 flex w-full max-w-2xl flex-col gap-3 overflow-y-auto border-l border-border bg-surface p-5 shadow-xl"
      >
        <div className="flex items-start justify-between">
          <div>
            <h2 className="text-lg font-semibold">
              {l ? `${l.account.code} ${l.account.name}` : 'Loading…'}
            </h2>
            {l ? (
              <p className="text-sm text-text-muted">
                {longDate(l.from)} to {longDate(l.to)}
              </p>
            ) : null}
          </div>
          <button
            type="button"
            aria-label="Close"
            onClick={onClose}
            className="rounded p-1.5 hover:bg-background"
          >
            <X aria-hidden className="h-5 w-5" />
          </button>
        </div>
        {l ? (
          <table className="w-full text-sm">
            <thead className="text-left text-xs text-text-muted">
              <tr>
                <th className="py-1">Date</th>
                <th>What</th>
                <th className="whitespace-nowrap pl-3 text-right">Debit</th>
                <th className="whitespace-nowrap pl-3 text-right">Credit</th>
                <th className="whitespace-nowrap pl-3 text-right">Balance</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-border">
              <tr className="text-text-muted">
                <td className="py-1.5" colSpan={4}>
                  Brought forward
                </td>
                <td className="whitespace-nowrap pl-3 text-right tabular-nums">
                  {money(l.opening_minor)}
                </td>
              </tr>
              {l.lines.map((x, i) => (
                <tr key={i}>
                  <td className="py-1.5 whitespace-nowrap">{longDate(x.date)}</td>
                  <td>
                    {x.memo}
                    <span className="block text-xs text-text-muted">
                      {x.number} · {kindLabels[x.kind]}
                    </span>
                  </td>
                  <td className="whitespace-nowrap pl-3 text-right tabular-nums">
                    {x.debit_minor ? money(x.debit_minor) : ''}
                  </td>
                  <td className="whitespace-nowrap pl-3 text-right tabular-nums">
                    {x.credit_minor ? money(x.credit_minor) : ''}
                  </td>
                  <td className="whitespace-nowrap pl-3 text-right tabular-nums">
                    {money(x.balance_minor)}
                  </td>
                </tr>
              ))}
              <tr className="font-semibold">
                <td className="py-1.5" colSpan={4}>
                  Balance
                </td>
                <td className="whitespace-nowrap pl-3 text-right tabular-nums">
                  {money(l.closing_minor)}
                </td>
              </tr>
            </tbody>
          </table>
        ) : null}
      </aside>
    </>
  );
}

import { useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { CheckCircle2, Plus, Trash2 } from 'lucide-react';
import { Button, Card } from '../../components/ui';
import { useAccounts, type EntryDetail } from '../../lib/accounting';
import { toMinor } from '../../lib/approvals';
import { useSubmit } from '../../lib/forms';
import { money, sendJson } from '../../lib/quotes';
import { FormMessage } from '../auth/AuthLayout';
import { AccountPicker } from './AccountPicker';

interface Row {
  account_id: string;
  debit: string;
  credit: string;
  description: string;
}

const blank = (): Row => ({ account_id: '', debit: '', credit: '', description: '' });
const field = 'min-h-10 rounded-md border border-border bg-surface px-2';

/**
 * Post a journal by hand (Sprint 32B). The totals check themselves as you
 * type; Post only lights up once debits equal credits.
 */
export function JournalForm({
  companyId,
  onDone,
}: {
  companyId: string;
  onDone: (id: string | null) => void;
}) {
  const queryClient = useQueryClient();
  const accounts = useAccounts(companyId);
  const form = useSubmit();
  const [date, setDate] = useState(() => new Date().toISOString().slice(0, 10));
  const [memo, setMemo] = useState('');
  const [rows, setRows] = useState<Row[]>([blank(), blank()]);
  const debit = rows.reduce((s, r) => s + (toMinor(r.debit) ?? 0), 0);
  const credit = rows.reduce((s, r) => s + (toMinor(r.credit) ?? 0), 0);
  const diff = debit - credit;
  const filled = rows.filter(
    (r) => r.account_id && ((toMinor(r.debit) ?? 0) > 0 || (toMinor(r.credit) ?? 0) > 0),
  );
  const ready = diff === 0 && debit > 0 && filled.length >= 2 && memo.trim().length >= 3;
  const set = (i: number, patch: Partial<Row>) =>
    setRows(rows.map((r, j) => (j === i ? { ...r, ...patch } : r)));

  async function post() {
    const r = await form.run(() =>
      sendJson<{ data: EntryDetail }>('POST', 'accounting/journals', {
        company_id: companyId,
        date,
        memo,
        lines: filled.map((l) => ({
          account_id: l.account_id,
          debit_minor: toMinor(l.debit) ?? 0,
          credit_minor: toMinor(l.credit) ?? 0,
          description: l.description || null,
        })),
      }),
    );
    if (r) {
      await queryClient.invalidateQueries({ queryKey: ['accounting-journals', companyId] });
      void queryClient.invalidateQueries({ queryKey: ['accounting-tb', companyId] });
      onDone(r.data.id);
    }
  }

  return (
    <Card title="New journal">
      <div className="flex flex-col gap-3 text-sm">
        <div className="flex flex-wrap gap-2">
          <input
            type="date"
            aria-label="Date"
            value={date}
            onChange={(e) => setDate(e.target.value)}
            className={field}
          />
          <input
            aria-label="What it’s for"
            value={memo}
            onChange={(e) => setMemo(e.target.value)}
            placeholder="What it’s for, like: Depreciation for November"
            className={`flex-1 ${field}`}
          />
        </div>
        <div className="grid grid-cols-[1fr_8rem_8rem_2.5rem] gap-2 text-xs text-text-muted">
          <span>Account</span>
          <span className="text-right">Debit</span>
          <span className="text-right">Credit</span>
          <span />
        </div>
        {rows.map((r, i) => (
          <div key={i} className="grid grid-cols-[1fr_8rem_8rem_2.5rem] items-start gap-2">
            <div className="flex flex-col gap-1">
              <AccountPicker
                accounts={accounts.data ?? []}
                value={r.account_id}
                onChange={(id) => set(i, { account_id: id })}
                label={`Account on line ${i + 1}`}
              />
              <input
                aria-label={`Note on line ${i + 1}`}
                value={r.description}
                onChange={(e) => set(i, { description: e.target.value })}
                placeholder="Note (optional)"
                className={`text-xs ${field} min-h-8`}
              />
            </div>
            <input
              aria-label={`Debit on line ${i + 1}`}
              inputMode="decimal"
              value={r.debit}
              onChange={(e) =>
                set(i, { debit: e.target.value, credit: e.target.value ? '' : r.credit })
              }
              className={`text-right tabular-nums ${field}`}
            />
            <input
              aria-label={`Credit on line ${i + 1}`}
              inputMode="decimal"
              value={r.credit}
              onChange={(e) =>
                set(i, { credit: e.target.value, debit: e.target.value ? '' : r.debit })
              }
              className={`text-right tabular-nums ${field}`}
            />
            <button
              type="button"
              aria-label={`Remove line ${i + 1}`}
              disabled={rows.length <= 2}
              onClick={() => setRows(rows.filter((_, j) => j !== i))}
              className="rounded p-2 hover:bg-background disabled:opacity-30"
            >
              <Trash2 aria-hidden className="h-4 w-4" />
            </button>
          </div>
        ))}
        <div className="grid grid-cols-[1fr_8rem_8rem_2.5rem] items-center gap-2 border-t border-border pt-2">
          <Button
            variant="ghost"
            className="justify-self-start"
            onClick={() => setRows([...rows, blank()])}
          >
            <Plus aria-hidden className="h-4 w-4" /> Add a line
          </Button>
          <span className="text-right font-semibold tabular-nums">{money(debit)}</span>
          <span className="text-right font-semibold tabular-nums">{money(credit)}</span>
          <span />
        </div>
        <p
          role="status"
          className={`rounded-md px-3 py-2 ${diff === 0 && debit > 0 ? 'bg-green-50 text-success' : 'bg-amber-50'}`}
        >
          {diff === 0 && debit > 0 ? (
            <>
              <CheckCircle2 aria-hidden className="mr-1 inline h-4 w-4" /> Balanced. Debits equal
              credits.
            </>
          ) : debit === 0 && credit === 0 ? (
            'Add amounts: every journal needs debits and credits that add up to the same.'
          ) : (
            `Out by ${money(Math.abs(diff))}: ${diff > 0 ? 'debits are more' : 'credits are more'}.`
          )}
        </p>
        <FormMessage message={form.message} />
        <div className="flex gap-2">
          <Button onClick={() => void post()} loading={form.busy} disabled={!ready}>
            Save to the books
          </Button>
          <Button variant="ghost" onClick={() => onDone(null)}>
            Cancel
          </Button>
        </div>
      </div>
    </Card>
  );
}

import { useMemo, useState } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Button, Card } from '../../components/ui';
import {
  longDate,
  typeLabels,
  useAccounts,
  type Account,
  type AccountType,
  type Books,
  type EntryDetail,
} from '../../lib/accounting';
import { toMinor } from '../../lib/approvals';
import { useSubmit } from '../../lib/forms';
import { getJson } from '../../lib/jobs';
import { money, sendJson } from '../../lib/quotes';
import { FormMessage } from '../auth/AuthLayout';

const sheet: AccountType[] = ['asset', 'liability', 'equity'];
const skip = ['opening_balance', 'retained_earnings', 'vat_control'];

/**
 * Opening balances (Sprint 32B): type what each account held the day before
 * the books started here, as owners say it (money in the bank, money owed to
 * you, money you owe). The difference goes to Opening balances for you.
 */
export function OpeningBalances({
  companyId,
  books,
  canPost,
}: {
  companyId: string;
  books: Books;
  canPost: boolean;
}) {
  const queryClient = useQueryClient();
  const form = useSubmit();
  const accounts = useAccounts(companyId);
  const current = useQuery({
    queryKey: ['accounting-opening', companyId],
    queryFn: async () =>
      (
        await getJson<{ data: EntryDetail | null }>(
          `accounting/opening-balances?company_id=${companyId}`,
        )
      ).data,
  });
  const list = (accounts.data ?? []).filter(
    (a) => sheet.includes(a.type) && !skip.includes(a.system_key ?? ''),
  );
  const initial = useMemo(() => {
    const out: Record<string, string> = {};
    for (const l of current.data?.lines ?? []) {
      const a = accounts.data?.find((x) => x.id === l.account_id);
      if (!a) continue;
      const signed = l.debit_minor - l.credit_minor;
      const natural = a.type === 'asset' ? signed : -signed;
      out[l.account_id] = money(natural).replace('R ', '');
    }
    return out;
  }, [current.data, accounts.data]);
  const [typed, setTyped] = useState<Record<string, string> | null>(null);
  const values = typed ?? initial;
  const day = new Date(`${books.starts_on}T00:00:00Z`);
  day.setUTCDate(day.getUTCDate() - 1);
  const asAt = day.toISOString().slice(0, 10);
  const signed = (a: Account) => {
    const v = toMinor(values[a.id] ?? '') ?? 0;
    const neg = (values[a.id] ?? '').trim().startsWith('-');
    const n = neg ? -v : v;
    return a.type === 'asset' ? n : -n;
  };
  const diff = list.reduce((s, a) => s + signed(a), 0);

  async function save() {
    const r = await form.run(() =>
      sendJson('PUT', 'accounting/opening-balances', {
        company_id: companyId,
        balances: list
          .map((a) => ({ account_id: a.id, amount_minor: signed(a) }))
          .filter((b) => b.amount_minor !== 0),
      }),
    );
    if (r) {
      setTyped(null);
      await queryClient.invalidateQueries({ queryKey: ['accounting-opening', companyId] });
      void queryClient.invalidateQueries({ queryKey: ['accounting-tb', companyId] });
      void queryClient.invalidateQueries({ queryKey: ['accounting-journals', companyId] });
    }
  }

  return (
    <Card title={`Balances on ${longDate(asAt)}`}>
      <div className="flex flex-col gap-3 text-sm">
        <p className="text-text-muted">
          What each account held the day before the books started here. Type amounts as you’d say
          them: what’s in the bank, what clients owe you, what you owe. Your last balance sheet or
          your accountant has them.
        </p>
        {sheet.map((t) => (
          <section key={t} className="flex flex-col gap-1">
            <h3 className="font-semibold">{typeLabels[t]}</h3>
            {list
              .filter((a) => a.type === t)
              .map((a) => (
                <label key={a.id} className="flex items-center gap-3">
                  <span className="w-14 font-mono text-text-muted">{a.code}</span>
                  <span className="flex-1">{a.name}</span>
                  <input
                    aria-label={a.name}
                    inputMode="decimal"
                    disabled={!canPost}
                    value={values[a.id] ?? ''}
                    onChange={(e) => setTyped({ ...values, [a.id]: e.target.value })}
                    placeholder="0.00"
                    className="min-h-9 w-36 rounded-md border border-border bg-surface px-2 text-right tabular-nums"
                  />
                </label>
              ))}
          </section>
        ))}
        <p role="status" className="rounded-md bg-background px-3 py-2">
          {diff === 0
            ? 'They add up.'
            : `The difference, ${money(Math.abs(diff))}, goes to Opening balances so the books add up. Your accountant moves it to the right place.`}
        </p>
        <FormMessage message={form.message} />
        {canPost ? (
          <div>
            <Button onClick={() => void save()} loading={form.busy} disabled={typed === null}>
              Save opening balances
            </Button>
          </div>
        ) : null}
      </div>
    </Card>
  );
}

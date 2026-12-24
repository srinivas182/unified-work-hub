import { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { AlertTriangle, CheckCircle2, Lock } from 'lucide-react';
import { Card } from '../../components/ui';
import { longDate, type GroupBooks } from '../../lib/accounting';
import { getJson } from '../../lib/jobs';
import { money } from '../../lib/quotes';

/**
 * The group's books side by side (Sprint 32D): each company's position, and
 * whether what companies owe each other agrees, ready for consolidation.
 */
export function GroupBooksView({ onOpen }: { onOpen: (companyId: string) => void }) {
  const [asAt, setAsAt] = useState(() => new Date().toISOString().slice(0, 10));
  const group = useQuery({
    queryKey: ['accounting-group', asAt],
    queryFn: async () =>
      (await getJson<{ data: GroupBooks }>(`accounting/group?as_at=${asAt}`)).data,
  });
  const g = group.data;
  const withBooks = (g?.companies ?? []).filter((c) => c.books);
  const total = (
    k: 'assets_minor' | 'liabilities_minor' | 'income_minor' | 'costs_minor' | 'profit_minor',
  ) => withBooks.reduce((s, c) => s + (c[k] ?? 0), 0);
  return (
    <div className="flex flex-col gap-4">
      <label className="flex items-center gap-2 text-sm">
        As at
        <input
          type="date"
          value={asAt}
          onChange={(e) => setAsAt(e.target.value)}
          className="min-h-10 rounded-md border border-border bg-surface px-2"
        />
      </label>
      {g && (g.between.owed_to !== 0 || g.between.owed_by !== 0) ? (
        g.between.difference === 0 ? (
          <p
            role="status"
            className="flex items-center gap-2 rounded-md bg-green-50 px-3 py-2 text-sm text-success"
          >
            <CheckCircle2 aria-hidden className="h-4 w-4" /> Loans between companies agree:{' '}
            {money(g.between.owed_to)} each way. They’ll cancel out when the group’s numbers are
            added up.
          </p>
        ) : (
          <p
            role="status"
            className="flex items-start gap-2 rounded-md bg-amber-50 px-3 py-2 text-sm"
          >
            <AlertTriangle aria-hidden className="mt-0.5 h-4 w-4 shrink-0 text-warning" />
            <span>
              Loans between companies don’t agree: companies are owed {money(g.between.owed_to)} but
              record owing {money(g.between.owed_by)}, {money(Math.abs(g.between.difference))}{' '}
              apart. Check that both sides of each loan are in the books.
            </span>
          </p>
        )
      ) : null}
      <Card>
        <div className="overflow-x-auto">
          <table className="w-full text-sm">
            <thead className="text-left text-xs text-text-muted">
              <tr>
                <th className="py-2">Company</th>
                <th className="whitespace-nowrap pl-3 text-right">What it owns</th>
                <th className="whitespace-nowrap pl-3 text-right">What it owes</th>
                <th className="whitespace-nowrap pl-3 text-right">Income this year</th>
                <th className="whitespace-nowrap pl-3 text-right">Costs this year</th>
                <th className="whitespace-nowrap pl-3 text-right">Profit</th>
                <th className="whitespace-nowrap pl-3">Closed up to</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-border">
              {(g?.companies ?? []).map((c) =>
                c.books ? (
                  <tr key={c.company_id} className="hover:bg-background">
                    <td className="py-2">
                      <button
                        type="button"
                        className="font-medium hover:underline"
                        onClick={() => onOpen(c.company_id)}
                      >
                        {c.name}
                      </button>
                      {c.owed_by_group_minor || c.owes_group_minor ? (
                        <span className="block text-xs text-violet-700">
                          {c.owed_by_group_minor
                            ? `Owed ${money(c.owed_by_group_minor)} by group companies`
                            : ''}
                          {c.owed_by_group_minor && c.owes_group_minor ? ' · ' : ''}
                          {c.owes_group_minor
                            ? `Owes ${money(c.owes_group_minor)} to group companies`
                            : ''}
                        </span>
                      ) : null}
                    </td>
                    <td className="whitespace-nowrap pl-3 text-right tabular-nums">
                      {money(c.assets_minor ?? 0)}
                    </td>
                    <td className="whitespace-nowrap pl-3 text-right tabular-nums">
                      {money(c.liabilities_minor ?? 0)}
                    </td>
                    <td className="whitespace-nowrap pl-3 text-right tabular-nums">
                      {money(c.income_minor ?? 0)}
                    </td>
                    <td className="whitespace-nowrap pl-3 text-right tabular-nums">
                      {money(c.costs_minor ?? 0)}
                    </td>
                    <td
                      className={`whitespace-nowrap pl-3 text-right font-semibold tabular-nums ${(c.profit_minor ?? 0) < 0 ? 'text-danger' : ''}`}
                    >
                      {money(c.profit_minor ?? 0)}
                    </td>
                    <td className="whitespace-nowrap pl-3 text-text-muted">
                      {c.lock_date ? (
                        <span className="inline-flex items-center gap-1">
                          <Lock aria-hidden className="h-3.5 w-3.5 text-success" />{' '}
                          {longDate(c.lock_date)}
                        </span>
                      ) : (
                        'Nothing closed'
                      )}
                    </td>
                  </tr>
                ) : (
                  <tr key={c.company_id}>
                    <td className="py-2 font-medium">{c.name}</td>
                    <td colSpan={6} className="pl-3 text-text-muted">
                      Books not set up yet.{' '}
                      <button
                        type="button"
                        className="font-semibold underline"
                        onClick={() => onOpen(c.company_id)}
                      >
                        Set them up
                      </button>
                    </td>
                  </tr>
                ),
              )}
            </tbody>
            {withBooks.length > 1 ? (
              <tfoot>
                <tr className="border-t-2 border-text font-semibold">
                  <td className="py-2">All companies (before removing what they owe each other)</td>
                  <td className="whitespace-nowrap pl-3 text-right tabular-nums">
                    {money(total('assets_minor'))}
                  </td>
                  <td className="whitespace-nowrap pl-3 text-right tabular-nums">
                    {money(total('liabilities_minor'))}
                  </td>
                  <td className="whitespace-nowrap pl-3 text-right tabular-nums">
                    {money(total('income_minor'))}
                  </td>
                  <td className="whitespace-nowrap pl-3 text-right tabular-nums">
                    {money(total('costs_minor'))}
                  </td>
                  <td className="whitespace-nowrap pl-3 text-right tabular-nums">
                    {money(total('profit_minor'))}
                  </td>
                  <td />
                </tr>
              </tfoot>
            ) : null}
          </table>
        </div>
      </Card>
      <p className="text-xs text-text-muted">
        Consolidated statements, with what companies owe each other removed, come next.
      </p>
    </div>
  );
}

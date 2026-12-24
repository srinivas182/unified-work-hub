import { useState } from 'react';
import { keepPreviousData, useQuery, useQueryClient } from '@tanstack/react-query';
import { Pencil } from 'lucide-react';
import { Button, Card } from '../../components/ui';
import { longDate, type BudgetCompare, type BudgetGrid } from '../../lib/accounting';
import { useSubmit } from '../../lib/forms';
import { getJson } from '../../lib/jobs';
import { money, sendJson } from '../../lib/quotes';
import { FormMessage } from '../auth/AuthLayout';

/** Rand typed as "12 000" or "12000.50" into cents. */
function toMinor(text: string): number | null {
  const clean = text.replace(/[\sR]/g, '').replace(',', '.');
  if (!/^-?\d+(\.\d{1,2})?$/.test(clean)) return null;
  return Math.round(Number(clean) * 100);
}

/** Months of the financial year to compare: this month, the year so far, or the whole year. */
function ranges(yearFrom: string, today: Date) {
  const start = new Date(`${yearFrom}T00:00:00Z`);
  const months =
    (today.getUTCFullYear() - start.getUTCFullYear()) * 12 +
    today.getUTCMonth() -
    start.getUTCMonth() +
    1;
  const now = Math.min(Math.max(months, 1), 12);
  return [
    { key: 'month', label: 'This month', from: now, to: now },
    { key: 'ytd', label: 'Year so far', from: 1, to: now },
    { key: 'year', label: 'Whole year', from: 1, to: 12 },
  ];
}

/**
 * Budget against actual (Sprint 35B): make this year's budget from last
 * year's figures, see how you're doing, and change any line.
 */
export function BudgetView({ companyId, canManage }: { companyId: string; canManage: boolean }) {
  const queryClient = useQueryClient();
  const form = useSubmit();
  const [percent, setPercent] = useState('10');
  const [editing, setEditing] = useState(false);
  const [range, setRange] = useState('ytd');
  const [today] = useState(() => new Date());
  const list = useQuery({
    queryKey: ['budgets', companyId],
    queryFn: async () =>
      (
        await getJson<{ data: { id: string; name: string; year_from: string }[] }>(
          `accounting/budgets?company_id=${companyId}`,
        )
      ).data,
  });
  const current = list.data?.[0];
  const grid = useQuery({
    queryKey: ['budget', current?.id],
    queryFn: async () =>
      (await getJson<{ data: BudgetGrid }>(`accounting/budgets/${current?.id}`)).data,
    enabled: Boolean(current),
  });
  const r = current ? ranges(current.year_from, today) : [];
  const chosen = r.find((x) => x.key === range) ?? r[1];
  const compare = useQuery({
    queryKey: ['budget-compare', current?.id, chosen?.from, chosen?.to],
    queryFn: async () =>
      (
        await getJson<{ data: BudgetCompare }>(
          `accounting/budgets/${current?.id}/compare?from_month=${chosen?.from}&to_month=${chosen?.to}`,
        )
      ).data,
    enabled: Boolean(current && chosen),
    placeholderData: keepPreviousData,
  });

  async function create(start: 'last_year' | 'empty') {
    const r2 = await form.run(() =>
      sendJson('POST', 'accounting/budgets', {
        company_id: companyId,
        start,
        percent: start === 'last_year' ? Number(percent) || 0 : 0,
      }),
    );
    if (r2) {
      await queryClient.invalidateQueries({ queryKey: ['budgets', companyId] });
      setEditing(start === 'empty');
    }
  }

  if (list.isLoading) return <p className="text-sm text-text-muted">Opening budgets…</p>;
  if (!current) {
    return (
      <Card title="Make a budget for this financial year">
        <p className="mb-4 text-sm text-text-muted">
          Start from last year’s actual income and costs, month by month, then change any line.
        </p>
        {canManage ? (
          <div className="flex flex-wrap items-center gap-2 text-sm">
            <span>Last year’s figures, plus</span>
            <input
              value={percent}
              onChange={(e) => setPercent(e.target.value)}
              inputMode="numeric"
              aria-label="Percentage change"
              className="min-h-10 w-16 rounded-md border border-border bg-surface px-2 text-right"
            />
            <span>%</span>
            <Button loading={form.busy} onClick={() => void create('last_year')}>
              Make the budget
            </Button>
            <Button variant="ghost" onClick={() => void create('empty')}>
              Start empty instead
            </Button>
          </div>
        ) : (
          <p className="text-sm">Someone who manages the books makes the budget.</p>
        )}
        <FormMessage message={form.message} />
      </Card>
    );
  }
  const c = compare.data;

  return (
    <div className="flex flex-col gap-4">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h2 className="text-lg font-semibold">{current.name}</h2>
          {c ? (
            <p className="text-xs text-text-muted">
              {longDate(c.from)} to {longDate(c.to)}
            </p>
          ) : null}
        </div>
        <div className="flex items-center gap-2 text-sm">
          <div
            role="radiogroup"
            aria-label="Compare"
            className="flex rounded-md border border-border p-0.5"
          >
            {r.map((x) => (
              <button
                key={x.key}
                type="button"
                role="radio"
                aria-checked={range === x.key}
                onClick={() => setRange(x.key)}
                className={`min-h-9 rounded px-3 ${range === x.key ? 'bg-brand text-white' : 'hover:bg-background'}`}
              >
                {x.label}
              </button>
            ))}
          </div>
          {canManage ? (
            <Button variant="secondary" className="min-h-9" onClick={() => setEditing(!editing)}>
              <Pencil aria-hidden className="h-4 w-4" /> {editing ? 'Done' : 'Change the budget'}
            </Button>
          ) : null}
        </div>
      </div>

      {editing && grid.data ? <BudgetEditor grid={grid.data} /> : null}

      {c && !editing ? (
        <>
          <div className="grid gap-2 sm:grid-cols-3">
            <Summary
              label="Income"
              budget={c.income.budget}
              actual={c.income.actual}
              higherIsBetter
            />
            <Summary
              label="Costs"
              budget={c.costs.budget}
              actual={c.costs.actual}
              higherIsBetter={false}
            />
            <Summary
              label="Profit"
              budget={c.profit.budget}
              actual={c.profit.actual}
              higherIsBetter
            />
          </div>
          <div className="overflow-x-auto rounded-lg border border-border bg-surface">
            <table className="w-full text-sm">
              <thead className="text-right text-xs text-text-muted">
                <tr>
                  <th className="px-3 py-2 text-left">Account</th>
                  <th className="px-3">Budget</th>
                  <th className="px-3">Actual</th>
                  <th className="px-3">Difference</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-border">
                {c.rows.map((row) => (
                  <tr key={row.account_id}>
                    <td className="px-3 py-2">
                      <span className="mr-2 text-xs text-text-muted">{row.code}</span>
                      {row.name}
                    </td>
                    <td className="whitespace-nowrap px-3 text-right tabular-nums">
                      {money(row.budget_minor)}
                    </td>
                    <td className="whitespace-nowrap px-3 text-right tabular-nums">
                      {money(row.actual_minor)}
                    </td>
                    <td
                      className={`whitespace-nowrap px-3 text-right font-semibold tabular-nums ${row.better ? 'text-emerald-800' : 'text-red-800'}`}
                    >
                      {row.difference_minor > 0 ? '+' : ''}
                      {money(row.difference_minor)}
                      <span className="block text-xs font-normal">
                        {row.difference_minor === 0
                          ? 'as planned'
                          : row.better
                            ? row.type === 'income'
                              ? 'more than planned'
                              : 'under budget'
                            : row.type === 'income'
                              ? 'less than planned'
                              : 'over budget'}
                      </span>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </>
      ) : null}
    </div>
  );
}

function Summary({
  label,
  budget,
  actual,
  higherIsBetter,
}: {
  label: string;
  budget: number;
  actual: number;
  higherIsBetter: boolean;
}) {
  const pct = budget === 0 ? null : Math.round((actual / budget) * 100);
  const good = higherIsBetter ? actual >= budget : actual <= budget;
  return (
    <div className="rounded-lg border border-border bg-surface p-3">
      <p className="text-xs text-text-muted">{label}</p>
      <p className="whitespace-nowrap text-lg font-semibold tabular-nums">{money(actual)}</p>
      <p className="text-xs text-text-muted">of {money(budget)} planned</p>
      <div className="mt-2 h-2 rounded-full bg-background" aria-hidden>
        <div
          className={`h-2 rounded-full ${good ? 'bg-emerald-600' : 'bg-red-600'}`}
          style={{ width: `${Math.min(pct ?? 0, 100)}%` }}
        />
      </div>
      {pct !== null ? (
        <p className={`mt-1 text-xs ${good ? 'text-emerald-800' : 'text-red-800'}`}>
          {pct}% of plan
        </p>
      ) : null}
    </div>
  );
}

function BudgetEditor({ grid }: { grid: BudgetGrid }) {
  const queryClient = useQueryClient();
  const form = useSubmit();
  const [totals, setTotals] = useState<Record<string, string>>({});
  async function spread(accountId: string) {
    const total = toMinor(totals[accountId] ?? '');
    if (total === null) return;
    const r = await form.run(() =>
      sendJson<{ data: BudgetGrid }>('PUT', `accounting/budgets/${grid.id}/rows`, {
        account_id: accountId,
        year_total: total,
      }),
    );
    if (r) queryClient.setQueryData(['budget', grid.id], r.data);
    void queryClient.invalidateQueries({ queryKey: ['budget-compare', grid.id] });
  }
  async function setMonth(accountId: string, month: number, text: string, amounts: number[]) {
    const value = toMinor(text);
    if (value === null || value === amounts[month]) return;
    const next = amounts.map((a, i) => (i === month ? value : a));
    const r = await form.run(() =>
      sendJson<{ data: BudgetGrid }>('PUT', `accounting/budgets/${grid.id}/rows`, {
        account_id: accountId,
        amounts: next,
      }),
    );
    if (r) queryClient.setQueryData(['budget', grid.id], r.data);
    void queryClient.invalidateQueries({ queryKey: ['budget-compare', grid.id] });
  }
  return (
    <div className="flex flex-col gap-2">
      <p className="text-sm text-text-muted">
        Type a year’s amount and press Spread to split it evenly, or change any month. Changes save
        as you leave each box.
      </p>
      <FormMessage message={form.message} />
      <div className="overflow-x-auto rounded-lg border border-border bg-surface">
        <table className="text-xs">
          <thead className="text-text-muted">
            <tr>
              <th className="sticky left-0 bg-surface px-3 py-2 text-left">Account</th>
              <th className="px-2">Year</th>
              {grid.months.map((m) => (
                <th key={m} className="whitespace-nowrap px-2 text-right font-normal">
                  {m}
                </th>
              ))}
            </tr>
          </thead>
          <tbody className="divide-y divide-border">
            {grid.rows.map((row) => (
              <tr key={row.account_id}>
                <td className="sticky left-0 whitespace-nowrap bg-surface px-3 py-1.5">
                  <span className="mr-1 text-text-muted">{row.code}</span>
                  {row.name}
                </td>
                <td className="whitespace-nowrap px-2">
                  <input
                    aria-label={`Year amount for ${row.name}`}
                    value={totals[row.account_id] ?? ''}
                    placeholder={(row.total_minor / 100).toFixed(0)}
                    onChange={(e) => setTotals({ ...totals, [row.account_id]: e.target.value })}
                    className="min-h-8 w-24 rounded border border-border px-1 text-right"
                  />
                  <button
                    type="button"
                    className="ml-1 underline"
                    onClick={() => void spread(row.account_id)}
                  >
                    Spread
                  </button>
                </td>
                {row.amounts.map((a, i) => (
                  <td key={i} className="px-1">
                    <input
                      key={`${row.account_id}-${i}-${a}`}
                      aria-label={`${row.name}, ${grid.months[i]}`}
                      defaultValue={(a / 100).toFixed(0)}
                      onBlur={(e) => void setMonth(row.account_id, i, e.target.value, row.amounts)}
                      className="min-h-8 w-20 rounded border border-transparent px-1 text-right tabular-nums hover:border-border focus:border-brand"
                    />
                  </td>
                ))}
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </div>
  );
}

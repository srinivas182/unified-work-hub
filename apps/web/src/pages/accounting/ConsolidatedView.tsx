import { Fragment, useState } from 'react';
import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { CheckCircle2, CircleAlert } from 'lucide-react';
import { longDate, type ConsolidatedReport } from '../../lib/accounting';
import { getJson } from '../../lib/jobs';
import { money } from '../../lib/quotes';
import { GroupBooksView } from './GroupBooksView';

type View = 'side' | 'pnl' | 'bs';

/**
 * The group (Sprint 32D, 35C): the companies side by side, and the group's
 * consolidated profit and loss and balance sheet with amounts between group
 * companies taken out.
 */
export function ConsolidatedView({ onOpen }: { onOpen: (companyId: string) => void }) {
  const [view, setView] = useState<View>('pnl');
  const [today] = useState(() => new Date().toISOString().slice(0, 10));
  // From the start of this calendar year's March, the usual South African year start; any date can be picked.
  const [from, setFrom] = useState(
    () =>
      `${today.slice(5, 7) >= '03' ? today.slice(0, 4) : String(Number(today.slice(0, 4)) - 1)}-03-01`,
  );
  const [to, setTo] = useState(today);
  const report = useQuery({
    queryKey: ['consolidated', view, from, to],
    queryFn: async () =>
      (
        await getJson<{ data: ConsolidatedReport }>(
          view === 'pnl'
            ? `accounting/group/profit-and-loss?${new URLSearchParams({ from, to }).toString()}`
            : `accounting/group/balance-sheet?${new URLSearchParams({ as_at: to }).toString()}`,
        )
      ).data,
    enabled: view !== 'side',
    placeholderData: keepPreviousData,
  });
  const r = report.data;

  return (
    <div className="flex flex-col gap-4">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div
          role="tablist"
          aria-label="Group view"
          className="flex max-w-full overflow-x-auto rounded-md border border-border p-0.5 text-sm"
        >
          {(
            [
              ['pnl', 'Profit and loss'],
              ['bs', 'Balance sheet'],
              ['side', 'Side by side'],
            ] as const
          ).map(([k, label]) => (
            <button
              key={k}
              type="button"
              role="tab"
              aria-selected={view === k}
              onClick={() => setView(k)}
              className={`min-h-9 whitespace-nowrap rounded px-3 ${view === k ? 'bg-brand text-white' : 'hover:bg-background'}`}
            >
              {label}
            </button>
          ))}
        </div>
        {view !== 'side' ? (
          <div className="flex items-end gap-2 text-sm">
            {view === 'pnl' ? (
              <label className="flex flex-col gap-1">
                <span className="text-xs text-text-muted">From</span>
                <input
                  type="date"
                  value={from}
                  onChange={(e) => e.target.value && setFrom(e.target.value)}
                  className="min-h-10 rounded-md border border-border bg-surface px-2"
                />
              </label>
            ) : null}
            <label className="flex flex-col gap-1">
              <span className="text-xs text-text-muted">{view === 'pnl' ? 'To' : 'At'}</span>
              <input
                type="date"
                value={to}
                onChange={(e) => e.target.value && setTo(e.target.value)}
                className="min-h-10 rounded-md border border-border bg-surface px-2"
              />
            </label>
          </div>
        ) : null}
      </div>

      {view === 'side' ? <GroupBooksView onOpen={onOpen} /> : null}

      {view !== 'side' && r ? (
        <div className="flex flex-col gap-3">
          <p className="text-sm text-text-muted">
            The group’s figures add up every company, then take out what group companies charge,
            lend and owe each other, so only business with the outside world is left.
            {r.missing.length > 0 ? ` Not included yet (no books): ${r.missing.join(', ')}.` : ''}
            <span className="sm:hidden">
              {' '}
              Each company’s own figures and what was taken out show on a wider screen.
            </span>
          </p>
          <div className="overflow-x-auto rounded-lg border border-border bg-surface">
            <table className="w-full text-sm">
              <thead className="text-right text-xs text-text-muted">
                <tr>
                  <th className="px-3 py-2 text-left">
                    {view === 'pnl'
                      ? `${longDate(r.from ?? '')} to ${longDate(r.to ?? '')}`
                      : `At ${longDate(r.as_at ?? '')}`}
                  </th>
                  {r.companies.map((c) => (
                    <th key={c.company_id} className="hidden px-3 font-normal sm:table-cell">
                      {c.name}
                    </th>
                  ))}
                  <th className="hidden px-3 font-normal sm:table-cell">Between companies</th>
                  <th className="px-3 font-semibold text-text">Group</th>
                </tr>
              </thead>
              <tbody>
                {r.sections.map((s) => (
                  <Fragment key={s.key}>
                    <tr>
                      <th
                        colSpan={r.companies.length + 3}
                        className="px-3 pt-4 pb-1 text-left text-xs font-semibold uppercase tracking-wide text-text-muted"
                      >
                        {s.label}
                      </th>
                    </tr>
                    {s.rows.map((row) => (
                      <tr
                        key={row.key}
                        className={`border-b border-border/60 ${row.between ? 'bg-amber-50/50' : ''}`}
                      >
                        <td className="px-3 py-1.5">
                          <span className="mr-2 text-xs text-text-muted">{row.code}</span>
                          {row.name}
                          {row.between ? (
                            <span className="ml-2 inline-block whitespace-nowrap rounded-full bg-amber-100 px-2 text-xs text-amber-900">
                              between group companies
                            </span>
                          ) : null}
                        </td>
                        {r.companies.map((c) => (
                          <td
                            key={c.company_id}
                            className="hidden whitespace-nowrap px-3 text-right tabular-nums sm:table-cell"
                          >
                            {row.amounts[c.company_id] ? money(row.amounts[c.company_id]!) : '–'}
                          </td>
                        ))}
                        <td className="hidden whitespace-nowrap px-3 text-right tabular-nums text-amber-900 sm:table-cell">
                          {row.eliminated_minor ? money(row.eliminated_minor) : ''}
                        </td>
                        <td className="whitespace-nowrap px-3 text-right font-semibold tabular-nums">
                          {money(row.group_minor)}
                        </td>
                      </tr>
                    ))}
                    <tr className="font-semibold">
                      <td className="px-3 py-1.5">
                        Total {s.label.toLowerCase().replace(/ \(.*\)$/, '')}
                      </td>
                      {r.companies.map((c) => (
                        <td
                          key={c.company_id}
                          className="hidden whitespace-nowrap px-3 text-right tabular-nums sm:table-cell"
                        >
                          {money(s.totals[c.company_id] ?? 0)}
                        </td>
                      ))}
                      <td className="hidden whitespace-nowrap px-3 text-right tabular-nums text-amber-900 sm:table-cell">
                        {s.eliminated_minor ? money(s.eliminated_minor) : ''}
                      </td>
                      <td className="whitespace-nowrap px-3 text-right tabular-nums">
                        {money(s.group_minor)}
                      </td>
                    </tr>
                  </Fragment>
                ))}
                {view === 'pnl' && r.profit ? (
                  <tr className="border-t-2 border-brand/40 bg-brand/5 text-base font-semibold">
                    <td className="px-3 py-3">Net profit</td>
                    {r.companies.map((c) => (
                      <td
                        key={c.company_id}
                        className="hidden whitespace-nowrap px-3 text-right tabular-nums sm:table-cell"
                      >
                        {money(r.profit?.[c.company_id] ?? 0)}
                      </td>
                    ))}
                    <td className="hidden whitespace-nowrap px-3 text-right tabular-nums text-amber-900 sm:table-cell">
                      {r.profit_eliminated_minor ? money(r.profit_eliminated_minor) : ''}
                    </td>
                    <td className="whitespace-nowrap px-3 text-right tabular-nums">
                      {money(r.group_profit_minor ?? 0)}
                    </td>
                  </tr>
                ) : null}
              </tbody>
            </table>
          </div>
          <p
            className={`flex items-center gap-2 text-sm ${r.difference_minor === 0 ? 'text-emerald-800' : 'text-amber-900'}`}
          >
            {r.difference_minor === 0 ? (
              <CheckCircle2 aria-hidden className="h-4 w-4" />
            ) : (
              <CircleAlert aria-hidden className="h-4 w-4" />
            )}
            {r.difference_minor === 0
              ? view === 'pnl'
                ? 'Income and costs between group companies agree, so they cancel out.'
                : 'Loans between group companies agree, and the group balance sheet balances.'
              : view === 'pnl'
                ? `Income and costs between group companies are ${money(Math.abs(r.difference_minor))} apart. Check that both companies recorded the same fees.`
                : `Loans between group companies are ${money(Math.abs(r.difference_minor))} apart. It’s shown in equity until both companies agree.`}
          </p>
        </div>
      ) : null}
    </div>
  );
}

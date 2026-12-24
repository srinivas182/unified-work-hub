import { Fragment, useState } from 'react';
import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { CheckCircle2, CircleAlert, Download } from 'lucide-react';
import {
  longDate,
  type Books,
  type BalanceSheet,
  type CashFlow,
  type ProfitAndLoss,
  type ReportSection,
} from '../../lib/accounting';
import { apiOrigin } from '../../lib/api';
import { getJson } from '../../lib/jobs';
import { money } from '../../lib/quotes';
import { BudgetView } from './BudgetView';

type Report = 'profit-and-loss' | 'balance-sheet' | 'cash-flow' | 'budget';
const names: Record<Report, string> = {
  'profit-and-loss': 'Profit and loss',
  'balance-sheet': 'Balance sheet',
  'cash-flow': 'Cash flow',
  budget: 'Budget vs actual',
};

function iso(d: Date): string {
  return d.toISOString().slice(0, 10);
}

/** Period choices from the financial year (year end month in the books). */
function presets(yearEndMonth: number, today: Date) {
  const y = today.getUTCFullYear();
  const m = today.getUTCMonth();
  const startMonth = yearEndMonth % 12; // month index after year end
  const yearStartYear = m >= startMonth ? y : y - 1;
  const thisYearFrom = new Date(Date.UTC(yearStartYear, startMonth, 1));
  const lastYearFrom = new Date(Date.UTC(yearStartYear - 1, startMonth, 1));
  const lastYearTo = new Date(Date.UTC(yearStartYear, startMonth, 0));
  return [
    {
      key: 'month',
      label: 'This month',
      from: iso(new Date(Date.UTC(y, m, 1))),
      to: iso(new Date(Date.UTC(y, m + 1, 0))),
    },
    {
      key: 'last_month',
      label: 'Last month',
      from: iso(new Date(Date.UTC(y, m - 1, 1))),
      to: iso(new Date(Date.UTC(y, m, 0))),
    },
    { key: 'year', label: 'This financial year', from: iso(thisYearFrom), to: iso(today) },
    {
      key: 'last_year',
      label: 'Last financial year',
      from: iso(lastYearFrom),
      to: iso(lastYearTo),
    },
  ];
}

/**
 * Reports (Sprint 35A): profit and loss, balance sheet and cash flow, for any
 * period, with the period before and checks that they add up.
 */
export function ReportsView({
  companyId,
  books,
  canManage = false,
}: {
  companyId: string;
  books: Books;
  canManage?: boolean;
}) {
  const [report, setReport] = useState<Report>('profit-and-loss');
  const [today] = useState(() => new Date());
  const choices = presets(books.year_end_month, today);
  const [preset, setPreset] = useState('year');
  const chosen = choices.find((c) => c.key === preset) ?? choices[2]!;
  const [custom, setCustom] = useState<{ from: string; to: string } | null>(null);
  const period = custom ?? {
    from: chosen.from < books.starts_on ? books.starts_on : chosen.from,
    to: chosen.to,
  };
  const params = new URLSearchParams({ company_id: companyId, from: period.from, to: period.to });
  const data = useQuery({
    queryKey: ['report', report, companyId, period.from, period.to],
    queryFn: async () =>
      (
        await getJson<{ data: ProfitAndLoss | BalanceSheet | CashFlow }>(
          `accounting/reports/${report}?${params.toString()}`,
        )
      ).data,
    placeholderData: keepPreviousData,
    enabled: report !== 'budget',
  });

  async function download() {
    const p = new URLSearchParams({
      company_id: companyId,
      from: period.from,
      to: period.to,
      format: 'csv',
    });
    const response = await fetch(
      `${apiOrigin}/api/v1/accounting/reports/${report}?${p.toString()}`,
      { credentials: 'include' },
    );
    if (!response.ok) return;
    const url = URL.createObjectURL(await response.blob());
    const a = document.createElement('a');
    a.href = url;
    a.download = `${report}.csv`;
    a.click();
    URL.revokeObjectURL(url);
  }

  return (
    <div className="flex flex-col gap-4">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div
          role="tablist"
          aria-label="Report"
          className="flex rounded-md border border-border p-0.5 text-sm"
        >
          {(Object.keys(names) as Report[]).map((k) => (
            <button
              key={k}
              type="button"
              role="tab"
              aria-selected={report === k}
              onClick={() => setReport(k)}
              className={`min-h-9 rounded px-3 ${report === k ? 'bg-brand text-white' : 'hover:bg-background'}`}
            >
              {names[k]}
            </button>
          ))}
        </div>
        {report !== 'budget' ? (
          <div className="flex flex-wrap items-end gap-2 text-sm">
            <select
              aria-label="Period"
              value={custom ? 'custom' : preset}
              onChange={(e) => {
                if (e.target.value === 'custom') setCustom(period);
                else {
                  setCustom(null);
                  setPreset(e.target.value);
                }
              }}
              className="min-h-10 rounded-md border border-border bg-surface px-2"
            >
              {choices.map((c) => (
                <option key={c.key} value={c.key}>
                  {c.label}
                </option>
              ))}
              <option value="custom">Pick dates</option>
            </select>
            {custom ? (
              <>
                {report !== 'balance-sheet' ? (
                  <input
                    type="date"
                    aria-label="From"
                    value={custom.from}
                    onChange={(e) =>
                      e.target.value && setCustom({ ...custom, from: e.target.value })
                    }
                    className="min-h-10 rounded-md border border-border bg-surface px-2"
                  />
                ) : null}
                <input
                  type="date"
                  aria-label="To"
                  value={custom.to}
                  onChange={(e) => e.target.value && setCustom({ ...custom, to: e.target.value })}
                  className="min-h-10 rounded-md border border-border bg-surface px-2"
                />
              </>
            ) : null}
            <button
              type="button"
              onClick={() => void download()}
              className="inline-flex min-h-10 items-center gap-1 underline"
            >
              <Download aria-hidden className="h-4 w-4" /> Download for Excel
            </button>
          </div>
        ) : null}
      </div>

      {report === 'budget' ? <BudgetView companyId={companyId} canManage={canManage} /> : null}
      {data.data && report === 'profit-and-loss' && 'net_profit_minor' in data.data ? (
        <PnL r={data.data} />
      ) : null}
      {data.data && report === 'balance-sheet' && 'balanced' in data.data ? (
        <Sheet r={data.data} />
      ) : null}
      {data.data && report === 'cash-flow' && 'agrees' in data.data ? <Cash r={data.data} /> : null}
    </div>
  );
}

function Sections({
  sections,
  compare,
  after,
}: {
  sections: ReportSection[];
  compare: boolean;
  after?: Record<string, { label: string; amount: number; compareAmount?: number | null }>;
}) {
  return (
    <table className="w-full text-sm">
      {compare ? (
        <thead className="text-right text-xs text-text-muted">
          <tr>
            <th />
            <th className="pl-3 font-normal">This period</th>
            <th className="pl-3 font-normal">Before</th>
          </tr>
        </thead>
      ) : null}
      <tbody>
        {sections.map((s) => (
          <Fragment key={s.key}>
            <tr>
              <th
                colSpan={compare ? 3 : 2}
                className="pt-4 pb-1 text-left text-xs font-semibold uppercase tracking-wide text-text-muted"
              >
                {s.label}
              </th>
            </tr>
            {s.rows.map((r) => (
              <tr key={r.account_id + r.name} className="border-b border-border/60">
                <td className="py-1.5">
                  <span className="mr-2 text-xs text-text-muted">{r.code}</span>
                  {r.name}
                </td>
                <td className="whitespace-nowrap pl-3 text-right tabular-nums">
                  {money(r.amount_minor)}
                </td>
                {compare ? (
                  <td className="whitespace-nowrap pl-3 text-right tabular-nums text-text-muted">
                    {money(r.compare_minor ?? 0)}
                  </td>
                ) : null}
              </tr>
            ))}
            <tr className="font-semibold">
              <td className="py-1.5">Total {s.label.toLowerCase().replace(/ \(.*\)$/, '')}</td>
              <td className="whitespace-nowrap pl-3 text-right tabular-nums">
                {money(s.total_minor)}
              </td>
              {compare ? (
                <td className="whitespace-nowrap pl-3 text-right tabular-nums text-text-muted">
                  {money(s.compare_minor ?? 0)}
                </td>
              ) : null}
            </tr>
            {after?.[s.key] ? (
              <tr className="bg-brand/5 font-semibold">
                <td className="px-2 py-2">{after[s.key]!.label}</td>
                <td className="whitespace-nowrap pl-3 text-right tabular-nums">
                  {money(after[s.key]!.amount)}
                </td>
                {compare ? (
                  <td className="whitespace-nowrap pl-3 pr-2 text-right tabular-nums text-text-muted">
                    {money(after[s.key]!.compareAmount ?? 0)}
                  </td>
                ) : null}
              </tr>
            ) : null}
          </Fragment>
        ))}
      </tbody>
    </table>
  );
}

function PnL({ r }: { r: ProfitAndLoss }) {
  const compare = r.compare_from !== null;
  return (
    <div className="rounded-lg border border-border bg-surface p-5">
      <div className="mb-2 flex justify-between gap-3 text-xs text-text-muted">
        <span>
          {longDate(r.from)} to {longDate(r.to)}
        </span>
        {compare ? (
          <span>
            Before: {longDate(r.compare_from)} to {longDate(r.compare_to)}
          </span>
        ) : null}
      </div>
      <Sections
        sections={r.sections}
        compare={compare}
        after={{
          cost_of_sales: {
            label: 'Gross profit',
            amount: r.gross_profit_minor,
            compareAmount: r.compare_gross_minor,
          },
        }}
      />
      <div
        className={`mt-4 flex items-center justify-between rounded-lg border-2 px-4 py-3 ${r.net_profit_minor >= 0 ? 'border-emerald-300 bg-emerald-50' : 'border-red-300 bg-red-50'}`}
      >
        <span className="font-semibold">{r.net_profit_minor >= 0 ? 'Net profit' : 'Net loss'}</span>
        <span className="flex items-baseline gap-4 tabular-nums">
          <span className="text-xl font-semibold">{money(r.net_profit_minor)}</span>
          {compare ? (
            <span className="text-sm text-text-muted">
              before {money(r.compare_net_minor ?? 0)}
            </span>
          ) : null}
        </span>
      </div>
    </div>
  );
}

function Sheet({ r }: { r: BalanceSheet }) {
  return (
    <div className="rounded-lg border border-border bg-surface p-5">
      <p className="text-xs text-text-muted">At {longDate(r.as_at)}</p>
      <Sections sections={r.sections} compare={false} />
      <div className="mt-4 grid gap-2 sm:grid-cols-3">
        <Total label="You own" value={r.assets_minor} />
        <Total label="You owe" value={r.liabilities_minor} />
        <Total label="Equity" value={r.equity_minor} />
      </div>
      <p
        className={`mt-3 flex items-center gap-2 text-sm ${r.balanced ? 'text-emerald-800' : 'text-amber-900'}`}
      >
        {r.balanced ? (
          <CheckCircle2 aria-hidden className="h-4 w-4" />
        ) : (
          <CircleAlert aria-hidden className="h-4 w-4" />
        )}
        {r.balanced
          ? 'It balances: what you own equals what you owe plus equity.'
          : 'It doesn’t balance. Tell support; something didn’t post.'}
      </p>
    </div>
  );
}

function Cash({ r }: { r: CashFlow }) {
  const groups: { label: string; keys: string[]; total: number }[] = [
    {
      label: 'From running the business',
      keys: ['profit', 'receivables', 'payables', 'other_current', 'other_liabilities'],
      total: r.operating_minor,
    },
    { label: 'Investing', keys: ['investing'], total: r.investing_minor },
    { label: 'Financing', keys: ['loans', 'equity'], total: r.financing_minor },
  ];
  return (
    <div className="rounded-lg border border-border bg-surface p-5">
      <p className="text-xs text-text-muted">
        {longDate(r.from)} to {longDate(r.to)}
      </p>
      <table className="w-full text-sm">
        <tbody>
          {groups.map((g) => (
            <Fragment key={g.label}>
              <tr>
                <th
                  colSpan={2}
                  className="pt-4 pb-1 text-left text-xs font-semibold uppercase tracking-wide text-text-muted"
                >
                  {g.label}
                </th>
              </tr>
              {r.lines
                .filter((l) => g.keys.includes(l.key) && l.amount_minor !== 0)
                .map((l) => (
                  <tr key={l.key} className="border-b border-border/60">
                    <td className="py-1.5">{l.label}</td>
                    <td className="whitespace-nowrap pl-3 text-right tabular-nums">
                      {money(l.amount_minor)}
                    </td>
                  </tr>
                ))}
              <tr className="font-semibold">
                <td className="py-1.5">
                  Cash {g.total >= 0 ? 'in' : 'out'}: {g.label.toLowerCase()}
                </td>
                <td className="whitespace-nowrap pl-3 text-right tabular-nums">{money(g.total)}</td>
              </tr>
            </Fragment>
          ))}
        </tbody>
      </table>
      <div className="mt-4 grid gap-2 sm:grid-cols-3">
        <Total label={`In the bank on ${longDate(r.from)}`} value={r.cash_start_minor} />
        <Total label="Change" value={r.net_change_minor} />
        <Total label={`In the bank on ${longDate(r.to)}`} value={r.cash_end_minor} />
      </div>
      <p
        className={`mt-3 flex items-center gap-2 text-sm ${r.agrees ? 'text-emerald-800' : 'text-amber-900'}`}
      >
        {r.agrees ? (
          <CheckCircle2 aria-hidden className="h-4 w-4" />
        ) : (
          <CircleAlert aria-hidden className="h-4 w-4" />
        )}
        {r.agrees
          ? 'Agrees with the change in your bank accounts.'
          : 'Doesn’t agree with the bank. Tell support.'}
      </p>
    </div>
  );
}

function Total({ label, value }: { label: string; value: number }) {
  return (
    <div className="rounded-lg bg-background p-3">
      <p className="text-xs text-text-muted">{label}</p>
      <p className="whitespace-nowrap text-lg font-semibold tabular-nums">{money(value)}</p>
    </div>
  );
}

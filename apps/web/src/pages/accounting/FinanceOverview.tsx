import {
  CalendarClock,
  HandCoins,
  Landmark,
  ReceiptText,
  TrendingUp,
  TriangleAlert,
  Users,
} from 'lucide-react';
import { PairBars, SeriesBars } from '../../components/charts';
import { longDate, shortRands, useFinanceDashboard } from '../../lib/accounting';
import { money } from '../../lib/quotes';
import { LoadError, Loading } from '../../components/PageState';

/**
 * The finance dashboard (Sprint 39A, ADR-0109): the questions owners ask
 * first, each answered with one number and what to do about it, then twelve
 * months of income, costs and payroll. Every figure comes from the books.
 */
export function FinanceOverview({
  companyId,
  onOpen,
}: {
  companyId: string;
  onOpen: (tab: 'bank' | 'debtors' | 'creditors' | 'vat' | 'reports') => void;
}) {
  const q = useFinanceDashboard(companyId);
  const d = q.data;
  if (!d) return q.error ? <LoadError error={q.error} onRetry={() => q.refetch()} /> : <Loading />;
  const thisMonth = d.months[d.months.length - 1];
  const lastMonth = d.months[d.months.length - 2];

  return (
    <div className="flex flex-col gap-4">
      {d.issues > 0 ? (
        <p className="flex items-center gap-1.5 rounded-lg bg-amber-50 p-3 text-sm text-amber-950">
          <TriangleAlert aria-hidden className="h-4 w-4" /> {d.issues}{' '}
          {d.issues === 1 ? 'thing' : 'things'} couldn’t post to the books, so these figures may be
          short. See the note above.
        </p>
      ) : null}
      <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
        <Tile
          icon={<Landmark aria-hidden className="h-4 w-4" />}
          title="Cash in the bank"
          value={money(d.cash.total_minor)}
          strong
          note={
            d.cash.months_covered !== null
              ? `About ${d.cash.months_covered} ${d.cash.months_covered === 1 ? 'month' : 'months'} of costs, at the last three months’ pace`
              : d.cash.accounts.map((a) => a.name).join(', ')
          }
          action={['See the bank', () => onOpen('bank')]}
        />
        <Tile
          icon={<HandCoins aria-hidden className="h-4 w-4" />}
          title="Customers owe you"
          value={money(d.owed_to_you.total_minor)}
          note={
            d.owed_to_you.overdue_minor > 0
              ? `${money(d.owed_to_you.overdue_minor)} overdue${d.owed_to_you.over_60_minor > 0 ? `, ${money(d.owed_to_you.over_60_minor)} for over 60 days` : ''}`
              : 'Nothing overdue'
          }
          warn={d.owed_to_you.over_60_minor > 0}
          action={['Chase payments', () => onOpen('debtors')]}
        />
        <Tile
          icon={<ReceiptText aria-hidden className="h-4 w-4" />}
          title="You owe suppliers"
          value={money(d.you_owe.total_minor)}
          note={
            d.you_owe.overdue_minor > 0
              ? `${money(d.you_owe.overdue_minor)} past its due date`
              : 'Nothing past due'
          }
          warn={d.you_owe.overdue_minor > 0}
          action={['See suppliers', () => onOpen('creditors')]}
        />
        <Tile
          icon={<CalendarClock aria-hidden className="h-4 w-4" />}
          title="Due to SARS"
          value={money(d.sars.payroll_minor + Math.max(0, d.sars.vat_minor))}
          note={`PAYE, UIF and SDL ${money(d.sars.payroll_minor)} by ${longDate(d.sars.payroll_due)}${d.sars.vat_minor !== 0 ? ` · VAT ${d.sars.vat_minor < 0 ? 'back from SARS ' + money(-d.sars.vat_minor) : money(d.sars.vat_minor)}` : ''}`}
          action={['See VAT', () => onOpen('vat')]}
        />
        <Tile
          icon={<Users aria-hidden className="h-4 w-4" />}
          title="Owed to staff and funds"
          value={money(d.staff.salaries_owed_minor + d.staff.deductions_owed_minor)}
          note={`Salaries ${money(d.staff.salaries_owed_minor)} · Pension, medical aid and others ${money(d.staff.deductions_owed_minor)}`}
        />
        <Tile
          icon={<TrendingUp aria-hidden className="h-4 w-4" />}
          title="Profit this year so far"
          value={money(d.year.profit_minor)}
          warn={d.year.profit_minor < 0}
          note={`Since ${longDate(d.year.from)}${thisMonth ? ` · this month ${money(thisMonth.profit_minor)}` : ''}`}
          action={['See the reports', () => onOpen('reports')]}
        />
      </div>

      <section className="rounded-lg border border-border bg-surface p-4">
        <PairBars
          title="Income and costs, last 12 months"
          names={['Income', 'Costs']}
          differenceName="Profit"
          format={shortRands}
          points={d.months.map((m) => ({
            key: m.month,
            label: m.label,
            a: m.income_minor,
            b: m.costs_minor,
          }))}
        />
      </section>

      <div className="grid gap-4 lg:grid-cols-2">
        <section className="rounded-lg border border-border bg-surface p-4">
          <SeriesBars
            title="Payroll cost each month"
            unit="cost"
            label={(k) => d.months.find((m) => m.month === k)?.label ?? k}
            format={shortRands}
            points={d.months.map((m) => ({ key: m.month, value: m.payroll_minor }))}
          />
          {thisMonth && lastMonth && lastMonth.payroll_minor > 0 ? (
            <p className="mt-1 text-xs text-text-muted">
              Last month {money(lastMonth.payroll_minor)}, gross pay plus the company’s share.
            </p>
          ) : null}
        </section>
        <section className="rounded-lg border border-border bg-surface p-4">
          <h3 className="text-sm font-semibold">Who owes you the most</h3>
          {d.owed_to_you.top.length === 0 ? (
            <p className="mt-2 text-sm text-text-muted">Nobody owes you anything right now.</p>
          ) : (
            <ul className="mt-2 divide-y divide-border/60">
              {d.owed_to_you.top.map((t) => (
                <li key={t.name} className="flex items-center gap-2 py-2 text-sm">
                  <span className="flex-1">
                    {t.name}
                    <span
                      className={`block text-xs ${t.oldest_days > 60 ? 'text-red-800' : 'text-text-muted'}`}
                    >
                      {t.oldest_days > 0 ? `Oldest ${t.oldest_days} days overdue` : 'Not due yet'}
                    </span>
                  </span>
                  <span className="font-semibold tabular-nums">{money(t.total_minor)}</span>
                </li>
              ))}
            </ul>
          )}
        </section>
      </div>
      <p className="text-xs text-text-muted">
        As at {longDate(d.as_at)}. Every figure comes from the books, so it agrees with the reports.
      </p>
    </div>
  );
}

function Tile({
  icon,
  title,
  value,
  note,
  action,
  strong = false,
  warn = false,
}: {
  icon: React.ReactNode;
  title: string;
  value: string;
  note: string;
  action?: [string, () => void];
  strong?: boolean;
  warn?: boolean;
}) {
  return (
    <div
      className={`flex flex-col gap-1 rounded-lg border p-3 ${strong ? 'border-brand/30 bg-brand/10' : warn ? 'border-amber-300 bg-amber-50' : 'border-border bg-surface'}`}
    >
      <p className="flex items-center gap-1.5 text-sm text-text-muted">
        {icon}
        {title}
      </p>
      <p className="text-2xl font-bold tabular-nums">{value}</p>
      <p className="text-xs text-text-muted">{note}</p>
      {action ? (
        <button
          type="button"
          onClick={action[1]}
          className="mt-auto self-start text-sm font-medium text-brand hover:underline"
        >
          {action[0]} →
        </button>
      ) : null}
    </div>
  );
}

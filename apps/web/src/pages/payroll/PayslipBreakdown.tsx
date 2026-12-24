import { CircleAlert, Info } from 'lucide-react';
import { longDate } from '../../lib/accounting';
import type { Payslip } from '../../lib/payroll';
import { money } from '../../lib/quotes';

/**
 * A payslip laid out the way people read one (Sprints 37B–37C): earnings,
 * deductions, what lands in the bank, what the company pays on top, and how
 * the PAYE was worked out. Used for previews, pay runs and My payslips.
 */
export function PayslipBreakdown({
  s,
  payDate,
  compact = false,
}: {
  s: Payslip;
  payDate: string;
  compact?: boolean;
}) {
  return (
    <div
      className={`grid gap-4 ${compact ? 'md:grid-cols-2' : 'mt-4 lg:grid-cols-[1fr_1fr_16rem]'}`}
    >
      <div>
        <h3 className="text-xs font-semibold uppercase tracking-wide text-text-muted">Earnings</h3>
        <ul className="mt-1 text-sm">
          {s.earnings.map((l, i) => (
            <li key={i} className="flex justify-between gap-2 border-b border-border/60 py-1">
              <span>{l.name}</span>
              <span className="whitespace-nowrap tabular-nums">{money(l.amount_minor)}</span>
            </li>
          ))}
          <li className="flex justify-between gap-2 py-1 font-semibold">
            <span>Gross pay</span>
            <span className="whitespace-nowrap tabular-nums">{money(s.gross_minor)}</span>
          </li>
        </ul>
      </div>
      <div>
        <h3 className="text-xs font-semibold uppercase tracking-wide text-text-muted">
          Deductions
        </h3>
        <ul className="mt-1 text-sm">
          <li className="flex justify-between gap-2 border-b border-border/60 py-1">
            <span>PAYE (income tax)</span>
            <span className="whitespace-nowrap tabular-nums">{money(s.paye_minor)}</span>
          </li>
          <li className="flex justify-between gap-2 border-b border-border/60 py-1">
            <span>UIF</span>
            <span className="whitespace-nowrap tabular-nums">{money(s.uif_employee_minor)}</span>
          </li>
          {s.deductions.map((l, i) => (
            <li key={i} className="flex justify-between gap-2 border-b border-border/60 py-1">
              <span>{l.name}</span>
              <span className="whitespace-nowrap tabular-nums">{money(l.amount_minor)}</span>
            </li>
          ))}
          <li className="flex justify-between gap-2 py-1 font-semibold">
            <span>Total</span>
            <span className="whitespace-nowrap tabular-nums">
              {money(s.paye_minor + s.uif_employee_minor + s.deductions_minor)}
            </span>
          </li>
        </ul>
      </div>
      <div className="flex flex-col gap-3">
        <div className="rounded-lg bg-brand/10 p-4">
          <p className="text-sm text-text-muted">Paid into the bank on {longDate(payDate)}</p>
          <p className="text-3xl font-bold tabular-nums">{money(s.net_minor)}</p>
        </div>
        <div className="rounded-lg bg-background p-3 text-sm">
          <p className="text-xs font-semibold uppercase tracking-wide text-text-muted">
            The company also pays
          </p>
          <p className="flex justify-between">
            <span>UIF</span>
            <span className="whitespace-nowrap tabular-nums">{money(s.uif_employer_minor)}</span>
          </p>
          {s.sdl_minor > 0 ? (
            <p className="flex justify-between">
              <span>SDL</span>
              <span className="whitespace-nowrap tabular-nums">{money(s.sdl_minor)}</span>
            </p>
          ) : null}
          {s.employer.map((l, i) => (
            <p key={i} className="flex justify-between gap-2">
              <span>{l.name}</span>
              <span className="whitespace-nowrap tabular-nums">{money(l.amount_minor)}</span>
            </p>
          ))}
          <p className="mt-1 flex justify-between border-t border-border pt-1 font-semibold">
            <span>Cost to company</span>
            <span className="whitespace-nowrap tabular-nums">{money(s.cost_minor)}</span>
          </p>
        </div>
      </div>
      <details className="text-sm text-text-muted md:col-span-2 lg:col-span-3">
        <summary className="flex cursor-pointer items-center gap-1.5">
          <Info aria-hidden className="h-4 w-4" /> How the PAYE was worked out
        </summary>
        <p className="mt-1">
          Taxable pay this period {money(s.taxable_minor)}
          {s.retirement_minor > 0
            ? `, after ${money(s.retirement_minor)} in retirement fund contributions`
            : ''}
          . As a year that’s taxed with SARS’s brackets, less the rebates for their age, then shared
          over {s.periods} pay days
          {s.medical_credit_minor > 0
            ? `, less ${money(s.medical_credit_minor)} medical scheme credit`
            : ''}
          . Bonuses are taxed as the extra tax they add to the year. UIF is 1% each, on pay up to
          R17 712 a month.
        </p>
      </details>
      {s.notes.length > 0 ? (
        <ul className="text-sm text-amber-900 md:col-span-2 lg:col-span-3">
          {s.notes.map((n) => (
            <li key={n} className="flex items-start gap-1.5">
              <CircleAlert aria-hidden className="mt-0.5 h-4 w-4 shrink-0" /> {n}
            </li>
          ))}
        </ul>
      ) : null}
    </div>
  );
}

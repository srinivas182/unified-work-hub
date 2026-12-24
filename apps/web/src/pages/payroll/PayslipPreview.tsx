import { useState } from 'react';
import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { CircleAlert, Info } from 'lucide-react';
import { longDate } from '../../lib/accounting';
import {
  nextPayDay,
  toMinor,
  usePayItems,
  usePaySettings,
  type PayEmployee,
  type Payslip,
} from '../../lib/payroll';
import { money, sendJson } from '../../lib/quotes';

const field = 'min-h-9 rounded-md border border-border bg-surface px-2 text-sm';

/**
 * "What they'd get" (Sprint 37B): the payslip for a pay date, with overtime
 * and a once-off amount, PAYE, UIF and SDL worked out with the SARS tables.
 */
export function PayslipPreview({
  companyId,
  employee,
}: {
  companyId: string;
  employee: PayEmployee;
}) {
  const settings = usePaySettings(companyId);
  const items = usePayItems(companyId);
  const [date, setDate] = useState<string | null>(null);
  const payDate = date ?? nextPayDay(settings.data?.pay_day ?? 25);
  const [hours, setHours] = useState('');
  const [overtime, setOvertime] = useState('');
  const [sunday, setSunday] = useState('');
  const [extraItem, setExtraItem] = useState('');
  const [extraAmount, setExtraAmount] = useState('');
  const once = (items.data ?? []).filter(
    (i) => !i.archived && i.key !== 'basic' && i.key !== 'overtime',
  );
  const extra =
    extraItem && toMinor(extraAmount)
      ? [{ item_id: extraItem, amount_minor: toMinor(extraAmount)! }]
      : [];
  const body = {
    pay_date: payDate,
    ...(employee.basis === 'hourly' && hours ? { hours: Number(hours) } : {}),
    overtime_hours: Number(overtime.replace(',', '.')) || 0,
    double_hours: Number(sunday.replace(',', '.')) || 0,
    extras: extra,
  };
  const slip = useQuery({
    queryKey: ['payslip-preview', employee.id, body],
    queryFn: async () =>
      (await sendJson<{ data: Payslip }>('POST', `payroll/employees/${employee.id}/preview`, body))
        .data,
    placeholderData: keepPreviousData,
    enabled: settings.data !== undefined,
  });
  const s = slip.data;

  return (
    <section className="rounded-lg border border-border bg-surface p-4">
      <h2 className="text-base font-semibold">What {employee.name.split(' ')[0]} would get</h2>
      <p className="text-sm text-text-muted">
        Worked out with the SARS tables for the tax year ending February {s?.tax_year ?? ''}. Change
        the hours or add something once-off to see the difference.
      </p>
      <div className="mt-3 grid gap-3 sm:grid-cols-5">
        <label className="flex flex-col gap-1 text-sm">
          <span className="text-xs text-text-muted">Pay date</span>
          <input
            type="date"
            value={payDate}
            onChange={(e) => e.target.value && setDate(e.target.value)}
            className={field}
          />
        </label>
        {employee.basis === 'hourly' ? (
          <label className="flex flex-col gap-1 text-sm">
            <span className="text-xs text-text-muted">Hours worked</span>
            <input
              inputMode="decimal"
              value={hours}
              onChange={(e) => setHours(e.target.value)}
              placeholder="Normal hours"
              className={field}
            />
          </label>
        ) : null}
        <label className="flex flex-col gap-1 text-sm">
          <span className="text-xs text-text-muted">Overtime hours (1.5×)</span>
          <input
            inputMode="decimal"
            value={overtime}
            onChange={(e) => setOvertime(e.target.value)}
            placeholder="0"
            className={field}
          />
        </label>
        <label className="flex flex-col gap-1 text-sm">
          <span className="text-xs text-text-muted">Sunday or holiday hours (2×)</span>
          <input
            inputMode="decimal"
            value={sunday}
            onChange={(e) => setSunday(e.target.value)}
            placeholder="0"
            className={field}
          />
        </label>
        <label className="flex flex-col gap-1 text-sm">
          <span className="text-xs text-text-muted">Once-off</span>
          <select
            value={extraItem}
            onChange={(e) => setExtraItem(e.target.value)}
            className={field}
          >
            <option value="">Nothing</option>
            {once.map((i) => (
              <option key={i.id} value={i.id}>
                {i.name}
              </option>
            ))}
          </select>
        </label>
        {extraItem ? (
          <label className="flex flex-col gap-1 text-sm">
            <span className="text-xs text-text-muted">Amount (R)</span>
            <input
              inputMode="decimal"
              value={extraAmount}
              onChange={(e) => setExtraAmount(e.target.value)}
              className={field}
            />
          </label>
        ) : null}
      </div>

      {slip.error ? (
        <p className="mt-3 flex items-center gap-1.5 text-sm text-amber-900">
          <CircleAlert aria-hidden className="h-4 w-4" />{' '}
          {(slip.error as { detail?: string }).detail ?? 'We couldn’t work it out.'}
        </p>
      ) : null}
      {s ? (
        <div className="mt-4 grid gap-4 lg:grid-cols-[1fr_1fr_16rem]">
          <div>
            <h3 className="text-xs font-semibold uppercase tracking-wide text-text-muted">
              Earnings
            </h3>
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
                <span className="whitespace-nowrap tabular-nums">
                  {money(s.uif_employee_minor)}
                </span>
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
                <span className="whitespace-nowrap tabular-nums">
                  {money(s.uif_employer_minor)}
                </span>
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
          <details className="text-sm text-text-muted lg:col-span-3">
            <summary className="flex cursor-pointer items-center gap-1.5">
              <Info aria-hidden className="h-4 w-4" /> How the PAYE was worked out
            </summary>
            <p className="mt-1">
              Taxable pay this period {money(s.taxable_minor)}
              {s.retirement_minor > 0
                ? `, after ${money(s.retirement_minor)} in retirement fund contributions`
                : ''}
              . As a year that’s taxed with SARS’s brackets, less the rebates for their age, then
              shared over {s.periods} pay days
              {s.medical_credit_minor > 0
                ? `, less ${money(s.medical_credit_minor)} medical scheme credit`
                : ''}
              . Bonuses are taxed as the extra tax they add to the year. UIF is 1% each, on pay up
              to R17 712 a month.
            </p>
          </details>
          {s.notes.length > 0 ? (
            <ul className="text-sm text-amber-900 lg:col-span-3">
              {s.notes.map((n) => (
                <li key={n} className="flex items-start gap-1.5">
                  <CircleAlert aria-hidden className="mt-0.5 h-4 w-4 shrink-0" /> {n}
                </li>
              ))}
            </ul>
          ) : null}
        </div>
      ) : null}
    </section>
  );
}

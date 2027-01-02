import { useState } from 'react';
import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { CircleAlert } from 'lucide-react';
import {
  nextPayDay,
  toMinor,
  usePayItems,
  usePaySettings,
  type PayEmployee,
  type Payslip,
} from '../../lib/payroll';
import { sendJson } from '../../lib/quotes';
import { PayslipBreakdown } from './PayslipBreakdown';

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
    throwOnError: false, // shows its own message when this fails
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
      {s ? <PayslipBreakdown s={s} payDate={payDate} /> : null}
    </section>
  );
}

import { useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { CircleAlert, Lock, Plus, UserRound } from 'lucide-react';
import { useSubmit } from '../../lib/forms';
import {
  banks,
  payLine,
  toMinor,
  usePayEmployee,
  usePayEmployees,
  usePayItems,
  type PayEmployee,
} from '../../lib/payroll';
import { money, sendJson } from '../../lib/quotes';
import { FormMessage } from '../auth/AuthLayout';
import { PayslipPreview } from './PayslipPreview';

const field = 'min-h-10 rounded-md border border-border bg-surface px-2 text-sm';
const rands = (minor: number | null | undefined) =>
  minor === null || minor === undefined ? '' : (minor / 100).toFixed(2);

/** People on the payroll, adding staff to it, and one person's pay (Sprint 37A). */
export function PayPeople({ companyId }: { companyId: string }) {
  const list = usePayEmployees(companyId);
  const [open, setOpen] = useState<string | null>(null);
  const [adding, setAdding] = useState<{ id: string; name: string } | null>(null);
  const data = list.data;
  if (!data) return <p className="text-sm text-text-muted">Opening payroll…</p>;

  return (
    <div className="flex flex-col gap-4">
      {data.employees.length === 0 && !adding ? (
        <section className="rounded-lg border border-dashed border-border bg-surface p-6 text-center">
          <UserRound aria-hidden className="mx-auto h-8 w-8 text-brand" />
          <p className="mt-2 font-semibold">Nobody is on the payroll yet</p>
          <p className="text-sm text-text-muted">
            Add people from your staff list. You need their pay, ID number (or date of birth), tax
            number and bank account.
          </p>
        </section>
      ) : null}
      {data.employees.length > 0 ? (
        <div className="overflow-x-auto rounded-lg border border-border bg-surface">
          <table className="w-full text-sm">
            <thead className="text-left text-xs text-text-muted">
              <tr>
                <th className="px-3 py-2 font-normal">Person</th>
                <th className="px-3 font-normal">Pay</th>
                <th className="hidden px-3 font-normal sm:table-cell">Paid</th>
                <th className="px-3 font-normal">Still needed</th>
              </tr>
            </thead>
            <tbody>
              {data.employees.map((e) => (
                <tr
                  key={e.id}
                  className={`cursor-pointer border-t border-border hover:bg-background ${open === e.id ? 'bg-brand/5' : ''}`}
                  onClick={() => setOpen(open === e.id ? null : e.id)}
                >
                  <td className="px-3 py-2">
                    <button
                      type="button"
                      className="text-left font-semibold underline-offset-2 hover:underline"
                    >
                      {e.name}
                    </button>
                    <span className="block text-xs text-text-muted">
                      {e.employee_number} · {e.job_title}
                    </span>
                  </td>
                  <td className="whitespace-nowrap px-3 tabular-nums">{payLine(e, money)}</td>
                  <td className="hidden px-3 capitalize sm:table-cell">{e.frequency}</td>
                  <td className="px-3">
                    {e.missing.length === 0 ? (
                      <span className="text-emerald-800">Ready</span>
                    ) : (
                      <span className="flex items-center gap-1 text-amber-900">
                        <CircleAlert aria-hidden className="h-4 w-4" /> {e.missing.join(', ')}
                      </span>
                    )}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      ) : null}

      {open ? (
        <EmployeePanel key={open} id={open} companyId={companyId} onClose={() => setOpen(null)} />
      ) : null}

      {adding ? (
        <PayForm
          companyId={companyId}
          title={`Put ${adding.name} on the payroll`}
          staffRecordId={adding.id}
          onDone={() => setAdding(null)}
        />
      ) : data.not_on_payroll.length > 0 ? (
        <section className="rounded-lg border border-border bg-surface p-4">
          <h2 className="font-semibold">Staff not on the payroll</h2>
          <ul className="mt-2 flex flex-wrap gap-2">
            {data.not_on_payroll.map((s) => (
              <li key={s.id}>
                <button
                  type="button"
                  onClick={() => {
                    setOpen(null);
                    setAdding(s);
                  }}
                  className="inline-flex min-h-10 items-center gap-1.5 rounded-full border border-border px-3 text-sm hover:bg-background"
                >
                  <Plus aria-hidden className="h-4 w-4 text-brand" /> {s.name}
                  <span className="text-xs text-text-muted">{s.job_title}</span>
                </button>
              </li>
            ))}
          </ul>
        </section>
      ) : null}
    </div>
  );
}

function EmployeePanel({
  id,
  companyId,
  onClose,
}: {
  id: string;
  companyId: string;
  onClose: () => void;
}) {
  const e = usePayEmployee(id);
  if (!e.data) return <p className="text-sm text-text-muted">Opening…</p>;
  return (
    <div className="flex flex-col gap-4">
      <PayForm
        companyId={companyId}
        title={`${e.data.name}’s pay`}
        employee={e.data}
        onDone={onClose}
      />
      <RegularItems companyId={companyId} employee={e.data} />
      <PayslipPreview companyId={companyId} employee={e.data} />
    </div>
  );
}

/** Pay details: adding someone, or changing them. Sensitive numbers are never shown back, only their last digits. */
function PayForm({
  companyId,
  title,
  employee,
  staffRecordId,
  onDone,
}: {
  companyId: string;
  title: string;
  employee?: PayEmployee;
  staffRecordId?: string;
  onDone: () => void;
}) {
  const queryClient = useQueryClient();
  const form = useSubmit();
  const [basis, setBasis] = useState(employee?.basis ?? 'salary');
  const [frequency, setFrequency] = useState(employee?.frequency ?? 'monthly');
  const [salary, setSalary] = useState(rands(employee?.salary_minor));
  const [rate, setRate] = useState(rands(employee?.hourly_rate_minor));
  const [hours, setHours] = useState(String(employee?.hours_per_week ?? 45));
  const [idNumber, setIdNumber] = useState('');
  const [dob, setDob] = useState(employee?.id_last4 ? '' : (employee?.date_of_birth ?? ''));
  const [tax, setTax] = useState('');
  const [medical, setMedical] = useState(String(employee?.medical_members ?? 0));
  const [bank, setBank] = useState(employee?.bank ?? '');
  const [account, setAccount] = useState('');
  const [accountType, setAccountType] = useState(employee?.bank_account_type ?? 'cheque');
  const [street, setStreet] = useState('');
  const [suburb, setSuburb] = useState(employee?.home_suburb ?? '');
  const [city, setCity] = useState(employee?.home_city ?? '');
  const [postal, setPostal] = useState(employee?.home_postal_code ?? '');

  async function save(ev: React.FormEvent) {
    ev.preventDefault();
    const body = {
      basis,
      frequency,
      salary_minor: basis === 'salary' ? toMinor(salary) : null,
      hourly_rate_minor: basis === 'hourly' ? toMinor(rate) : null,
      hours_per_week: Number(hours),
      medical_members: Number(medical),
      ...(idNumber ? { id_number: idNumber } : {}),
      ...(dob && !idNumber ? { date_of_birth: dob } : {}),
      ...(tax ? { tax_number: tax } : {}),
      ...(bank ? { bank, bank_account_type: accountType } : {}),
      ...(account ? { bank_account: account } : {}),
      ...(street ? { home_street: street } : {}),
      ...(suburb ? { home_suburb: suburb } : {}),
      ...(city ? { home_city: city } : {}),
      ...(postal ? { home_postal_code: postal } : {}),
    };
    const r = await form.run(() =>
      employee
        ? sendJson('PUT', `payroll/employees/${employee.id}`, body)
        : sendJson('POST', 'payroll/employees', {
            ...body,
            company_id: companyId,
            staff_record_id: staffRecordId,
          }),
    );
    if (r === undefined) return;
    void queryClient.invalidateQueries({ queryKey: ['pay-employees', companyId] });
    void queryClient.invalidateQueries({ queryKey: ['pay-employee'] });
    if (!employee) onDone();
  }

  const kept = (has: boolean, last4: string | null) =>
    has ? (
      <span className="flex items-center gap-1 text-xs text-text-muted">
        <Lock aria-hidden className="h-3 w-3" /> On file{last4 ? ` (ends ${last4})` : ''}. Type a
        new one to change it.
      </span>
    ) : null;

  return (
    <form
      onSubmit={(ev) => void save(ev)}
      className="rounded-lg border border-border bg-surface p-4"
    >
      <div className="flex items-start justify-between gap-3">
        <h2 className="text-base font-semibold">{title}</h2>
        <button type="button" onClick={onDone} className="text-sm underline">
          Close
        </button>
      </div>

      <fieldset className="mt-3 grid gap-3 sm:grid-cols-4">
        <legend className="mb-1 text-sm font-semibold">Pay</legend>
        <label className="flex flex-col gap-1 text-sm">
          <span className="text-xs text-text-muted">Paid by</span>
          <select
            value={basis}
            onChange={(ev) => setBasis(ev.target.value as 'salary' | 'hourly')}
            className={field}
          >
            <option value="salary">Monthly salary</option>
            <option value="hourly">The hour</option>
          </select>
        </label>
        {basis === 'salary' ? (
          <label className="flex flex-col gap-1 text-sm">
            <span className="text-xs text-text-muted">Salary a month (R)</span>
            <input
              inputMode="decimal"
              value={salary}
              onChange={(ev) => setSalary(ev.target.value)}
              className={field}
              required
            />
          </label>
        ) : (
          <label className="flex flex-col gap-1 text-sm">
            <span className="text-xs text-text-muted">Rate an hour (R)</span>
            <input
              inputMode="decimal"
              value={rate}
              onChange={(ev) => setRate(ev.target.value)}
              className={field}
              required
            />
          </label>
        )}
        <label className="flex flex-col gap-1 text-sm">
          <span className="text-xs text-text-muted">How often</span>
          <select
            value={frequency}
            onChange={(ev) => setFrequency(ev.target.value as PayEmployee['frequency'])}
            className={field}
          >
            <option value="monthly">Monthly</option>
            <option value="fortnightly">Every two weeks</option>
            <option value="weekly">Weekly</option>
          </select>
        </label>
        <label className="flex flex-col gap-1 text-sm">
          <span className="text-xs text-text-muted">Normal hours a week</span>
          <input
            type="number"
            min={1}
            max={80}
            value={hours}
            onChange={(ev) => setHours(ev.target.value)}
            className={field}
          />
        </label>
      </fieldset>

      <fieldset className="mt-4 grid gap-3 sm:grid-cols-4">
        <legend className="mb-1 text-sm font-semibold">For SARS</legend>
        <label className="flex flex-col gap-1 text-sm sm:col-span-2">
          <span className="text-xs text-text-muted">ID number</span>
          <input
            inputMode="numeric"
            autoComplete="off"
            value={idNumber}
            onChange={(ev) => setIdNumber(ev.target.value)}
            className={field}
            placeholder={employee?.id_last4 ? `•••••••••${employee.id_last4}` : '13 digits'}
          />
          {kept(Boolean(employee?.id_last4), employee?.id_last4 ?? null)}
        </label>
        {!idNumber && !employee?.id_last4 ? (
          <label className="flex flex-col gap-1 text-sm">
            <span className="text-xs text-text-muted">Or date of birth</span>
            <input
              type="date"
              value={dob}
              onChange={(ev) => setDob(ev.target.value)}
              className={field}
            />
          </label>
        ) : null}
        <label className="flex flex-col gap-1 text-sm">
          <span className="text-xs text-text-muted">Income tax number</span>
          <input
            inputMode="numeric"
            autoComplete="off"
            value={tax}
            onChange={(ev) => setTax(ev.target.value)}
            className={field}
            placeholder={employee?.has_tax_number ? '••••••••••' : '10 digits'}
          />
          {kept(Boolean(employee?.has_tax_number), null)}
        </label>
        <label className="flex flex-col gap-1 text-sm">
          <span className="text-xs text-text-muted">On a medical scheme</span>
          <select value={medical} onChange={(ev) => setMedical(ev.target.value)} className={field}>
            <option value="0">No</option>
            <option value="1">Just them</option>
            <option value="2">Them and 1 dependant</option>
            {[3, 4, 5, 6, 7].map((n) => (
              <option key={n} value={n}>
                Them and {n - 1} dependants
              </option>
            ))}
          </select>
        </label>
      </fieldset>

      <fieldset className="mt-4 grid gap-3 sm:grid-cols-4">
        <legend className="mb-1 text-sm font-semibold">Paid into</legend>
        <label className="flex flex-col gap-1 text-sm">
          <span className="text-xs text-text-muted">Bank</span>
          <select value={bank} onChange={(ev) => setBank(ev.target.value)} className={field}>
            <option value="">Choose</option>
            {Object.entries(banks).map(([k, v]) => (
              <option key={k} value={k}>
                {v}
              </option>
            ))}
          </select>
        </label>
        <label className="flex flex-col gap-1 text-sm sm:col-span-2">
          <span className="text-xs text-text-muted">Account number</span>
          <input
            inputMode="numeric"
            autoComplete="off"
            value={account}
            onChange={(ev) => setAccount(ev.target.value)}
            className={field}
            placeholder={employee?.bank_last4 ? `••••${employee.bank_last4}` : ''}
          />
          {kept(Boolean(employee?.bank_last4), employee?.bank_last4 ?? null)}
        </label>
        <label className="flex flex-col gap-1 text-sm">
          <span className="text-xs text-text-muted">Account type</span>
          <select
            value={accountType}
            onChange={(ev) => setAccountType(ev.target.value)}
            className={field}
          >
            <option value="cheque">Cheque / current</option>
            <option value="savings">Savings</option>
            <option value="transmission">Transmission</option>
          </select>
        </label>
      </fieldset>

      <fieldset className="mt-4 grid gap-3 sm:grid-cols-4">
        <legend className="mb-1 text-sm font-semibold">
          Home address{' '}
          <span className="font-normal text-text-muted">(SARS needs it on the IRP5)</span>
        </legend>
        <label className="flex flex-col gap-1 text-sm sm:col-span-2">
          <span className="text-xs text-text-muted">Street</span>
          <input
            value={street}
            onChange={(ev) => setStreet(ev.target.value)}
            maxLength={26}
            placeholder={employee?.has_home_address ? 'On file. Type a new one to change it.' : ''}
            className={field}
          />
        </label>
        <label className="flex flex-col gap-1 text-sm">
          <span className="text-xs text-text-muted">Suburb</span>
          <input
            value={suburb}
            onChange={(ev) => setSuburb(ev.target.value)}
            maxLength={33}
            className={field}
          />
        </label>
        <label className="flex flex-col gap-1 text-sm">
          <span className="text-xs text-text-muted">City or town</span>
          <input
            value={city}
            onChange={(ev) => setCity(ev.target.value)}
            maxLength={21}
            className={field}
          />
        </label>
        <label className="flex flex-col gap-1 text-sm">
          <span className="text-xs text-text-muted">Postal code</span>
          <input
            inputMode="numeric"
            value={postal}
            onChange={(ev) => setPostal(ev.target.value)}
            maxLength={4}
            className={field}
          />
        </label>
      </fieldset>

      <div className="mt-4 flex flex-wrap items-center gap-3">
        <button
          type="submit"
          disabled={form.busy}
          className="min-h-10 rounded-md bg-brand px-4 text-sm font-semibold text-white disabled:opacity-60"
        >
          {employee ? 'Save pay details' : 'Put on the payroll'}
        </button>
        <span className="flex items-center gap-1 text-xs text-text-muted">
          <Lock aria-hidden className="h-3 w-3" /> ID, tax and bank numbers are kept encrypted and
          only shown by their last digits.
        </span>
      </div>
      <FormMessage message={form.message} />
    </form>
  );
}

/** Someone's regular earnings and deductions, each period (Sprint 37A). */
function RegularItems({ companyId, employee }: { companyId: string; employee: PayEmployee }) {
  const items = usePayItems(companyId);
  const queryClient = useQueryClient();
  const form = useSubmit();
  const [rows, setRows] = useState(() =>
    (employee.items ?? []).map((i) => ({
      item_id: i.item_id,
      value: i.percent_bp !== null ? String(i.percent_bp / 100) : rands(i.amount_minor),
    })),
  );
  const [saved, setSaved] = useState(false);
  const catalogue = (items.data ?? []).filter((i) => i.key !== 'basic' && !i.archived);
  const byId = Object.fromEntries(catalogue.map((i) => [i.id, i]));
  const unused = catalogue.filter((i) => !rows.some((r) => r.item_id === i.id));

  async function save() {
    setSaved(false);
    const r = await form.run(() =>
      sendJson('PUT', `payroll/employees/${employee.id}/items`, {
        items: rows.map((row) => {
          const percent = byId[row.item_id]?.calc === 'percent';
          return {
            item_id: row.item_id,
            amount_minor: percent ? null : toMinor(row.value),
            percent_bp: percent ? Math.round(Number(row.value.replace(',', '.')) * 100) : null,
          };
        }),
      }),
    );
    if (r === undefined) return;
    setSaved(true);
    void queryClient.invalidateQueries({ queryKey: ['pay-employee', employee.id] });
    void queryClient.invalidateQueries({ queryKey: ['payslip-preview', employee.id] });
  }

  const groups: { kind: 'earning' | 'deduction' | 'employer'; label: string }[] = [
    { kind: 'earning', label: 'Earnings' },
    { kind: 'deduction', label: 'Deductions' },
    { kind: 'employer', label: 'Paid by the company' },
  ];

  return (
    <section className="rounded-lg border border-border bg-surface p-4">
      <h2 className="text-base font-semibold">Every pay day, as well as basic pay</h2>
      <p className="text-sm text-text-muted">
        Once-off amounts, overtime and bonuses are added on the pay run.
      </p>
      <div className="mt-3 grid gap-4 sm:grid-cols-3">
        {groups.map((g) => (
          <div key={g.kind}>
            <h3 className="text-xs font-semibold uppercase tracking-wide text-text-muted">
              {g.label}
            </h3>
            <ul className="mt-1 flex flex-col gap-2">
              {rows
                .map((r, n) => ({ ...r, n }))
                .filter((r) => byId[r.item_id]?.kind === g.kind)
                .map((r) => {
                  const it = byId[r.item_id]!;
                  return (
                    <li key={r.item_id} className="flex items-center gap-2 text-sm">
                      <span className="min-w-0 flex-1">{it.name}</span>
                      <label className="flex items-center gap-1">
                        <span className="sr-only">{it.name}</span>
                        {it.calc === 'percent' ? null : (
                          <span className="text-xs text-text-muted">R</span>
                        )}
                        <input
                          inputMode="decimal"
                          aria-label={`${it.name} ${it.calc === 'percent' ? 'percent of basic' : 'amount'}`}
                          value={r.value}
                          onChange={(ev) =>
                            setRows(
                              rows.map((x, i) =>
                                i === r.n ? { ...x, value: ev.target.value } : x,
                              ),
                            )
                          }
                          className="min-h-9 w-24 rounded-md border border-border bg-surface px-2 text-right"
                        />
                        {it.calc === 'percent' ? (
                          <span className="text-xs text-text-muted">% of basic</span>
                        ) : null}
                      </label>
                      <button
                        type="button"
                        aria-label={`Remove ${it.name}`}
                        onClick={() => setRows(rows.filter((_, i) => i !== r.n))}
                        className="text-text-muted hover:text-text"
                      >
                        ×
                      </button>
                    </li>
                  );
                })}
            </ul>
            {unused.some((i) => i.kind === g.kind) ? (
              <select
                aria-label={`Add to ${g.label.toLowerCase()}`}
                value=""
                onChange={(ev) =>
                  ev.target.value && setRows([...rows, { item_id: ev.target.value, value: '' }])
                }
                className="mt-2 min-h-9 w-full rounded-md border border-dashed border-border bg-surface px-2 text-sm text-text-muted"
              >
                <option value="">+ Add</option>
                {unused
                  .filter((i) => i.kind === g.kind)
                  .map((i) => (
                    <option key={i.id} value={i.id}>
                      {i.name}
                    </option>
                  ))}
              </select>
            ) : null}
          </div>
        ))}
      </div>
      <div className="mt-4 flex items-center gap-3">
        <button
          type="button"
          onClick={() => void save()}
          disabled={form.busy}
          className="min-h-10 rounded-md border border-border px-4 text-sm font-semibold hover:bg-background"
        >
          Save earnings and deductions
        </button>
        {saved ? (
          <span role="status" className="text-sm text-emerald-800">
            Saved.
          </span>
        ) : null}
      </div>
      <FormMessage message={form.message} />
    </section>
  );
}

import { useState } from 'react';
import { Link, useNavigate } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import { FileText, PiggyBank, Settings2 } from 'lucide-react';
import { Button } from '../../components/ui';
import { useMe } from '../../lib/api';
import {
  billingWords,
  rand,
  stateWords,
  useJobCost,
  type BillingMode,
  type JobCost as Cost,
} from '../../lib/costing';
import { useSubmit } from '../../lib/forms';
import { companiesWhere } from '../../lib/permissions';
import { parseRand } from '../../lib/purchasing';
import { sendJson } from '../../lib/quotes';
import { hours } from '../../lib/time';
import { FormMessage } from '../auth/AuthLayout';

/**
 * Cost against budget on a job or project (Sprint 24C): labour from
 * timesheets plus purchases, a bar that turns amber then red, and billable
 * hours to a draft invoice in one press.
 */
export function JobCost({ job }: { job: { id: string; company_id: string } }) {
  const me = useMe();
  const can = companiesWhere(me.data, 'time.cost.view').includes(job.company_id);
  const cost = useJobCost(job.id, can);
  const queryClient = useQueryClient();
  const navigate = useNavigate();
  const act = useSubmit();
  const [editing, setEditing] = useState(false);
  const [month] = useState(() => new Date().toISOString().slice(0, 7));
  const c = cost.data;
  if (!can || !c) return null;
  const put = (d: Cost) => queryClient.setQueryData(['job-cost', job.id], d);
  const words = stateWords[c.state];
  const budget = c.budget?.minor ?? null;
  const scale = Math.max(budget ?? 0, c.forecast_minor, 1);
  const pct = (m: number) => `${Math.min(100, (m / scale) * 100)}%`;

  const mode = c.billing?.mode ?? 'hourly';
  const feeBilled =
    mode === 'fixed'
      ? Boolean(c.billing?.fixed_billed)
      : mode === 'retainer'
        ? (c.billing?.retainer_through ?? '') >= month
        : false;
  const canBill = c.can.invoice && (mode === 'hourly' ? c.billable.minutes > 0 : !feeBilled);

  async function bill() {
    // "Bill this job" (Sprint 27A): the way it's billed, in one step.
    const r = await act.run(() =>
      sendJson<{ data: { invoice_id: string } }>('POST', `time/jobs/${job.id}/bill`, {}),
    );
    if (r) {
      void queryClient.invalidateQueries({ queryKey: ['job-cost', job.id] });
      navigate(`/invoices/${r.data.invoice_id}`);
    }
  }

  return (
    <section
      aria-label="Cost and budget"
      className="flex flex-col gap-3 rounded-xl border border-border bg-surface p-4 shadow-sm"
    >
      <div className="flex flex-wrap items-center gap-3">
        <PiggyBank aria-hidden className="h-5 w-5 text-brand" />
        <h2 className="flex-1 font-semibold">
          Cost{' '}
          {c.jobs > 1 ? (
            <span className="font-normal text-text-muted">
              · this project and its {c.jobs - 1} jobs
            </span>
          ) : null}
        </h2>
        <span className={`rounded-full px-2.5 py-1 text-xs font-semibold ${words.chip}`}>
          {c.state === 'none'
            ? 'No budget yet'
            : `${words.label} · ${Math.max(c.used_percent ?? 0, c.hours_percent ?? 0)}%`}
        </span>
        <Button type="button" variant="ghost" onClick={() => setEditing((e) => !e)}>
          {c.budget ? 'Change budget' : 'Set a budget'}
        </Button>
      </div>

      {editing ? (
        <BudgetForm jobId={job.id} cost={c} onDone={(d) => (d && put(d), setEditing(false))} />
      ) : null}

      <div>
        <div className="flex items-baseline justify-between text-sm">
          <span>
            <strong className="text-lg">{rand(c.total_minor)}</strong> spent
            {c.purchases.committed_minor ? (
              <span className="text-text-muted">
                {' '}
                · {rand(c.purchases.committed_minor)} more on order
              </span>
            ) : null}
          </span>
          {budget !== null ? <span className="text-text-muted">of {rand(budget)}</span> : null}
        </div>
        <div
          className="relative mt-1.5 flex h-3 overflow-hidden rounded-full bg-border"
          role="img"
          aria-label={`Labour ${rand(c.labour.minor)}, parts ${rand(c.parts?.minor ?? 0)}, purchases ${rand(c.purchases.spent_minor)}, on order ${rand(c.purchases.committed_minor)}${budget !== null ? `, budget ${rand(budget)}` : ''}`}
        >
          <span
            className={`${c.state === 'none' ? 'bg-brand' : words.bar}`}
            style={{ width: pct(c.labour.minor) }}
          />
          <span
            className={`${c.state === 'none' ? 'bg-brand' : words.bar} ml-0.5 opacity-85`}
            style={{ width: pct(c.parts?.minor ?? 0) }}
          />
          <span
            className={`${c.state === 'none' ? 'bg-brand' : words.bar} ml-0.5 opacity-70`}
            style={{ width: pct(c.purchases.spent_minor) }}
          />
          <span
            className={`ml-0.5 opacity-40 ${c.state === 'none' ? 'bg-brand' : words.bar}`}
            style={{
              width: pct(c.purchases.committed_minor),
              backgroundImage:
                'repeating-linear-gradient(45deg, rgba(255,255,255,.6) 0 3px, transparent 3px 6px)',
            }}
          />
          {budget !== null && c.forecast_minor > budget ? (
            <span
              className="absolute inset-y-0 w-0.5 bg-text"
              style={{ left: pct(budget) }}
              aria-hidden
            />
          ) : null}
        </div>
        <dl className="mt-2 flex flex-wrap gap-x-5 gap-y-1 text-xs text-text-muted">
          <div className="flex items-center gap-1">
            <span
              aria-hidden
              className={`h-2.5 w-2.5 rounded-sm ${c.state === 'none' ? 'bg-brand' : words.bar}`}
            />
            <dt className="inline">Labour </dt>
            <dd className="inline font-semibold text-text">{rand(c.labour.minor)}</dd> (
            {hours(c.labour.minutes)})
          </div>
          {c.parts?.minor ? (
            <div className="flex items-center gap-1">
              <span
                aria-hidden
                className={`h-2.5 w-2.5 rounded-sm opacity-85 ${c.state === 'none' ? 'bg-brand' : words.bar}`}
              />
              <dt className="inline">Parts from stock </dt>
              <dd className="inline font-semibold text-text">{rand(c.parts.minor)}</dd>
            </div>
          ) : null}
          <div className="flex items-center gap-1">
            <span
              aria-hidden
              className={`h-2.5 w-2.5 rounded-sm opacity-70 ${c.state === 'none' ? 'bg-brand' : words.bar}`}
            />
            <dt className="inline">Purchases </dt>
            <dd className="inline font-semibold text-text">{rand(c.purchases.spent_minor)}</dd>
          </div>
          <div className="flex items-center gap-1">
            <span
              aria-hidden
              className={`h-2.5 w-2.5 rounded-sm opacity-40 ${c.state === 'none' ? 'bg-brand' : words.bar}`}
            />
            <dt className="inline">On order </dt>
            <dd className="inline font-semibold text-text">{rand(c.purchases.committed_minor)}</dd>
          </div>
          {c.budget?.minutes ? (
            <div>
              <dt className="inline">Hours </dt>
              <dd className="inline font-semibold text-text">
                {hours(c.labour.minutes)} of {hours(c.budget.minutes)} ({c.hours_percent}%)
              </dd>
            </div>
          ) : null}
        </dl>
        {c.state === 'red' && budget !== null ? (
          <p className="mt-2 rounded-md bg-red-50 px-3 py-2 text-sm text-red-900">
            {c.forecast_minor > budget
              ? `Over by ${rand(c.forecast_minor - budget)} with what's on order.`
              : 'Hours are over the budget.'}{' '}
            Talk to the client about extra work, or change the budget if the plan changed.
          </p>
        ) : null}
        {c.labour.missing_rates ? (
          <p className="mt-1 text-xs text-amber-800">
            Some hours have no cost rate, so labour is shown low.{' '}
            {c.can.rates ? (
              <Link to="/time/rates" className="font-semibold underline">
                Set rates
              </Link>
            ) : (
              'Ask finance to set rates.'
            )}
          </p>
        ) : null}
      </div>

      {c.client || c.billable.minutes ? (
        <div className="flex flex-wrap items-center gap-3 border-t border-border pt-3">
          <BillingChoice
            job={job.id}
            billing={c.billing}
            canChange={c.can.rates || c.can.invoice}
            onSaved={put}
          />
          <span className="flex-1 text-sm">
            {mode !== 'hourly' ? (
              feeBilled ? (
                <span className="text-text-muted">
                  {mode === 'fixed'
                    ? 'The fixed fee is on an invoice.'
                    : 'This month’s retainer is on an invoice.'}
                </span>
              ) : (
                <>
                  <strong>{rand(c.billing?.fee_minor ?? 0)}</strong>{' '}
                  {mode === 'fixed'
                    ? 'fixed fee, not billed yet'
                    : 'retainer for this month, not billed yet'}
                  {c.billable.minutes ? ` · covers ${hours(c.billable.minutes)} worked` : ''}
                </>
              )
            ) : c.billable.minutes ? (
              <>
                <strong>{hours(c.billable.minutes)}</strong> billable, not invoiced yet
                {c.billable.missing_rates ? '' : ` · ${rand(c.billable.minor)}`}
              </>
            ) : (
              <span className="text-text-muted">
                No billable hours waiting to be invoiced
                {c.invoiced_minutes ? ` · ${hours(c.invoiced_minutes)} already invoiced` : ''}.
              </span>
            )}
          </span>
          {canBill ? (
            <Button type="button" onClick={() => void bill()} loading={act.busy}>
              <FileText aria-hidden className="h-4 w-4" /> Bill this{' '}
              {mode === 'retainer' ? 'month' : 'job'}
            </Button>
          ) : null}
          {c.can.rates ? (
            <Link
              to="/time/rates"
              className="inline-flex items-center gap-1 text-sm text-text-muted underline"
            >
              <Settings2 aria-hidden className="h-4 w-4" /> Rates
            </Link>
          ) : null}
        </div>
      ) : null}
      <FormMessage message={act.message} />
    </section>
  );
}

/** By the hour, a fixed fee or a monthly retainer (Sprint 27A). */
function BillingChoice({
  job,
  billing,
  canChange,
  onSaved,
}: {
  job: string;
  billing: Cost['billing'];
  canChange: boolean;
  onSaved: (c: Cost) => void;
}) {
  const act = useSubmit();
  const [mode, setMode] = useState<BillingMode>(billing?.mode ?? 'hourly');
  const [fee, setFee] = useState(billing?.fee_minor ? String(billing.fee_minor / 100) : '');
  const changed =
    mode !== (billing?.mode ?? 'hourly') ||
    (mode !== 'hourly' && Math.round(Number(fee) * 100) !== (billing?.fee_minor ?? 0));
  async function save() {
    const r = await act.run(() =>
      sendJson<{ data: Cost }>('PUT', `time/jobs/${job}/billing`, {
        billing: mode,
        fee_minor: mode === 'hourly' ? null : Math.round(Number(fee) * 100),
      }),
    );
    if (r) onSaved(r.data);
  }
  if (!canChange)
    return (
      <span className="text-sm text-text-muted">{billingWords[billing?.mode ?? 'hourly']}</span>
    );
  return (
    <div className="flex w-full flex-wrap items-end gap-2">
      <label className="flex flex-col gap-1 text-sm font-medium">
        Billed
        <select
          value={mode}
          onChange={(e) => setMode(e.target.value as BillingMode)}
          className="min-h-10 rounded-md border border-border bg-background px-2"
        >
          {(Object.keys(billingWords) as BillingMode[]).map((m) => (
            <option key={m} value={m}>
              {billingWords[m]}
            </option>
          ))}
        </select>
      </label>
      {mode !== 'hourly' ? (
        <label className="flex flex-col gap-1 text-sm font-medium">
          {mode === 'fixed' ? 'Fee (R, before VAT)' : 'Each month (R, before VAT)'}
          <input
            inputMode="decimal"
            value={fee}
            onChange={(e) => setFee(e.target.value.replace(/[^0-9.]/g, ''))}
            className="min-h-10 w-36 rounded-md border border-border bg-background px-2"
          />
        </label>
      ) : null}
      {changed ? (
        <Button type="button" variant="secondary" onClick={() => void save()} loading={act.busy}>
          Save
        </Button>
      ) : null}
      <FormMessage message={act.message ?? Object.values(act.fieldErrors)[0]} />
    </div>
  );
}

function BudgetForm({
  jobId,
  cost,
  onDone,
}: {
  jobId: string;
  cost: Cost;
  onDone: (d?: Cost) => void;
}) {
  const save = useSubmit();
  const [money, setMoney] = useState(
    cost.budget?.minor != null ? String(cost.budget.minor / 100) : '',
  );
  const [hrs, setHrs] = useState(
    cost.budget?.minutes != null ? String(cost.budget.minutes / 60) : '',
  );
  const [warn, setWarn] = useState(String(cost.budget?.alert_percent ?? 80));
  const input = 'min-h-11 rounded-md border border-border bg-background px-3';
  async function submit() {
    const minor = money.trim() === '' ? null : parseRand(money);
    if (minor === null && money.trim() !== '') return;
    const r = await save.run(() =>
      sendJson<{ data: Cost }>('PUT', `time/jobs/${jobId}/budget`, {
        budget_minor: minor,
        budget_minutes: hrs.trim() === '' ? null : Math.round(Number(hrs.replace(',', '.')) * 60),
        alert_percent: Number(warn),
      }),
    );
    if (r) onDone(r.data);
  }
  return (
    <div className="grid gap-3 rounded-lg bg-background p-3 sm:grid-cols-[1fr_1fr_1fr_auto] sm:items-end">
      <label className="flex flex-col gap-1 text-sm font-medium">
        Budget in rand
        <input
          value={money}
          onChange={(e) => setMoney(e.target.value)}
          inputMode="decimal"
          placeholder="e.g. 25 000"
          className={input}
        />
      </label>
      <label className="flex flex-col gap-1 text-sm font-medium">
        Hours (optional)
        <input
          value={hrs}
          onChange={(e) => setHrs(e.target.value)}
          inputMode="decimal"
          placeholder="e.g. 60"
          className={input}
        />
      </label>
      <label className="flex flex-col gap-1 text-sm font-medium">
        Warn me at
        <select value={warn} onChange={(e) => setWarn(e.target.value)} className={input}>
          {[70, 75, 80, 85, 90].map((p) => (
            <option key={p} value={p}>
              {p}% used
            </option>
          ))}
        </select>
      </label>
      <div className="flex gap-2">
        <Button type="button" onClick={() => void submit()} loading={save.busy}>
          Save
        </Button>
        <Button type="button" variant="ghost" onClick={() => onDone()}>
          Cancel
        </Button>
      </div>
      <p className="text-xs text-text-muted sm:col-span-4">
        Labour, purchases and what's still on order count against the budget. The job's owner gets
        an email and a phone message at the warning and when it goes over.
      </p>
      <div className="sm:col-span-4">
        <FormMessage message={save.message} />
      </div>
    </div>
  );
}

import { useEffect, useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import {
  ArrowLeft,
  BookCheck,
  CalendarClock,
  ChevronDown,
  CircleAlert,
  CircleCheck,
  Download,
  Landmark,
  Lock,
  Play,
  RefreshCw,
  Trash2,
  TriangleAlert,
  UserCheck,
  Users,
  Undo2,
} from 'lucide-react';
import { longDate } from '../../lib/accounting';
import { downloadFrom } from '../../lib/download';
import { BankPayments } from './BankPayments';
import { useSubmit } from '../../lib/forms';
import {
  emp201Due,
  frequencyLabels,
  nextPayDay,
  payslipFileName,
  sortIssues,
  timeSummary,
  toMinor,
  usePayEmployees,
  usePayItems,
  usePayRun,
  usePayRuns,
  usePaySettings,
  type PayFrequency,
  type PayRun,
  type PayRunLine,
} from '../../lib/payroll';
import { money, sendJson } from '../../lib/quotes';
import { FormMessage } from '../auth/AuthLayout';
import { FieldError } from '../../components/ui';
import { PayslipBreakdown } from './PayslipBreakdown';
import { confirmAction } from '../../lib/confirm';

const field = 'min-h-10 rounded-md border border-border bg-surface px-2 text-sm';

/**
 * Pay runs (Sprint 37C, ADR-0104): start one for a pay date, check each
 * payslip (hours, overtime, once-off amounts), sort out what's flagged,
 * finalise. Finalising locks the payslips, posts the books and tells people
 * their payslip is ready.
 */
export function PayRuns({ companyId }: { companyId: string }) {
  const [open, setOpen] = useState<string | null>(() =>
    new URLSearchParams(window.location.search).get('run'),
  );
  if (open) return <RunDetail runId={open} onBack={() => setOpen(null)} />;
  return <RunList companyId={companyId} onOpen={setOpen} />;
}

function RunList({ companyId, onOpen }: { companyId: string; onOpen: (id: string) => void }) {
  const runs = usePayRuns(companyId);
  const list = runs.data ?? [];
  return (
    <div className="flex flex-col gap-4">
      <StartRun companyId={companyId} onStarted={onOpen} first={runs.isSuccess && !list.length} />
      {list.length > 0 ? (
        <section className="rounded-lg border border-border bg-surface">
          <h2 className="border-b border-border px-4 py-3 text-base font-semibold">Pay runs</h2>
          <ul>
            {list.map((r) => (
              <li key={r.id} className="border-b border-border/60 last:border-b-0">
                <button
                  type="button"
                  onClick={() => onOpen(r.id)}
                  className="flex w-full flex-wrap items-center gap-x-4 gap-y-1 px-4 py-3 text-left hover:bg-background"
                >
                  <span className="min-w-0 flex-1">
                    <span className="block font-medium">{r.label}</span>
                    <span className="block text-xs text-text-muted">
                      {frequencyLabels[r.frequency]} · paid {longDate(r.pay_date)} · {r.people}{' '}
                      {r.people === 1 ? 'person' : 'people'}
                    </span>
                  </span>
                  <StatusChip status={r.status} number={r.number} approval={r.approval} />
                  <span className="w-32 text-right tabular-nums">
                    <span className="block font-semibold">{money(r.net_minor)}</span>
                    <span className="block text-xs text-text-muted">take-home</span>
                  </span>
                </button>
              </li>
            ))}
          </ul>
        </section>
      ) : null}
    </div>
  );
}

function StatusChip({
  status,
  number,
  approval = null,
}: {
  status: 'draft' | 'finalised';
  number: number | null;
  approval?: PayRun['approval'];
}) {
  if (status === 'draft' && approval) {
    const look = {
      waiting: ['bg-sky-100 text-sky-900', 'Waiting for approval'],
      approved: ['bg-emerald-100 text-emerald-900', 'Approved'],
      declined: ['bg-red-100 text-red-900', 'Not approved'],
    }[approval];
    return (
      <span className={`rounded-full px-2.5 py-0.5 text-xs font-semibold ${look[0]}`}>
        {look[1]}
      </span>
    );
  }
  return status === 'draft' ? (
    <span className="rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-semibold text-amber-900">
      Draft
    </span>
  ) : (
    <span className="flex items-center gap-1 rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-semibold text-emerald-900">
      <Lock aria-hidden className="h-3 w-3" /> Final{number ? ` · #${number}` : ''}
    </span>
  );
}

function StartRun({
  companyId,
  onStarted,
  first,
}: {
  companyId: string;
  onStarted: (id: string) => void;
  first: boolean;
}) {
  const people = usePayEmployees(companyId);
  const settings = usePaySettings(companyId);
  const active = (people.data?.employees ?? []).filter((p) => p.status === 'active');
  const counts = active.reduce<Partial<Record<PayFrequency, number>>>((c, p) => {
    c[p.frequency] = (c[p.frequency] ?? 0) + 1;
    return c;
  }, {});
  const frequencies = (Object.keys(frequencyLabels) as PayFrequency[]).filter((f) => counts[f]);
  const [frequency, setFrequency] = useState<PayFrequency | null>(null);
  const chosen = frequency ?? frequencies[0] ?? 'monthly';
  const suggested =
    chosen === 'monthly' ? nextPayDay(settings.data?.pay_day ?? 25) : nextWeekday(5);
  const [date, setDate] = useState<string | null>(null);
  const payDate = date ?? suggested;
  const form = useSubmit();
  const queryClient = useQueryClient();

  async function start() {
    const r = await form.run(() =>
      sendJson<{ data: PayRun }>('POST', 'payroll/runs', {
        company_id: companyId,
        frequency: chosen,
        pay_date: payDate,
      }),
    );
    if (!r) return;
    void queryClient.invalidateQueries({ queryKey: ['pay-runs', companyId] });
    queryClient.setQueryData(['pay-run', r.data.id], r.data);
    onStarted(r.data.id);
  }

  if (people.isSuccess && active.length === 0) {
    return (
      <section className="rounded-lg border border-dashed border-border bg-surface p-6 text-center">
        <Users aria-hidden className="mx-auto h-8 w-8 text-text-muted" />
        <h2 className="mt-2 text-base font-semibold">Add people’s pay first</h2>
        <p className="text-sm text-text-muted">
          Under People, give each person a salary or an hourly rate. Then you can run payroll here.
        </p>
      </section>
    );
  }

  return (
    <section
      className={`rounded-lg border p-4 ${first ? 'border-brand/40 bg-brand/5' : 'border-border bg-surface'}`}
    >
      <h2 className="flex items-center gap-2 text-base font-semibold">
        <Play aria-hidden className="h-4 w-4 text-brand" />
        {first ? 'Run your first payroll' : 'Start a pay run'}
      </h2>
      <p className="text-sm text-text-muted">
        Everyone paid on that cycle gets a payslip worked out. Nothing is final until you say so.
      </p>
      <div className="mt-3 flex flex-wrap items-end gap-3">
        {frequencies.length > 1 ? (
          <label className="flex flex-col gap-1 text-sm">
            <span className="text-xs text-text-muted">Who</span>
            <select
              value={chosen}
              onChange={(e) => {
                setFrequency(e.target.value as PayFrequency);
                setDate(null);
              }}
              className={field}
            >
              {frequencies.map((f) => (
                <option key={f} value={f}>
                  Paid {frequencyLabels[f].toLowerCase()} ({counts[f]})
                </option>
              ))}
            </select>
          </label>
        ) : null}
        <label className="flex flex-col gap-1 text-sm">
          <span className="text-xs text-text-muted">Pay date</span>
          <input
            type="date"
            value={payDate}
            onChange={(e) => e.target.value && setDate(e.target.value)}
            className={field}
          />
        </label>
        <button
          type="button"
          onClick={() => void start()}
          disabled={form.busy || !people.isSuccess}
          className="min-h-10 rounded-md bg-brand px-4 text-sm font-semibold text-white disabled:opacity-60"
        >
          {form.busy
            ? 'Working it out…'
            : `Work out pay for ${counts[chosen] ?? 0} ${(counts[chosen] ?? 0) === 1 ? 'person' : 'people'}`}
        </button>
      </div>
      <FormMessage message={form.message} />
    </section>
  );
}

/** The next given weekday (5 = Friday) on or after today. */
function nextWeekday(day: number, today = new Date()): string {
  const d = new Date(today.getFullYear(), today.getMonth(), today.getDate());
  while (d.getDay() !== day) d.setDate(d.getDate() + 1);
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}

function RunDetail({ runId, onBack }: { runId: string; onBack: () => void }) {
  const run = usePayRun(runId);
  const r = run.data;
  const queryClient = useQueryClient();
  const form = useSubmit();
  const [confirming, setConfirming] = useState(false);
  const [openLine, setOpenLine] = useState<string | null>(null);

  useEffect(() => {
    const url = new URL(window.location.href);
    url.searchParams.set('run', runId);
    window.history.replaceState(null, '', url);
    return () => {
      const back = new URL(window.location.href);
      back.searchParams.delete('run');
      window.history.replaceState(null, '', back);
    };
  }, [runId]);

  if (!r) {
    return (
      <p className="text-sm text-text-muted">
        {run.error ? 'That pay run isn’t here.' : 'Loading…'}
      </p>
    );
  }
  const draft = r.status === 'draft';
  const issues = sortIssues(r.issues);
  const blocking = issues.some((i) => i.blocking);
  const forSars = r.paye_minor + r.uif_minor + r.sdl_minor;
  const needsApproval = Boolean(r.needs_approval);

  async function act(path: string, method: 'POST' | 'DELETE' = 'POST') {
    const res = await form.run(() => sendJson<{ data: PayRun } | null>(method, path, {}));
    if (res === undefined) return false;
    void queryClient.invalidateQueries({ queryKey: ['pay-runs', r!.company_id] });
    if (res?.data) queryClient.setQueryData(['pay-run', runId], res.data);
    return true;
  }

  return (
    <div className="flex flex-col gap-4">
      <button
        type="button"
        onClick={onBack}
        className="flex items-center gap-1 self-start text-sm text-brand hover:underline"
      >
        <ArrowLeft aria-hidden className="h-4 w-4" /> All pay runs
      </button>

      <header className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h2 className="flex flex-wrap items-center gap-2 text-xl font-bold">
            {r.label} <StatusChip status={r.status} number={r.number} approval={r.approval} />
          </h2>
          <p className="text-sm text-text-muted">
            {frequencyLabels[r.frequency]} · {longDate(r.period_start)} to {longDate(r.period_end)}{' '}
            · paid {longDate(r.pay_date)}
          </p>
        </div>
        {draft ? (
          <div className="flex flex-wrap gap-2">
            {r.approval !== 'waiting' ? (
              <button
                type="button"
                onClick={() => void act(`payroll/runs/${runId}/refresh`)}
                disabled={form.busy}
                className="flex min-h-10 items-center gap-1.5 rounded-md border border-border px-3 text-sm hover:bg-background"
              >
                <RefreshCw aria-hidden className="h-4 w-4" /> Work out again
              </button>
            ) : null}
            {r.approval === 'waiting' ? (
              <button
                type="button"
                onClick={() => void act(`payroll/runs/${runId}/approval`, 'DELETE')}
                disabled={form.busy}
                className="flex min-h-10 items-center gap-1.5 rounded-md border border-border px-3 text-sm hover:bg-background"
              >
                Take back the request
              </button>
            ) : r.approval !== 'approved' ? (
              <button
                type="button"
                onClick={() => void act(`payroll/runs/${runId}/approval`)}
                disabled={form.busy || blocking}
                className={`flex min-h-10 items-center gap-1.5 rounded-md px-3 text-sm ${needsApproval ? 'bg-brand font-semibold text-white disabled:opacity-50' : 'border border-border hover:bg-background'}`}
              >
                <UserCheck aria-hidden className="h-4 w-4" /> Ask for approval
              </button>
            ) : null}
            {!needsApproval || r.approval === 'approved' ? (
              <button
                type="button"
                onClick={() => setConfirming(true)}
                disabled={form.busy || blocking || r.approval === 'waiting'}
                title={blocking ? 'Sort out the items marked first' : undefined}
                className="flex min-h-10 items-center gap-1.5 rounded-md bg-brand px-4 text-sm font-semibold text-white disabled:opacity-50"
              >
                <Lock aria-hidden className="h-4 w-4" /> Finalise
              </button>
            ) : null}
          </div>
        ) : null}
      </header>

      <Steps draft={draft} approval={needsApproval ? (r.approval ?? 'none') : null} />
      {draft && r.approval === 'waiting' ? (
        <p className="rounded-lg bg-sky-50 p-3 text-sm text-sky-950">
          Sent for approval under your approval rules. Payslips can’t change while it waits; take
          the request back to change something.
        </p>
      ) : draft && r.approval === 'declined' ? (
        <p className="rounded-lg bg-red-50 p-3 text-sm text-red-950">
          Not approved. Check the reason under Approvals, change what’s needed, and ask again.
        </p>
      ) : null}

      <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <Tile
          icon={<Landmark aria-hidden className="h-4 w-4" />}
          label="Into staff’s banks"
          value={money(r.net_minor)}
          hint={`${r.lines.length} ${r.lines.length === 1 ? 'payslip' : 'payslips'} on ${longDate(r.pay_date)}`}
          strong
        />
        <Tile
          icon={<CalendarClock aria-hidden className="h-4 w-4" />}
          label="For SARS (EMP201)"
          value={money(forSars)}
          hint={`PAYE, UIF and SDL, due by ${longDate(emp201Due(r.pay_date))}`}
        />
        <Tile
          label="To funds"
          value={money(r.deductions_minor + r.employer_minor)}
          hint="Pension, medical aid and other deductions"
        />
        <Tile
          label="Cost to the company"
          value={money(r.cost_minor)}
          hint="Gross pay plus the company’s share"
        />
      </div>

      {issues.length > 0 && draft ? (
        <section
          aria-label="Check before paying"
          className="rounded-lg border border-amber-300 bg-amber-50 p-3"
        >
          <h3 className="text-sm font-semibold text-amber-950">Check before paying</h3>
          <ul className="mt-1 flex flex-col gap-1 text-sm">
            {issues.map((i, n) => (
              <li key={n} className="flex items-start gap-1.5">
                {i.blocking ? (
                  <CircleAlert aria-hidden className="mt-0.5 h-4 w-4 shrink-0 text-red-700" />
                ) : (
                  <TriangleAlert aria-hidden className="mt-0.5 h-4 w-4 shrink-0 text-amber-700" />
                )}
                <span>
                  <button
                    type="button"
                    onClick={() => setOpenLine(i.line_id)}
                    className="font-medium underline-offset-2 hover:underline"
                  >
                    {i.name}
                  </button>
                  : {i.message}
                </span>
              </li>
            ))}
          </ul>
        </section>
      ) : null}

      {confirming ? (
        <section
          role="dialog"
          aria-label="Finalise this pay run"
          className="rounded-lg border-2 border-brand bg-surface p-4"
        >
          <h3 className="text-base font-semibold">Finalise {r.label}?</h3>
          <ul className="mt-2 flex flex-col gap-1 text-sm">
            <li className="flex items-center gap-1.5">
              <Lock aria-hidden className="h-4 w-4 text-text-muted" /> {r.lines.length} payslips
              lock. Spot a mistake? You can undo it until payslips go out or you download the bank
              file.
            </li>
            <li className="flex items-center gap-1.5">
              <BookCheck aria-hidden className="h-4 w-4 text-text-muted" /> The books get one entry
              for {money(r.cost_minor)}.
            </li>
            <li className="flex items-center gap-1.5">
              <Users aria-hidden className="h-4 w-4 text-text-muted" /> In 10 minutes, people with a
              sign-in hear their payslip is ready, on the web and phone. The message has no amounts.
            </li>
          </ul>
          <div className="mt-3 flex gap-2">
            <button
              type="button"
              disabled={form.busy}
              onClick={async () => {
                if (await act(`payroll/runs/${runId}/finalise`)) setConfirming(false);
              }}
              className="min-h-10 rounded-md bg-brand px-4 text-sm font-semibold text-white disabled:opacity-60"
            >
              {form.busy ? 'Finalising…' : `Yes, finalise and pay ${money(r.net_minor)}`}
            </button>
            <button
              type="button"
              onClick={() => setConfirming(false)}
              className="min-h-10 rounded-md border border-border px-3 text-sm"
            >
              Not yet
            </button>
          </div>
        </section>
      ) : null}
      <FormMessage message={form.message} />

      {!draft ? (
        <>
          <p className="flex items-center gap-1.5 rounded-lg bg-emerald-50 p-3 text-sm text-emerald-950">
            <CircleCheck aria-hidden className="h-4 w-4" /> Final. Posted to the books, and payslips
            are under My payslips for everyone with a sign-in.
          </p>
          <UndoRun run={r} onDone={(next) => queryClient.setQueryData(['pay-run', runId], next)} />
          <BankPayments run={r} />
        </>
      ) : null}

      <section className="rounded-lg border border-border bg-surface">
        <div className="hidden grid-cols-[1fr_7rem_7rem_7rem_2rem] gap-2 border-b border-border px-4 py-2 text-xs font-semibold uppercase tracking-wide text-text-muted md:grid">
          <span>Person</span>
          <span className="text-right">Gross</span>
          <span className="text-right">PAYE + UIF</span>
          <span className="text-right">Take-home</span>
          <span />
        </div>
        <ul>
          {r.lines.map((l) => (
            <LineRow
              key={l.id}
              line={l}
              run={r}
              open={openLine === l.id}
              onToggle={() => setOpenLine(openLine === l.id ? null : l.id)}
              flagged={issues.find((i) => i.line_id === l.id)}
            />
          ))}
        </ul>
      </section>

      {draft ? (
        <button
          type="button"
          onClick={() =>
            void confirmAction(
              'Remove this draft pay run? Nobody has been paid from it; you can start it again.',
            ).then(
              (sure) => sure && act(`payroll/runs/${runId}`, 'DELETE').then((ok) => ok && onBack()),
            )
          }
          className="flex items-center gap-1.5 self-start text-sm text-red-700 hover:underline"
        >
          <Trash2 aria-hidden className="h-4 w-4" /> Remove this draft
        </button>
      ) : null}
    </div>
  );
}

function Steps({
  draft,
  approval,
}: {
  draft: boolean;
  approval: 'none' | 'waiting' | 'approved' | 'declined' | null;
}) {
  const steps =
    approval === null
      ? ['Check each payslip', 'Finalise', 'Pay the bank and SARS']
      : ['Check each payslip', 'Approve', 'Finalise', 'Pay the bank and SARS'];
  const at = !draft
    ? steps.length - 1
    : approval === 'waiting'
      ? 1
      : approval === 'approved'
        ? 2
        : 0;
  return (
    <ol className="flex flex-wrap gap-2 text-sm" aria-label="Steps">
      {steps.map((s, i) => (
        <li
          key={s}
          aria-current={i === at ? 'step' : undefined}
          className={`flex items-center gap-1.5 rounded-full px-3 py-1 ${i < at ? 'bg-emerald-100 text-emerald-900' : i === at ? 'bg-brand text-white' : 'bg-background text-text-muted'}`}
        >
          {i < at ? <CircleCheck aria-hidden className="h-4 w-4" /> : <span>{i + 1}</span>} {s}
        </li>
      ))}
    </ol>
  );
}

function Tile({
  icon,
  label,
  value,
  hint,
  strong = false,
}: {
  icon?: React.ReactNode;
  label: string;
  value: string;
  hint: string;
  strong?: boolean;
}) {
  return (
    <div
      className={`rounded-lg border p-3 ${strong ? 'border-brand/30 bg-brand/10' : 'border-border bg-surface'}`}
    >
      <p className="flex items-center gap-1.5 text-sm text-text-muted">
        {icon}
        {label}
      </p>
      <p className="text-xl font-bold tabular-nums sm:text-2xl">{value}</p>
      <p className="text-xs text-text-muted">{hint}</p>
    </div>
  );
}

function change(line: PayRunLine): string | null {
  if (line.previous_net_minor == null) return null;
  const d = line.net_minor - line.previous_net_minor;
  if (d === 0) return 'Same as last time';
  return `${d > 0 ? '+' : '−'}${money(Math.abs(d))} on last time`;
}

function LineRow({
  line,
  run,
  open,
  onToggle,
  flagged,
}: {
  line: PayRunLine;
  run: PayRun;
  open: boolean;
  onToggle: () => void;
  flagged?: { blocking: boolean };
}) {
  const s = line.payslip;
  const moved = change(line);
  return (
    <li className="border-b border-border/60 last:border-b-0">
      <button
        type="button"
        onClick={onToggle}
        aria-expanded={open}
        className="grid w-full grid-cols-[1fr_auto] items-center gap-2 px-4 py-3 text-left hover:bg-background md:grid-cols-[1fr_7rem_7rem_7rem_2rem]"
      >
        <span className="min-w-0">
          <span className="flex items-center gap-1.5 font-medium">
            {flagged ? (
              flagged.blocking ? (
                <CircleAlert aria-label="Needs fixing" className="h-4 w-4 text-red-700" />
              ) : (
                <TriangleAlert aria-label="Check" className="h-4 w-4 text-amber-700" />
              )
            ) : null}
            {line.name}
          </span>
          <span className="block text-xs text-text-muted">
            {line.employee_number}
            {moved ? ` · ${moved}` : ''}
          </span>
          {timeSummary(line.inputs.from_time) ? (
            <span className="block text-xs text-text-muted">
              {timeSummary(line.inputs.from_time)}
            </span>
          ) : null}
        </span>
        <span className="hidden text-right tabular-nums md:block">{money(s.gross_minor)}</span>
        <span className="hidden text-right tabular-nums md:block">
          {money(s.paye_minor + s.uif_employee_minor)}
        </span>
        <span className="text-right font-semibold tabular-nums">{money(line.net_minor)}</span>
        <ChevronDown
          aria-hidden
          className={`hidden h-4 w-4 justify-self-end text-text-muted transition-transform md:block ${open ? 'rotate-180' : ''}`}
        />
      </button>
      {open ? (
        <div className="flex flex-col gap-4 bg-background/60 px-4 pb-4 pt-2">
          {run.status === 'draft' ? <LineInputs line={line} run={run} /> : null}
          <PayslipBreakdown s={s} payDate={run.pay_date} compact />
          {run.status === 'finalised' ? (
            <button
              type="button"
              onClick={() =>
                void downloadFrom(
                  `payroll/payslips/${line.id}/pdf`,
                  payslipFileName(run.label, line.name),
                )
              }
              className="flex min-h-10 items-center gap-1.5 self-start rounded-md border border-border bg-surface px-3 text-sm hover:bg-background"
            >
              <Download aria-hidden className="h-4 w-4" /> Payslip PDF
            </button>
          ) : null}
        </div>
      ) : null}
    </li>
  );
}

function LineInputs({ line, run }: { line: PayRunLine; run: PayRun }) {
  const items = usePayItems(run.company_id);
  const people = usePayEmployees(run.company_id);
  const queryClient = useQueryClient();
  const form = useSubmit();
  const hourly =
    people.data?.employees.find((p) => p.id === line.employee_id)?.basis === 'hourly' ||
    line.inputs.hours != null;
  const auto = line.inputs.from_time;
  const [hours, setHours] = useState(
    (line.inputs.hours ?? (auto?.linked ? auto.hours : null))?.toString() ?? '',
  );
  const [overtime, setOvertime] = useState(
    (line.inputs.overtime_hours || auto?.overtime_hours || '').toString(),
  );
  const [sunday, setSunday] = useState(line.inputs.double_hours?.toString() ?? '');
  const first = line.inputs.extras?.[0];
  const [extraItem, setExtraItem] = useState(first?.item_id ?? '');
  const [extraAmount, setExtraAmount] = useState(
    first ? (first.amount_minor / 100).toString() : '',
  );
  const once = (items.data ?? []).filter(
    (i) => !i.archived && i.key !== 'basic' && i.key !== 'overtime' && i.kind !== 'employer',
  );

  async function save() {
    const amount = toMinor(extraAmount);
    const r = await form.run(() =>
      sendJson<{ data: PayRun }>('PUT', `payroll/payslips/${line.id}`, {
        ...(hours ? { hours: Number(hours) } : {}),
        overtime_hours: Number(overtime.replace(',', '.')) || 0,
        double_hours: Number(sunday.replace(',', '.')) || 0,
        extras: extraItem && amount ? [{ item_id: extraItem, amount_minor: amount }] : [],
      }),
    );
    if (!r) return;
    queryClient.setQueryData(['pay-run', run.id], r.data);
    void queryClient.invalidateQueries({ queryKey: ['pay-runs', run.company_id] });
  }

  return (
    <form
      onSubmit={(e) => {
        e.preventDefault();
        void save();
      }}
      className="flex flex-wrap items-end gap-3 rounded-lg border border-border bg-surface p-3"
    >
      {hourly ? (
        <label className="flex w-28 flex-col gap-1 text-sm">
          <span className="text-xs text-text-muted">Hours worked</span>
          <input
            inputMode="numeric"
            value={hours}
            onChange={(e) => setHours(e.target.value)}
            placeholder="Normal"
            className={field}
          />
        </label>
      ) : null}
      <label className="flex w-36 flex-col gap-1 text-sm">
        <span className="text-xs text-text-muted">Overtime hours (1.5×)</span>
        <input
          inputMode="decimal"
          value={overtime}
          onChange={(e) => setOvertime(e.target.value)}
          placeholder="0"
          className={field}
        />
      </label>
      <label className="flex w-44 flex-col gap-1 text-sm">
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
        <span className="text-xs text-text-muted">Once-off this time</span>
        <select value={extraItem} onChange={(e) => setExtraItem(e.target.value)} className={field}>
          <option value="">Nothing</option>
          {once.map((i) => (
            <option key={i.id} value={i.id}>
              {i.name}
            </option>
          ))}
        </select>
      </label>
      {extraItem ? (
        <label className="flex w-32 flex-col gap-1 text-sm">
          <span className="text-xs text-text-muted">Amount (R)</span>
          <input
            inputMode="decimal"
            value={extraAmount}
            onChange={(e) => setExtraAmount(e.target.value)}
            className={field}
          />
        </label>
      ) : null}
      <button
        type="submit"
        disabled={form.busy}
        className="min-h-10 rounded-md bg-brand px-4 text-sm font-semibold text-white disabled:opacity-60"
      >
        {form.busy ? 'Working out…' : 'Update payslip'}
      </button>
      <FormMessage message={form.message ?? Object.values(form.fieldErrors)[0]} />
    </form>
  );
}

/**
 * "Undo this pay run" (Batch C, ADR-0171): while nobody can have acted on it. Otherwise
 * it says why, and how to put it right instead.
 */
function UndoRun({ run, onDone }: { run: PayRun; onDone: (r: PayRun) => void }) {
  const queryClient = useQueryClient();
  const form = useSubmit();
  const [open, setOpen] = useState(false);
  const [reason, setReason] = useState('');
  if (!run.undo) return null;
  if (!run.undo.allowed) {
    return run.undo.reason ? (
      <p className="text-sm text-text-muted">
        <strong className="font-medium text-text">Can’t be undone:</strong> {run.undo.reason}
      </p>
    ) : null;
  }

  async function undo() {
    if (
      !form.check({
        reason:
          reason.trim().length < 5
            ? 'Say why you’re undoing it, for example “Sipho’s overtime was wrong”.'
            : '',
      })
    )
      return;
    const res = await form.run(() =>
      sendJson<{ data: PayRun }>('POST', `payroll/runs/${run.id}/undo`, { reason: reason.trim() }),
    );
    if (res) {
      void queryClient.invalidateQueries({ queryKey: ['pay-runs', run.company_id] });
      onDone(res.data);
      setOpen(false);
    }
  }

  return open ? (
    <section
      role="dialog"
      aria-label="Undo this pay run"
      className="rounded-lg border-2 border-amber-400 bg-surface p-4 text-sm"
    >
      <h3 className="text-base font-semibold">Undo {run.label}?</h3>
      <p className="mt-1">
        It goes back to a draft so you can fix it and finalise it again, with the same number. The
        books entry is reversed, and nobody has been told about their payslip yet.
      </p>
      <label className="mt-3 flex flex-col gap-1">
        <span className="font-medium">Why are you undoing it?</span>
        <textarea
          name="reason"
          value={reason}
          onChange={(e) => setReason(e.target.value)}
          rows={2}
          maxLength={500}
          className="rounded-md border border-border bg-surface p-2"
        />
        <FieldError message={form.fieldErrors.reason} />
      </label>
      <FormMessage message={form.message} />
      <div className="mt-3 flex gap-2">
        <button
          type="button"
          disabled={form.busy}
          onClick={() => void undo()}
          className="min-h-10 rounded-md bg-brand px-4 text-sm font-semibold text-white disabled:opacity-60"
        >
          {form.busy ? 'Undoing…' : 'Yes, undo it'}
        </button>
        <button
          type="button"
          onClick={() => setOpen(false)}
          className="min-h-10 rounded-md border border-border px-3 text-sm"
        >
          Keep it final
        </button>
      </div>
    </section>
  ) : (
    <div className="flex flex-wrap items-center gap-2 text-sm">
      <button
        type="button"
        onClick={() => setOpen(true)}
        className="flex min-h-10 items-center gap-1.5 rounded-md border border-border px-3 hover:bg-background"
      >
        <Undo2 aria-hidden className="h-4 w-4" /> Undo this pay run
      </button>
      <span className="text-text-muted">
        Possible until payslips go out or the bank file is downloaded.
      </span>
    </div>
  );
}

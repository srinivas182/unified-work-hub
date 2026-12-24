import { useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { CalendarClock, Check, CircleCheck, Copy, ExternalLink, TriangleAlert } from 'lucide-react';
import { longDate } from '../../lib/accounting';
import { useSubmit } from '../../lib/forms';
import { cleanPrn, efilingAmount, useEmp201, type Emp201Month } from '../../lib/payroll';
import { money, sendJson } from '../../lib/quotes';
import { FormMessage } from '../auth/AuthLayout';
import { Emp501View } from './Emp501View';

/**
 * SARS (Sprint 38A, ADR-0105): each month's EMP201 from the final pay runs,
 * with every figure ready to copy into eFiling, the due date, and a place to
 * record SARS's payment reference once it's submitted.
 */
export function SarsView({ companyId }: { companyId: string }) {
  const months = useEmp201(companyId);
  const [today] = useState(() => new Date().toISOString().slice(0, 10));
  const list = months.data ?? [];
  if (months.isSuccess && list.length === 0) {
    return (
      <div className="flex flex-col gap-4">
        <section className="rounded-lg border border-dashed border-border bg-surface p-6 text-center">
          <CalendarClock aria-hidden className="mx-auto h-8 w-8 text-text-muted" />
          <h2 className="mt-2 text-base font-semibold">Nothing to declare yet</h2>
          <p className="text-sm text-text-muted">
            Each month’s EMP201 shows here once a pay run paid in that month is final.
          </p>
        </section>
        <Emp501View companyId={companyId} />
      </div>
    );
  }
  return (
    <div className="flex flex-col gap-4">
      <h2 className="text-base font-semibold">Each month: EMP201</h2>
      {list.map((m, i) => (
        <MonthCard key={m.period} m={m} companyId={companyId} open={i === 0} today={today} />
      ))}
      <Emp501View companyId={companyId} />
    </div>
  );
}

function MonthCard({
  m,
  companyId,
  open,
  today,
}: {
  m: Emp201Month;
  companyId: string;
  open: boolean;
  today: string;
}) {
  const done = m.submitted !== null;
  const changed = done && m.submitted!.difference_minor !== 0;
  const late = !done && m.due_on < today;
  return (
    <details
      open={open}
      className="group rounded-lg border border-border bg-surface [&_summary::-webkit-details-marker]:hidden"
    >
      <summary className="flex cursor-pointer flex-wrap items-center gap-x-4 gap-y-1 px-4 py-3">
        <span className="min-w-0 flex-1">
          <span className="block font-semibold">EMP201 for {m.label}</span>
          <span className="block text-xs text-text-muted">
            From {m.runs.length === 1 ? 'the pay run' : `${m.runs.length} pay runs`} paid{' '}
            {m.runs.map((r) => longDate(r.pay_date)).join(', ')}
          </span>
        </span>
        {done && !changed ? (
          <span className="flex items-center gap-1 rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-semibold text-emerald-900">
            <CircleCheck aria-hidden className="h-3.5 w-3.5" /> Submitted
          </span>
        ) : changed ? (
          <span className="rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-semibold text-amber-900">
            Changed since submitting
          </span>
        ) : (
          <span
            className={`rounded-full px-2.5 py-0.5 text-xs font-semibold ${late ? 'bg-red-100 text-red-900' : 'bg-background text-text-muted'}`}
          >
            {late ? 'Late: ' : 'Due '}
            {longDate(m.due_on)}
          </span>
        )}
        <span className="w-32 text-right text-lg font-bold tabular-nums">
          {money(m.total_minor)}
        </span>
      </summary>
      <div className="grid gap-4 border-t border-border p-4 lg:grid-cols-[1fr_20rem]">
        <div>
          <p className="text-sm text-text-muted">
            On SARS eFiling, open the EMP201 for {m.label} and type these in. SARS then gives you a
            payment reference.
          </p>
          <dl className="mt-3 divide-y divide-border/60 rounded-lg border border-border">
            <Row label="PAYE liability" value={m.paye_minor} />
            <Row label="SDL liability" value={m.sdl_minor} />
            <Row label="UIF liability" value={m.uif_minor} />
            <Row label="ETI utilised" value={m.eti_minor} note="We don’t claim ETI yet" />
            <Row label="Total payable" value={m.total_minor} strong />
          </dl>
          <p className="mt-2 text-xs text-text-muted">
            PAYE {m.references.paye ?? 'number not set'} · SDL {m.references.sdl ?? 'not set'} · UIF{' '}
            {m.references.uif ?? 'not set'}. Change them under Settings.
          </p>
        </div>
        <div className="flex flex-col gap-3">
          <a
            href="https://secure.sarsefiling.co.za/"
            target="_blank"
            rel="noreferrer"
            className="flex min-h-10 items-center justify-center gap-1.5 rounded-md border border-border px-3 text-sm hover:bg-background"
          >
            <ExternalLink aria-hidden className="h-4 w-4" /> Open SARS eFiling
          </a>
          {changed ? (
            <p className="flex items-start gap-1.5 rounded-md bg-amber-50 p-2 text-sm text-amber-950">
              <TriangleAlert aria-hidden className="mt-0.5 h-4 w-4 shrink-0" /> A pay run finalised
              after you submitted changes this month by {money(m.submitted!.difference_minor)}.
              Submit a corrected EMP201 on eFiling, then record its reference.
            </p>
          ) : null}
          <SubmittedForm m={m} companyId={companyId} />
        </div>
      </div>
    </details>
  );
}

function Row({
  label,
  value,
  note,
  strong = false,
}: {
  label: string;
  value: number;
  note?: string;
  strong?: boolean;
}) {
  const [copied, setCopied] = useState(false);
  return (
    <div className="flex items-center gap-2 px-3 py-2 text-sm">
      <dt className={`flex-1 ${strong ? 'font-semibold' : ''}`}>
        {label}
        {note ? <span className="block text-xs text-text-muted">{note}</span> : null}
      </dt>
      <dd className={`tabular-nums ${strong ? 'text-base font-bold' : ''}`}>{money(value)}</dd>
      <button
        type="button"
        aria-label={`Copy ${label}`}
        onClick={() => {
          void navigator.clipboard?.writeText(efilingAmount(value));
          setCopied(true);
          window.setTimeout(() => setCopied(false), 1500);
        }}
        className="flex h-8 w-8 items-center justify-center rounded-md hover:bg-background"
      >
        {copied ? (
          <Check aria-hidden className="h-4 w-4 text-emerald-700" />
        ) : (
          <Copy aria-hidden className="h-4 w-4 text-text-muted" />
        )}
      </button>
    </div>
  );
}

function SubmittedForm({ m, companyId }: { m: Emp201Month; companyId: string }) {
  const [prn, setPrn] = useState(m.submitted?.prn ?? '');
  const [editing, setEditing] = useState(m.submitted === null);
  const form = useSubmit();
  const queryClient = useQueryClient();
  if (!editing && m.submitted) {
    return (
      <div className="rounded-lg bg-emerald-50 p-3 text-sm text-emerald-950">
        <p className="font-semibold">Submitted</p>
        <p className="font-mono">{m.submitted.prn}</p>
        <p className="text-xs">
          Pay SARS {money(m.submitted.total_minor)} with this reference by {longDate(m.due_on)}. The
          payment matches itself when your bank statement comes in.
        </p>
        <button type="button" onClick={() => setEditing(true)} className="mt-1 text-xs underline">
          Change the reference
        </button>
      </div>
    );
  }
  return (
    <form
      onSubmit={async (e) => {
        e.preventDefault();
        const r = await form.run(() =>
          sendJson('PUT', `payroll/emp201/${m.period}`, {
            company_id: companyId,
            prn: cleanPrn(prn),
          }),
        );
        if (r === undefined) return;
        setEditing(false);
        void queryClient.invalidateQueries({ queryKey: ['emp201', companyId] });
      }}
      className="flex flex-col gap-2 rounded-lg border border-border p-3"
    >
      <label className="flex flex-col gap-1 text-sm">
        <span className="font-medium">Submitted? Add SARS’s payment reference</span>
        <span className="text-xs text-text-muted">19 characters, at the top of the EMP201</span>
        <input
          value={prn}
          onChange={(e) => setPrn(e.target.value)}
          placeholder={`${m.references.paye ?? '7…'}…`}
          autoComplete="off"
          className="min-h-10 rounded-md border border-border bg-surface px-2 font-mono text-sm uppercase"
        />
      </label>
      <button
        type="submit"
        disabled={form.busy || cleanPrn(prn).length < 19}
        className="min-h-10 rounded-md bg-brand px-3 text-sm font-semibold text-white disabled:opacity-50"
      >
        Mark as submitted
      </button>
      <FormMessage message={form.message ?? form.fieldErrors.prn} />
    </form>
  );
}

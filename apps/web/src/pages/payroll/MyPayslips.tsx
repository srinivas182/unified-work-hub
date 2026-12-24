import { useState } from 'react';
import { ChevronRight, Download, FileText, ReceiptText } from 'lucide-react';
import { longDate } from '../../lib/accounting';
import { downloadFrom } from '../../lib/download';
import {
  payslipFileName,
  useMyCertificates,
  useMyPayslips,
  usePayslip,
  type MyPayslip,
} from '../../lib/payroll';
import { money } from '../../lib/quotes';
import { PayslipBreakdown } from './PayslipBreakdown';

/**
 * My payslips (Sprint 37C): everyone sees their own payslips once a pay run
 * is final, newest first, with the full breakdown and a PDF to save or send
 * (for a loan or a lease, say).
 */
export function MyPayslips() {
  const list = useMyPayslips();
  const slips = list.data ?? [];
  const [open, setOpen] = useState<string | null>(null);
  const chosen = open ?? slips[0]?.id ?? null;
  const latest = slips[0];

  return (
    <div className="flex max-w-5xl flex-col gap-4">
      <header>
        <h1 className="flex items-center gap-2 text-2xl font-bold">
          <ReceiptText aria-hidden className="h-6 w-6 text-brand" /> My payslips
        </h1>
        <p className="text-sm text-text-muted">
          Your pay, tax and deductions for each pay day. Save any of them as a PDF.
        </p>
      </header>
      {list.isSuccess && slips.length === 0 ? (
        <section className="rounded-lg border border-dashed border-border bg-surface p-8 text-center">
          <FileText aria-hidden className="mx-auto h-10 w-10 text-text-muted" />
          <h2 className="mt-2 text-base font-semibold">No payslips yet</h2>
          <p className="text-sm text-text-muted">
            They show here once your company finalises a pay run, and we’ll let you know.
          </p>
        </section>
      ) : null}
      <TaxCertificates />
      {latest ? (
        <div className="grid gap-4 lg:grid-cols-[18rem_1fr]">
          <nav aria-label="Payslips" className="rounded-lg border border-border bg-surface">
            <ul>
              {slips.map((p) => (
                <SlipRow key={p.id} p={p} active={p.id === chosen} onOpen={() => setOpen(p.id)} />
              ))}
            </ul>
          </nav>
          {chosen ? <SlipDetail id={chosen} /> : null}
        </div>
      ) : null}
    </div>
  );
}

function SlipRow({ p, active, onOpen }: { p: MyPayslip; active: boolean; onOpen: () => void }) {
  return (
    <li className="border-b border-border/60 last:border-b-0">
      <button
        type="button"
        onClick={onOpen}
        aria-current={active ? 'true' : undefined}
        className={`flex w-full items-center gap-2 px-3 py-3 text-left ${active ? 'bg-brand/10' : 'hover:bg-background'}`}
      >
        <span className="min-w-0 flex-1">
          <span className="block font-medium">{p.label}</span>
          <span className="block truncate text-xs text-text-muted">
            {longDate(p.pay_date)} · {p.company}
          </span>
        </span>
        <span className="font-semibold tabular-nums">{money(p.net_minor)}</span>
        <ChevronRight aria-hidden className="h-4 w-4 text-text-muted" />
      </button>
    </li>
  );
}

function SlipDetail({ id }: { id: string }) {
  const slip = usePayslip(id);
  const s = slip.data;
  if (!s) return <p className="text-sm text-text-muted">Loading…</p>;
  return (
    <section className="flex flex-col gap-3 rounded-lg border border-border bg-surface p-4">
      <div className="flex flex-wrap items-start justify-between gap-2">
        <div>
          <h2 className="text-lg font-semibold">{s.label}</h2>
          <p className="text-sm text-text-muted">Paid {longDate(s.pay_date)}</p>
        </div>
        <button
          type="button"
          onClick={() =>
            void downloadFrom(`payroll/payslips/${id}/pdf`, payslipFileName(s.label, s.name))
          }
          className="flex min-h-10 items-center gap-1.5 rounded-md bg-brand px-3 text-sm font-semibold text-white"
        >
          <Download aria-hidden className="h-4 w-4" /> Save as PDF
        </button>
      </div>
      <PayslipBreakdown s={s.payslip} payDate={s.pay_date} />
    </section>
  );
}

/** Tax certificates (IRP5) for each tax year, to file a tax return (Sprint 38B). */
function TaxCertificates() {
  const certs = useMyCertificates();
  const list = certs.data ?? [];
  if (list.length === 0) return null;
  return (
    <section
      aria-label="Tax certificates"
      className="rounded-lg border border-border bg-surface p-3"
    >
      <h2 className="text-sm font-semibold">Tax certificates (IRP5)</h2>
      <ul className="mt-1 flex flex-col">
        {list.map((c) => (
          <li
            key={`${c.employee_id}-${c.year}`}
            className="flex flex-wrap items-center gap-2 py-1.5 text-sm"
          >
            <span className="flex-1">
              {c.label}
              <span className="block text-xs text-text-muted">
                {c.company}
                {c.complete
                  ? ' · ready for your tax return'
                  : ' · final once the tax year ends in February'}
              </span>
            </span>
            <button
              type="button"
              onClick={() =>
                void downloadFrom(
                  `payroll/tax-certificates/${c.employee_id}/${c.year}`,
                  `Tax certificate ${c.year}.pdf`,
                )
              }
              className="flex min-h-9 items-center gap-1.5 rounded-md border border-border px-3 text-sm hover:bg-background"
            >
              <Download aria-hidden className="h-4 w-4" /> PDF
            </button>
          </li>
        ))}
      </ul>
    </section>
  );
}

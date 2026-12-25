import { useState } from 'react';
import { Link } from 'react-router';
import { useQuery } from '@tanstack/react-query';
import { CheckCircle2, Download, Info } from 'lucide-react';
import { Button } from '../../components/ui';
import { downloadFrom } from '../../lib/download';
import { getJson } from '../../lib/jobs';

interface Readiness {
  days: number;
  total: number;
  ready: number;
  percent: number | null;
  fixes: {
    field: string;
    label: string;
    fix: string;
    count: number;
    invoices: { id: string; number: string }[];
  }[];
  sars: {
    status: 'not-final' | 'final' | 'live';
    summary: string;
    checked_on: string;
    link: string;
  };
  standard: string;
}

const statusWord = {
  'not-final': 'Not required yet',
  final: 'Rules published',
  live: 'Required now',
};

/** Invoices → E-invoicing (Sprint 45D): how ready you are for SARS e-invoicing, and what to fix. */
export function EInvoicingView({ companyId }: { companyId: string }) {
  const [days, setDays] = useState(90);
  const [from, setFrom] = useState(() => `${new Date().getFullYear()}-01-01`);
  const [to, setTo] = useState(() => new Date().toISOString().slice(0, 10));
  const [note, setNote] = useState<string | null>(null);
  const q = useQuery({
    queryKey: ['e-invoicing', companyId, days],
    queryFn: async () =>
      (
        await getJson<{ data: Readiness }>(
          `billing/e-invoicing?company_id=${companyId}&days=${days}`,
        )
      ).data,
  });
  const r = q.data;
  if (!r) return <p className="text-sm text-text-muted">Loading…</p>;
  const pct = r.percent ?? 0;

  return (
    <div className="flex flex-col gap-4">
      <section
        className="flex gap-3 rounded-lg border border-border bg-surface p-4"
        aria-label="SARS e-invoicing"
      >
        <Info aria-hidden className="mt-0.5 h-5 w-5 shrink-0 text-brand" />
        <div className="flex flex-col gap-1 text-sm">
          <p className="font-semibold">
            SARS e-invoicing: {statusWord[r.sars.status]}{' '}
            <span className="font-normal text-text-muted">
              · checked{' '}
              {new Date(r.sars.checked_on).toLocaleDateString('en-ZA', {
                day: 'numeric',
                month: 'short',
                year: 'numeric',
              })}
            </span>
          </p>
          <p>{r.sars.summary}</p>
          <p className="text-xs text-text-muted">
            We’ll switch on sending through an accredited provider as soon as SARS publishes its
            final rules. Nothing to install.
          </p>
        </div>
      </section>

      <section
        className="flex flex-col gap-3 rounded-lg border border-border bg-surface p-4"
        aria-labelledby="ready-h"
      >
        <div className="flex flex-wrap items-center gap-2">
          <h2 id="ready-h" className="flex-1 font-semibold">
            How ready your invoices are
          </h2>
          <select
            aria-label="Period"
            className="min-h-9 rounded-md border border-border bg-surface px-2 text-sm"
            value={days}
            onChange={(e) => setDays(Number(e.target.value))}
          >
            <option value={30}>Last 30 days</option>
            <option value={90}>Last 90 days</option>
            <option value={365}>Last year</option>
          </select>
        </div>
        {r.total === 0 ? (
          <p className="text-sm text-text-muted">No invoices issued in this period yet.</p>
        ) : (
          <>
            <p className="text-3xl font-bold">
              {pct}%{' '}
              <span className="text-base font-normal text-text-muted">
                ready · {r.ready} of {r.total} invoices would already be valid e-invoices
              </span>
            </p>
            <div
              className="h-3 overflow-hidden rounded-full bg-surface-muted"
              role="progressbar"
              aria-valuenow={pct}
              aria-valuemin={0}
              aria-valuemax={100}
              aria-label="Ready"
            >
              <div className="h-full rounded-full bg-emerald-600" style={{ width: `${pct}%` }} />
            </div>
            {r.fixes.length === 0 ? (
              <p className="flex items-center gap-2 text-sm text-emerald-800">
                <CheckCircle2 aria-hidden className="h-4 w-4" /> Every invoice has what an e-invoice
                needs.
              </p>
            ) : (
              <>
                <h3 className="text-sm font-semibold">Fix these first</h3>
                <ol className="flex flex-col gap-2">
                  {r.fixes.map((f) => (
                    <li key={f.field} className="rounded-lg border border-border p-3 text-sm">
                      <p className="font-semibold">
                        {f.label}{' '}
                        <span className="font-normal text-text-muted">
                          · missing on {f.count} invoice{f.count === 1 ? '' : 's'}
                        </span>
                      </p>
                      <p>{f.fix}</p>
                      <p className="mt-1 flex flex-wrap gap-2 text-xs">
                        {f.invoices.map((i) => (
                          <Link
                            key={i.id}
                            to={`/invoices/${i.id}`}
                            className="text-brand underline"
                          >
                            {i.number}
                          </Link>
                        ))}
                      </p>
                    </li>
                  ))}
                </ol>
              </>
            )}
          </>
        )}
        <p className="text-xs text-text-muted">
          Checked against {r.standard}. SARS has proposed a Peppol-based model; its final technical
          rules may add to this.
        </p>
      </section>

      <section
        className="flex flex-col gap-3 rounded-lg border border-border bg-surface p-4"
        aria-labelledby="export-h"
      >
        <h2 id="export-h" className="font-semibold">
          Download as e-invoices
        </h2>
        <p className="text-sm text-text-muted">
          The ready invoices and credit notes of a period as XML files, for your accountant or a
          pilot. A list says what was left out and why.
        </p>
        <div className="flex flex-wrap items-end gap-2">
          <label className="flex flex-col gap-1 text-sm font-semibold">
            From
            <input
              type="date"
              value={from}
              onChange={(e) => setFrom(e.target.value)}
              className="min-h-10 rounded-md border border-border bg-surface px-2 font-normal"
            />
          </label>
          <label className="flex flex-col gap-1 text-sm font-semibold">
            To
            <input
              type="date"
              value={to}
              onChange={(e) => setTo(e.target.value)}
              className="min-h-10 rounded-md border border-border bg-surface px-2 font-normal"
            />
          </label>
          <Button
            variant="secondary"
            onClick={() =>
              void downloadFrom(
                `billing/e-invoicing/export?company_id=${companyId}&from=${from}&to=${to}`,
                `E-invoices ${from} to ${to}.zip`,
              ).then((ok) =>
                setNote(ok ? 'Downloaded.' : 'That didn’t work. Check the dates and try again.'),
              )
            }
          >
            <Download aria-hidden className="h-4 w-4" /> Download zip
          </Button>
        </div>
        {note ? (
          <p role="status" className="text-sm">
            {note}
          </p>
        ) : null}
      </section>
    </div>
  );
}

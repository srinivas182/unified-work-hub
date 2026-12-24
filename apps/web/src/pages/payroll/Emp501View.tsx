import { useState } from 'react';
import { CircleAlert, CircleCheck, Download, FileCheck2, TriangleAlert } from 'lucide-react';
import { longDate } from '../../lib/accounting';
import { downloadFrom } from '../../lib/download';
import { currentReconciliation, useEmp501, type Emp501 } from '../../lib/payroll';
import { money } from '../../lib/quotes';

/**
 * EMP501 and tax certificates (Sprint 38B, ADR-0106): the twice-yearly
 * reconciliation built from the final pay runs, what's still missing, the
 * totals against the EMP201s declared, and the file for SARS e@syFile.
 */
export function Emp501View({ companyId }: { companyId: string }) {
  const [now] = useState(() => currentReconciliation());
  const [year, setYear] = useState(now.year);
  const [kind, setKind] = useState<'interim' | 'annual'>(now.kind);
  const q = useEmp501(companyId, year, kind);
  const r = q.data;
  return (
    <section className="flex flex-col gap-3 rounded-lg border border-border bg-surface p-4">
      <header className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h2 className="flex items-center gap-1.5 text-base font-semibold">
            <FileCheck2 aria-hidden className="h-4 w-4 text-brand" /> EMP501 and tax certificates
          </h2>
          <p className="text-sm text-text-muted">
            Twice a year SARS wants every IRP5 and the totals matched to your EMP201s.
          </p>
        </div>
        <div className="flex flex-wrap gap-2">
          <select
            aria-label="Tax year"
            value={year}
            onChange={(e) => setYear(Number(e.target.value))}
            className="min-h-10 rounded-md border border-border bg-surface px-2 text-sm"
          >
            {[now.year, now.year - 1, now.year - 2].map((y) => (
              <option key={y} value={y}>
                March {y - 1} to February {y}
              </option>
            ))}
          </select>
          <div
            role="tablist"
            aria-label="Which"
            className="flex rounded-md border border-border p-0.5"
          >
            {(['interim', 'annual'] as const).map((k) => (
              <button
                key={k}
                type="button"
                role="tab"
                aria-selected={kind === k}
                onClick={() => setKind(k)}
                className={`min-h-9 rounded px-3 text-sm ${kind === k ? 'bg-brand font-semibold text-white' : ''}`}
              >
                {k === 'interim' ? 'Interim (to August)' : 'Annual (to February)'}
              </button>
            ))}
          </div>
        </div>
      </header>
      {r ? (
        <Body r={r} companyId={companyId} />
      ) : (
        <p className="text-sm text-text-muted">Loading…</p>
      )}
    </section>
  );
}

function Body({ r, companyId }: { r: Emp501; companyId: string }) {
  const [failed, setFailed] = useState(false);
  const todo = r.certificates.filter((c) => c.problems.length > 0);
  const diff = r.declared.difference_minor;
  const query = `company_id=${companyId}&year=${r.year}&kind=${r.kind}`;
  if (r.certificates.length === 0) {
    return (
      <p className="text-sm text-text-muted">
        No final pay runs between {longDate(r.from)} and {longDate(r.to)}.
      </p>
    );
  }
  return (
    <>
      <div className="grid gap-3 sm:grid-cols-3">
        <div className="rounded-lg bg-background p-3">
          <p className="text-sm text-text-muted">Certificates</p>
          <p className="text-xl font-bold">
            {r.certificates.filter((c) => c.type === 'IRP5').length} IRP5 ·{' '}
            {r.certificates.filter((c) => c.type === 'IT3(a)').length} IT3(a)
          </p>
          <p className="text-xs text-text-muted">Due at SARS by {longDate(r.due)}</p>
        </div>
        <div className="rounded-lg bg-background p-3">
          <p className="text-sm text-text-muted">PAYE, UIF and SDL on the certificates</p>
          <p className="text-xl font-bold tabular-nums">{money(r.totals.total_minor)}</p>
          <p className="text-xs text-text-muted">
            PAYE {money(r.totals.paye_minor)} · UIF {money(r.totals.uif_minor)} · SDL{' '}
            {money(r.totals.sdl_minor)}
          </p>
        </div>
        <div className={`rounded-lg p-3 ${diff === 0 ? 'bg-emerald-50' : 'bg-amber-50'}`}>
          <p className="text-sm text-text-muted">
            Declared on EMP201s ({r.declared.months} months)
          </p>
          <p className="text-xl font-bold tabular-nums">{money(r.declared.total_minor)}</p>
          <p className={`text-xs ${diff === 0 ? 'text-emerald-900' : 'text-amber-900'}`}>
            {diff === 0
              ? 'Matches the certificates.'
              : `${money(Math.abs(diff))} ${diff > 0 ? 'more on the certificates' : 'more declared'}. Mark missing months as submitted on the SARS tab, or correct them on eFiling.`}
          </p>
        </div>
      </div>

      {r.employer_problems.length > 0 || todo.length > 0 ? (
        <div className="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm">
          <p className="font-semibold text-amber-950">
            SARS needs these before the file can be made
          </p>
          <ul className="mt-1 flex flex-col gap-1">
            {r.employer_problems.length > 0 ? (
              <li className="flex items-start gap-1.5">
                <CircleAlert aria-hidden className="mt-0.5 h-4 w-4 shrink-0 text-amber-700" />
                <span>
                  <strong>The company</strong> (Settings): {r.employer_problems.join(', ')}
                </span>
              </li>
            ) : null}
            {todo.map((c) => (
              <li key={c.employee_id} className="flex items-start gap-1.5">
                <CircleAlert aria-hidden className="mt-0.5 h-4 w-4 shrink-0 text-amber-700" />
                <span>
                  <strong>{c.name}</strong> (People): {c.problems.join(', ')}
                </span>
              </li>
            ))}
          </ul>
        </div>
      ) : (
        <p className="flex items-center gap-1.5 rounded-lg bg-emerald-50 p-3 text-sm text-emerald-950">
          <CircleCheck aria-hidden className="h-4 w-4" /> Everything SARS needs is here.
        </p>
      )}

      <div className="overflow-x-auto rounded-lg border border-border">
        <table className="w-full text-sm">
          <thead className="bg-background text-left text-xs uppercase tracking-wide text-text-muted">
            <tr>
              <th className="px-3 py-2">Person</th>
              <th className="px-3 py-2">Type</th>
              <th className="px-3 py-2 text-right">Gross</th>
              <th className="px-3 py-2 text-right">PAYE</th>
              <th className="px-3 py-2 text-right">UIF</th>
              <th className="px-3 py-2" />
            </tr>
          </thead>
          <tbody>
            {r.certificates.map((c) => (
              <tr key={c.employee_id} className="border-t border-border/60">
                <td className="px-3 py-2">
                  <span className="flex items-center gap-1.5 font-medium">
                    {c.problems.length ? (
                      <TriangleAlert
                        aria-label="Details missing"
                        className="h-4 w-4 text-amber-700"
                      />
                    ) : null}
                    {c.name}
                  </span>
                  <span className="text-xs text-text-muted">
                    {c.employee_number} · {c.periods} pay {c.periods === 1 ? 'day' : 'days'}
                  </span>
                </td>
                <td className="px-3 py-2">{c.type}</td>
                <td className="px-3 py-2 text-right tabular-nums">{money(c.gross_minor)}</td>
                <td className="px-3 py-2 text-right tabular-nums">{money(c.paye_minor)}</td>
                <td className="px-3 py-2 text-right tabular-nums">{money(c.uif_minor)}</td>
                <td className="px-3 py-2 text-right">
                  <button
                    type="button"
                    aria-label={`Tax certificate PDF for ${c.name}`}
                    onClick={() =>
                      void downloadFrom(
                        `payroll/tax-certificates/${c.employee_id}/${r.year}`,
                        `Tax certificate ${r.year} ${c.employee_number}.pdf`,
                      )
                    }
                    className="inline-flex h-9 w-9 items-center justify-center rounded-md hover:bg-background"
                  >
                    <Download aria-hidden className="h-4 w-4" />
                  </button>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>

      <div className="flex flex-wrap items-center gap-2">
        <button
          type="button"
          disabled={!r.ready}
          onClick={async () =>
            setFailed(
              !(await downloadFrom(`payroll/emp501/file?${query}`, `EMP501 ${r.period}.csv`)),
            )
          }
          className="flex min-h-10 items-center gap-1.5 rounded-md bg-brand px-4 text-sm font-semibold text-white disabled:opacity-50"
        >
          <Download aria-hidden className="h-4 w-4" /> File for e@syFile
        </button>
        <button
          type="button"
          disabled={!r.ready}
          onClick={async () =>
            setFailed(
              !(await downloadFrom(
                `payroll/emp501/file?${query}&test=1`,
                `EMP501 ${r.period} TEST.csv`,
              )),
            )
          }
          className="min-h-10 rounded-md border border-border px-3 text-sm disabled:opacity-50"
        >
          Test file
        </button>
        <span className="text-xs text-text-muted">
          Import it in e@syFile Employer, which checks it and submits to SARS. Try the test file
          first.
        </span>
      </div>
      {failed ? <p className="text-sm text-red-700">That didn’t download. Try again.</p> : null}
    </>
  );
}

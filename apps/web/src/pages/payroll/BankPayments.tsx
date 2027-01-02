import { useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { Download, Landmark, TriangleAlert } from 'lucide-react';
import { longDate } from '../../lib/accounting';
import { downloadFrom } from '../../lib/download';
import { emp201Due, useBankFile, type PayRun } from '../../lib/payroll';
import { money } from '../../lib/quotes';

/**
 * Pay the bank and SARS (Sprint 38A): the bulk payment file for online
 * banking, who isn't in it, and when SARS is due.
 */
export function BankPayments({ run }: { run: PayRun }) {
  const file = useBankFile(run.id, run.status === 'finalised');
  const f = file.data;
  const [failed, setFailed] = useState(false);
  const queryClient = useQueryClient();
  return (
    <section
      aria-label="Pay the bank and SARS"
      className="grid gap-3 rounded-lg border border-border bg-surface p-4 md:grid-cols-2"
    >
      <div className="flex flex-col gap-2">
        <h3 className="flex items-center gap-1.5 text-base font-semibold">
          <Landmark aria-hidden className="h-4 w-4 text-brand" /> Pay your people
        </h3>
        {f ? (
          <>
            <p className="text-sm text-text-muted">
              A bulk payment file for {f.count} {f.count === 1 ? 'person' : 'people'},{' '}
              {money(f.total_minor)}. Import it in your business online banking. Staff see “
              {f.reference}” on their statements.
            </p>
            {f.missing.length > 0 ? (
              <p className="flex items-start gap-1.5 text-sm text-amber-900">
                <TriangleAlert aria-hidden className="mt-0.5 h-4 w-4 shrink-0" /> Not in the file,
                no bank account: {f.missing.join(', ')}. Pay them another way.
              </p>
            ) : null}
            {f.count > 0 ? (
              <button
                type="button"
                onClick={async () => {
                  const ok = await downloadFrom(
                    `payroll/runs/${run.id}/bank-file.csv`,
                    `Bank payments ${run.label}.csv`,
                  );
                  setFailed(!ok);
                  // Once downloaded the run can't be undone (ADR-0171): show that.
                  if (ok) void queryClient.invalidateQueries({ queryKey: ['pay-run', run.id] });
                }}
                className="flex min-h-10 items-center gap-1.5 self-start rounded-md bg-brand px-3 text-sm font-semibold text-white"
              >
                <Download aria-hidden className="h-4 w-4" /> Bank payments file
              </button>
            ) : null}
            <p className="text-xs text-text-muted">
              It has full account numbers, so keep it safe and delete it once it’s imported. Each
              download is recorded.
            </p>
            {failed ? (
              <p className="text-sm text-red-700">That didn’t download. Try again.</p>
            ) : null}
          </>
        ) : (
          <p className="text-sm text-text-muted">Loading…</p>
        )}
      </div>
      <div className="flex flex-col gap-2 rounded-lg bg-background p-3">
        <h3 className="text-base font-semibold">Pay SARS</h3>
        <p className="text-sm">
          {money(run.paye_minor + run.uif_minor + run.sdl_minor)} for PAYE, UIF and SDL goes on the
          EMP201 for this month, due by <strong>{longDate(emp201Due(run.pay_date))}</strong>.
        </p>
        <p className="text-xs text-text-muted">
          The SARS tab adds up every run paid this month, ready to copy into eFiling.
        </p>
      </div>
    </section>
  );
}

import { useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { Lock, LockOpen } from 'lucide-react';
import { Button, Card } from '../../components/ui';
import { longDate, type BooksView } from '../../lib/accounting';
import { useSubmit } from '../../lib/forms';
import { sendJson } from '../../lib/quotes';
import { FormMessage } from '../auth/AuthLayout';

/**
 * The months of the financial year (Sprint 32A). Close a month once your
 * accountant has looked, so nothing in it changes; owners can reopen with a reason.
 */
export function Months({ companyId, view }: { companyId: string; view: BooksView }) {
  const queryClient = useQueryClient();
  const form = useSubmit();
  const [reopening, setReopening] = useState(false);
  const [reason, setReason] = useState('');
  const lock = view.books?.lock_date ?? null;
  const [today] = useState(() => new Date().toISOString().slice(0, 10));
  const all = view.years.flatMap((y) => y.months);
  const finished = all.filter((m) => m.to < today && !m.closed);
  const nextToClose = finished[0];
  const closed = all.filter((m) => m.closed);
  const lastClosed = closed[closed.length - 1];
  const beforeLast = closed[closed.length - 2];

  async function act(path: string, body: object) {
    const r = await form.run(() => sendJson('POST', path, { company_id: companyId, ...body }));
    if (r) {
      setReopening(false);
      setReason('');
      await queryClient.invalidateQueries({ queryKey: ['accounting-books', companyId] });
    }
  }

  return (
    <div className="flex flex-col gap-4">
      <Card>
        <div className="flex flex-col gap-3 text-sm">
          <p>
            {lock ? (
              <>
                <Lock aria-hidden className="mr-1 inline h-4 w-4 text-success" />
                The books are closed up to <b>{longDate(lock)}</b>. Nothing dated on or before then
                can change.
              </>
            ) : (
              'No months are closed yet. Close a month once your accountant has checked it, so nothing in it changes by accident.'
            )}
          </p>
          <div className="flex flex-wrap gap-2">
            {view.can_manage && nextToClose ? (
              <Button
                onClick={() => void act('accounting/books/close', { through: nextToClose.to })}
                loading={form.busy}
              >
                <Lock aria-hidden className="h-4 w-4" /> Close {nextToClose.label}
              </Button>
            ) : null}
            {view.can_reopen && lastClosed ? (
              <Button variant="ghost" onClick={() => setReopening(true)}>
                <LockOpen aria-hidden className="h-4 w-4" /> Reopen {lastClosed.label}…
              </Button>
            ) : null}
          </div>
          {reopening && lastClosed ? (
            <div className="flex flex-col gap-2 rounded-md bg-amber-50 p-3">
              <label className="flex flex-col gap-1.5">
                <span className="font-semibold">
                  Why reopen {lastClosed.label}? Your accountant will see this.
                </span>
                <input
                  value={reason}
                  onChange={(e) => setReason(e.target.value)}
                  placeholder="For example: a supplier invoice for that month arrived late"
                  className="min-h-10 rounded-md border border-border bg-surface px-2"
                />
              </label>
              {form.fieldErrors.reason ? (
                <p role="alert" className="text-xs font-semibold text-danger">
                  {form.fieldErrors.reason}
                </p>
              ) : null}
              <div className="flex gap-2">
                <Button
                  variant="secondary"
                  onClick={() =>
                    void act('accounting/books/reopen', { through: beforeLast?.to ?? null, reason })
                  }
                >
                  Reopen
                </Button>
                <Button variant="ghost" onClick={() => setReopening(false)}>
                  Back
                </Button>
              </div>
            </div>
          ) : null}
          <FormMessage message={form.message} />
        </div>
      </Card>
      {[...view.years].reverse().map((y) => (
        <Card key={y.from} title={y.label}>
          <ol className="grid grid-cols-3 gap-2 sm:grid-cols-4 lg:grid-cols-6">
            {y.months.map((m) => {
              const future = m.from > today;
              return (
                <li
                  key={m.from}
                  className={`flex items-center justify-between rounded-md border px-2.5 py-2 text-sm ${m.closed ? 'border-green-200 bg-green-50' : future ? 'border-dashed border-border text-text-muted' : 'border-border'}`}
                >
                  <span>{m.label}</span>
                  {m.closed ? (
                    <Lock aria-label="Closed" className="h-3.5 w-3.5 text-success" />
                  ) : future ? null : (
                    <span className="text-xs text-text-muted">Open</span>
                  )}
                </li>
              );
            })}
          </ol>
        </Card>
      ))}
    </div>
  );
}

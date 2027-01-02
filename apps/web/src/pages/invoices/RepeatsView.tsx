import { useState } from 'react';
import { Link } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import { Pause, Play, Repeat as RepeatIcon, Square } from 'lucide-react';
import { Button, EmptyState } from '../../components/ui';
import { confirmAction } from '../../lib/confirm';
import { useSubmit } from '../../lib/forms';
import { money, sendJson } from '../../lib/quotes';
import { repeatStatusWords, useRepeats, whenWords, type Repeat } from '../../lib/repeats';
import { FormMessage } from '../auth/AuthLayout';
import { longDate } from '../quotes/paperUtils';
import { RepeatDialog } from './RepeatDialog';

const tone: Record<Repeat['status'], string> = {
  active: 'bg-emerald-100 text-emerald-800',
  paused: 'bg-amber-100 text-amber-800',
  stopped: 'bg-slate-200 text-slate-600',
  finished: 'bg-slate-100 text-slate-700',
};

/** Invoices → Repeating (Batch C, ADR-0171): what repeats, when the next one goes out, pause, resume, stop. */
export function RepeatsView({ companyId }: { companyId: string }) {
  const repeats = useRepeats(companyId);
  const rows = repeats.data?.repeats ?? [];
  if (repeats.isError) {
    return (
      <div className="flex flex-col items-start gap-2 text-sm">
        <FormMessage message="Repeating invoices didn’t load." />
        <Button type="button" variant="secondary" onClick={() => void repeats.refetch()}>
          Try again
        </Button>
      </div>
    );
  }
  if (repeats.isLoading)
    return <p className="text-sm text-text-muted">Loading repeating invoices…</p>;
  if (rows.length === 0) {
    return (
      <EmptyState
        title="Nothing repeats yet"
        message="Open an invoice you send every month (a retainer, rent or support) and press “Repeat”."
        icon={RepeatIcon}
      />
    );
  }
  return (
    <ul className="flex flex-col gap-3">
      {rows.map((r) => (
        <RepeatRow key={r.id} repeat={r} />
      ))}
    </ul>
  );
}

function RepeatRow({ repeat: r }: { repeat: Repeat }) {
  const queryClient = useQueryClient();
  const submit = useSubmit();
  const [editing, setEditing] = useState(false);
  const open = r.status === 'active' || r.status === 'paused';

  async function act(action: 'pause' | 'resume' | 'stop') {
    if (
      action === 'stop' &&
      !(await confirmAction(
        `Stop repeating the invoice for ${r.bill_to_name ?? 'this client'}? Invoices already made stay. You can’t start it again, but you can set up a new repeat.`,
      ))
    ) {
      return;
    }
    const done = await submit.run(() =>
      sendJson<{ data: Repeat }>('POST', `billing/repeats/${r.id}/${action}`),
    );
    if (done) void queryClient.invalidateQueries({ queryKey: ['repeats'] });
  }

  return (
    <li className="rounded-lg border border-border bg-surface p-4 shadow-sm">
      <div className="flex flex-wrap items-start gap-3">
        <div className="min-w-0 flex-1">
          <p className="font-semibold">
            {r.bill_to_name ?? 'No client'}{' '}
            <span className="font-normal text-text-muted">· {r.title ?? 'Invoice'}</span>
          </p>
          <p className="text-sm text-text-muted">
            {whenWords(r.frequency, r.starts_on, r.day_of_month)} · {money(r.total_minor)} ·{' '}
            {r.mode === 'draft'
              ? 'kept as a draft for you to check'
              : r.send_email
                ? `emailed to ${r.email_to}`
                : 'numbered, not emailed'}
          </p>
          <p className="text-sm">
            {r.status === 'active' && r.next_on ? (
              <>
                Next: <strong>{longDate(r.next_on)}</strong>
              </>
            ) : r.status === 'paused' ? (
              'Paused: nothing is made until you resume it.'
            ) : (
              `${repeatStatusWords[r.status]}.`
            )}{' '}
            {r.made_count > 0 ? `${r.made_count} made so far.` : ''}
            {r.ends_on
              ? ` Last date ${longDate(r.ends_on)}.`
              : r.max_count
                ? ` ${r.max_count} in all.`
                : ''}
          </p>
        </div>
        <span className={`rounded-full px-2 py-0.5 text-xs font-semibold ${tone[r.status]}`}>
          {repeatStatusWords[r.status]}
        </span>
      </div>
      {r.problem ? (
        <p className="mt-2 rounded-md bg-amber-50 p-2 text-sm text-amber-900">{r.problem}</p>
      ) : null}
      {r.recent.length > 0 ? (
        <p className="mt-2 flex flex-wrap gap-x-3 gap-y-1 text-sm">
          <span className="text-text-muted">Made lately:</span>
          {r.recent.map((x) =>
            x.invoice_id ? (
              <Link
                key={x.period_on}
                to={`/invoices/${x.invoice_id}`}
                className="text-brand underline"
                title={x.note ?? undefined}
              >
                {x.number ?? `Draft for ${longDate(x.period_on)}`}
              </Link>
            ) : null,
          )}
        </p>
      ) : null}
      <FormMessage message={submit.message} />
      {r.can_manage && open ? (
        <div className="mt-3 flex flex-wrap gap-2">
          {r.status === 'active' ? (
            <Button
              type="button"
              variant="secondary"
              onClick={() => void act('pause')}
              loading={submit.busy}
            >
              <Pause aria-hidden className="h-4 w-4" /> Pause
            </Button>
          ) : (
            <Button
              type="button"
              variant="secondary"
              onClick={() => void act('resume')}
              loading={submit.busy}
            >
              <Play aria-hidden className="h-4 w-4" /> Resume
            </Button>
          )}
          <Button type="button" variant="secondary" onClick={() => setEditing(true)}>
            Change
          </Button>
          <Button type="button" variant="ghost" onClick={() => void act('stop')}>
            <Square aria-hidden className="h-4 w-4" /> Stop
          </Button>
          {r.source_invoice_id ? (
            <Link
              to={`/invoices/${r.source_invoice_id}`}
              className="inline-flex min-h-10 items-center text-sm text-brand underline"
            >
              From {r.source_number ?? 'the invoice'}
            </Link>
          ) : null}
        </div>
      ) : null}
      {editing ? (
        <RepeatDialog
          existing={r}
          totalMinor={r.total_minor}
          clientEmail={r.email_to}
          onClose={() => setEditing(false)}
          onDone={() => setEditing(false)}
        />
      ) : null}
    </li>
  );
}

import { useState } from 'react';
import { Link, useParams } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import { ArrowLeft, Car, Download, HandCoins, Receipt, Undo2 } from 'lucide-react';
import { Button, Field } from '../../components/ui';
import { rand } from '../../lib/bookings';
import { useSubmit } from '../../lib/forms';
import { sendJson } from '../../lib/quotes';
import { claimWhat, shortDate, statusWords, useClaim, type ClaimDetail } from '../../lib/expenses';
import { FormMessage } from '../auth/AuthLayout';
import { LoadError, Loading } from '../../components/PageState';

/** One claim (Sprint 43C): where it stands, the slip, and what can be done next. */
export function ClaimPage() {
  const { id = '' } = useParams();
  const q = useClaim(id);
  const submit = useSubmit();
  const queryClient = useQueryClient();
  const [paying, setPaying] = useState(false);
  const [today] = useState(() =>
    new Date().toLocaleDateString('en-CA', { timeZone: 'Africa/Johannesburg' }),
  );
  const c = q.data;
  if (!c)
    return q.error ? (
      <LoadError
        error={q.error}
        onRetry={() => q.refetch()}
        notFound="That claim isn’t there, or you can’t see it."
      />
    ) : (
      <Loading />
    );
  const word = statusWords[c.status];
  const line =
    c.status === 'submitted'
      ? 'Waiting for approval. You’ll be told as soon as it’s decided.'
      : c.status === 'approved'
        ? 'Approved. Finance will pay it back to you.'
        : c.status === 'declined'
          ? c.reason
            ? `Not approved: “${c.reason}”`
            : 'Not approved.'
          : c.status === 'paid'
            ? `Paid back on ${shortDate(c.paid_on ?? c.spent_on)}${c.paid_ref ? ` (${c.paid_ref})` : ''}.`
            : 'You took this claim back.';

  async function act(run: () => Promise<unknown>) {
    const r = await submit.run(run);
    if (r) {
      void queryClient.invalidateQueries({ queryKey: ['expenses'] });
      setPaying(false);
    }
  }

  return (
    <div className="flex flex-col gap-4">
      <Link
        to="/expenses"
        className="flex items-center gap-1 text-sm text-text-muted hover:underline"
      >
        <ArrowLeft aria-hidden className="h-4 w-4" /> Expenses
      </Link>
      <header className="flex flex-wrap items-start gap-3">
        <span className="grid h-12 w-12 place-items-center rounded-full bg-brand/10 text-brand">
          {c.kind === 'km' ? (
            <Car aria-hidden className="h-6 w-6" />
          ) : (
            <Receipt aria-hidden className="h-6 w-6" />
          )}
        </span>
        <div className="min-w-0 flex-1">
          <h1 className="text-2xl font-semibold">{claimWhat(c)}</h1>
          <p className="text-sm text-text-muted">
            {c.claimant.name} · {shortDate(c.spent_on)}
          </p>
        </div>
        <span className="text-2xl font-semibold tabular-nums">{rand(c.amount_minor)}</span>
      </header>

      <section className={`flex flex-col gap-3 rounded-lg p-4 ring-1 ${word.tone}`}>
        <p className="text-base font-semibold">{word.label}</p>
        <p className="text-sm">{line}</p>
        {c.can_withdraw || c.can_pay ? (
          <div className="flex flex-wrap gap-2">
            {c.can_withdraw ? (
              <Button
                variant="secondary"
                onClick={() => void act(() => sendJson('POST', `expenses/${c.id}/withdraw`))}
              >
                <Undo2 aria-hidden className="h-4 w-4" /> Take it back
              </Button>
            ) : null}
            {c.can_pay && !paying ? (
              <Button onClick={() => setPaying(true)}>
                <HandCoins aria-hidden className="h-4 w-4" /> Mark paid
              </Button>
            ) : null}
          </div>
        ) : null}
        {paying ? (
          <PayOne
            c={c}
            today={today}
            onPay={(paid_on, reference) =>
              void act(() =>
                sendJson('POST', 'expenses/pay', {
                  company_id: c.company_id,
                  ids: [c.id],
                  paid_on,
                  reference,
                }),
              )
            }
            onCancel={() => setPaying(false)}
          />
        ) : null}
        <FormMessage message={submit.message} />
      </section>

      <div className="grid gap-4 lg:grid-cols-[1fr_24rem]">
        <section className="rounded-lg border border-border bg-surface p-4">
          <h2 className="mb-3 font-semibold">Details</h2>
          <dl className="grid grid-cols-1 gap-x-3 gap-y-0.5 text-sm sm:grid-cols-[9rem_1fr] sm:gap-y-2">
            <dt className="mt-2 text-text-muted sm:mt-0">What for</dt>
            <dd>{c.category_label}</dd>
            {c.kind === 'km' ? (
              <>
                <dt className="mt-2 text-text-muted sm:mt-0">Distance</dt>
                <dd>
                  {(c.km ?? 0).toFixed(1)} km at {rand(c.rate_minor ?? 0)} a kilometre
                </dd>
              </>
            ) : (
              <>
                <dt className="mt-2 text-text-muted sm:mt-0">VAT to claim back</dt>
                <dd>{c.vat_minor > 0 ? rand(c.vat_minor) : 'None'}</dd>
              </>
            )}
            {c.description ? (
              <>
                <dt className="mt-2 text-text-muted sm:mt-0">
                  {c.kind === 'km' ? 'Where' : 'Note'}
                </dt>
                <dd>{c.description}</dd>
              </>
            ) : null}
            {c.job ? (
              <>
                <dt className="mt-2 text-text-muted sm:mt-0">For job</dt>
                <dd>
                  <Link
                    to={`/jobs/${c.job.id}`}
                    className="font-semibold text-brand hover:underline"
                  >
                    {c.job.reference}: {c.job.title}
                  </Link>
                </dd>
              </>
            ) : null}
            {c.no_receipt_reason ? (
              <>
                <dt className="mt-2 text-text-muted sm:mt-0">No slip</dt>
                <dd>{c.no_receipt_reason}</dd>
              </>
            ) : null}
          </dl>
        </section>

        <section className="flex flex-col gap-3 rounded-lg border border-border bg-surface p-4">
          <h2 className="font-semibold">Slip</h2>
          {c.receipt ? (
            <>
              {c.receipt.is_image ? (
                <img
                  src={c.receipt.url}
                  alt={`Slip for ${claimWhat(c)}`}
                  className="max-h-96 w-full rounded-md border border-border object-contain"
                />
              ) : null}
              <a
                href={c.receipt.url}
                className="inline-flex min-h-10 items-center gap-2 self-start rounded-md border border-border px-3 text-sm font-semibold hover:bg-surface-muted"
              >
                <Download aria-hidden className="h-4 w-4" /> {c.receipt.name ?? 'Slip'}
              </a>
            </>
          ) : (
            <p className="text-sm text-text-muted">
              {c.kind === 'km' ? 'No slip needed for kilometres.' : 'No slip was added.'}
            </p>
          )}
        </section>
      </div>
    </div>
  );
}

function PayOne({
  c,
  today,
  onPay,
  onCancel,
}: {
  c: ClaimDetail;
  today: string;
  onPay: (paidOn: string, reference: string | null) => void;
  onCancel: () => void;
}) {
  const [on, setOn] = useState(today);
  const [ref, setRef] = useState('');
  return (
    <form
      className="grid gap-2 sm:grid-cols-[10rem_1fr_auto_auto] sm:items-end"
      onSubmit={(e) => {
        e.preventDefault();
        onPay(on, ref.trim() || null);
      }}
    >
      <Field
        label="Paid on"
        type="date"
        value={on}
        max={today}
        onChange={(e) => setOn(e.target.value)}
      />
      <Field
        label="Reference (optional)"
        value={ref}
        onChange={(e) => setRef(e.target.value)}
        placeholder={`EFT ${c.claimant.name.split(' ')[0]}`}
      />
      <Button type="submit">Mark paid</Button>
      <Button type="button" variant="secondary" onClick={onCancel}>
        Cancel
      </Button>
    </form>
  );
}

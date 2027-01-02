import { useState, type FormEvent } from 'react';
import { Link, useNavigate } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import { HandCoins } from 'lucide-react';
import { Button, Field } from '../../components/ui';
import { useSubmit } from '../../lib/forms';
import { money, sendJson, type Quote } from '../../lib/quotes';
import { FormMessage } from '../auth/AuthLayout';
import { Dialog } from '../stock/StockDialogs';

/**
 * Deposits on an accepted quote (Batch C, ADR-0171): what was asked for,
 * whether it's paid, what's left, and "Ask for a deposit".
 */
export function DepositPanel({ quote, canManage }: { quote: Quote; canManage: boolean }) {
  const [asking, setAsking] = useState(false);
  const deposits = quote.deposits ?? [];
  const open = quote.status === 'accepted' && !quote.invoice_id;
  if (quote.status !== 'accepted' || (deposits.length === 0 && !(canManage && open))) return null;
  return (
    <section
      aria-label="Deposits"
      className="mx-auto flex w-full max-w-[860px] flex-col gap-2 rounded-lg border border-border bg-surface p-4 text-sm print:hidden"
    >
      <div className="flex flex-wrap items-center gap-2">
        <h2 className="flex-1 font-semibold">Deposits</h2>
        {canManage && open ? (
          <Button type="button" variant="secondary" onClick={() => setAsking(true)}>
            <HandCoins aria-hidden className="h-4 w-4" /> Ask for a deposit
          </Button>
        ) : null}
      </div>
      {deposits.length === 0 ? (
        <p className="text-text-muted">
          Want money upfront before you start? Ask for a deposit. The final invoice takes it off.
        </p>
      ) : (
        <ul className="flex flex-col gap-1">
          {deposits.map((d) => {
            const due = d.total_minor - d.credited_minor;
            return (
              <li key={d.id} className="flex flex-wrap items-center gap-x-3">
                <Link to={`/invoices/${d.id}`} className="text-brand underline">
                  {d.number ?? 'Draft deposit'}
                </Link>
                <span className="tabular-nums">{money(due)}</span>
                <span className="text-text-muted">
                  {d.status === 'draft'
                    ? 'not issued yet'
                    : d.paid_minor >= due
                      ? 'paid'
                      : d.paid_minor > 0
                        ? `${money(d.paid_minor)} paid`
                        : 'not paid yet'}
                </span>
              </li>
            );
          })}
        </ul>
      )}
      {open ? (
        <p className="text-text-muted">
          Left to invoice:{' '}
          <strong className="text-text">
            {money(quote.left_to_invoice_minor ?? quote.totals.total_minor)}
          </strong>
          {deposits.length > 0 ? '. “Make the invoice” takes the deposits off.' : ''}
        </p>
      ) : null}
      {asking ? <AskDeposit quote={quote} onClose={() => setAsking(false)} /> : null}
    </section>
  );
}

function AskDeposit({ quote, onClose }: { quote: Quote; onClose: () => void }) {
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const submit = useSubmit();
  const [by, setBy] = useState<'percent' | 'amount'>('percent');
  const [percent, setPercent] = useState('50');
  const [amount, setAmount] = useState('');
  const left = quote.left_to_invoice_minor ?? quote.totals.total_minor;
  const total = quote.totals.total_minor;
  const asked =
    by === 'percent'
      ? Math.round((total * (Number(percent) || 0)) / 100)
      : Math.round((Number(amount.replace(/[\s,]/g, '')) || 0) * 100);

  async function ask(e: FormEvent) {
    e.preventDefault();
    const ok = submit.check({
      percent:
        by === 'percent' && !(Number(percent) > 0 && Number(percent) <= 100)
          ? 'Choose a percentage from 1 to 100.'
          : '',
      amount_minor: by === 'amount' && !(asked > 0) ? 'Type the amount, for example 5000.' : '',
      ...(asked > left
        ? {
            [by === 'percent' ? 'percent' : 'amount_minor']:
              `That’s more than what’s left on the quote (${money(left)}).`,
          }
        : {}),
    });
    if (!ok) return;
    const res = await submit.run(() =>
      sendJson<{ data: { id: string } }>(
        'POST',
        `billing/quotes/${quote.id}/deposit`,
        by === 'percent' ? { percent: Number(percent) } : { amount_minor: asked },
      ),
    );
    if (res) {
      void queryClient.invalidateQueries({ queryKey: ['quote', quote.id] });
      void queryClient.invalidateQueries({ queryKey: ['invoices'] });
      navigate(`/invoices/${res.data.id}`);
    }
  }

  return (
    <Dialog
      title="Ask for a deposit"
      subtitle={`Quote ${quote.number}: ${money(total)} with VAT. Left to invoice ${money(left)}.`}
      onClose={onClose}
    >
      <form noValidate onSubmit={(e) => void ask(e)} className="flex flex-col gap-4">
        <div role="radiogroup" aria-label="Deposit as" className="flex gap-4 text-sm">
          <label className="flex min-h-10 items-center gap-2">
            <input
              type="radio"
              name="by"
              checked={by === 'percent'}
              onChange={() => setBy('percent')}
            />{' '}
            A percentage
          </label>
          <label className="flex min-h-10 items-center gap-2">
            <input
              type="radio"
              name="by"
              checked={by === 'amount'}
              onChange={() => setBy('amount')}
            />{' '}
            An amount
          </label>
        </div>
        {by === 'percent' ? (
          <Field
            label="Percentage of the quote"
            name="percent"
            inputMode="decimal"
            value={percent}
            onChange={(e) => setPercent(e.target.value)}
            error={submit.fieldErrors.percent}
          />
        ) : (
          <Field
            label="Amount in rand, VAT included"
            name="amount_minor"
            inputMode="decimal"
            value={amount}
            onChange={(e) => setAmount(e.target.value)}
            error={submit.fieldErrors.amount_minor}
          />
        )}
        <p className="rounded-md bg-brand/5 p-3 text-sm" aria-live="polite">
          {asked > 0
            ? `A deposit invoice for ${money(asked)} (VAT included) is made as a draft for you to check and issue. The final invoice will take it off.`
            : 'Choose how much to ask for upfront.'}
        </p>
        <FormMessage message={submit.message} />
        <div className="flex flex-wrap gap-2">
          <Button type="submit" loading={submit.busy}>
            Make the deposit invoice
          </Button>
          <Button type="button" variant="ghost" onClick={onClose}>
            Cancel
          </Button>
        </div>
      </form>
    </Dialog>
  );
}

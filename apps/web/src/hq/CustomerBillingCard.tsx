import { useQuery } from '@tanstack/react-query';
import { Card } from '../components/ui';
import { hq, money } from './client';
import { LoadError, Loading } from '../components/PageState';

type InvoiceState =
  'paid' | 'part_refunded' | 'refunded' | 'chargeback' | 'confirming' | 'not_paid' | 'cancelled';

interface Billing {
  status: string | null;
  package: string | null;
  seats: number | null;
  next_charge_on: string | null;
  cancel_at_period_end: boolean;
  past_due_since: string | null;
  method: string;
  card: string | null;
  card_expires_on: string | null;
  debit_order: string | null;
  email: string | null;
  owing: {
    number: string;
    total: number;
    attempts: number;
    next_attempt_on: string | null;
    failure: string | null;
    confirming: boolean;
  } | null;
  invoices: {
    id: string;
    number: string;
    date: string;
    kind: string;
    total: number;
    refunded: number;
    state: InvoiceState;
    failure: string | null;
  }[];
}

const stateWords: Record<InvoiceState, { text: string; tone: string }> = {
  paid: { text: 'Paid', tone: 'text-success' },
  part_refunded: { text: 'Part refunded', tone: 'text-warning' },
  refunded: { text: 'Refunded', tone: 'text-text-muted' },
  chargeback: { text: 'Chargeback', tone: 'text-danger' },
  confirming: { text: 'Checking with the bank', tone: 'text-warning' },
  not_paid: { text: 'Not paid', tone: 'text-danger' },
  cancelled: { text: 'Cancelled', tone: 'text-text-muted' },
};

const day = (d: string) =>
  new Date(`${d}T12:00:00`).toLocaleDateString('en-ZA', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
  });

/** How a customer pays HQ: card, retries, refunds and chargebacks (R1, ADR-0167). */
export function CustomerBillingCard({ groupId }: { groupId: string }) {
  const q = useQuery({
    throwOnError: false, // shows its own message when this fails
    queryKey: ['hq-billing', groupId],
    queryFn: () => hq<{ data: Billing }>('GET', `customers/${groupId}/billing`),
  });
  const b = q.data?.data;
  if (!b)
    return (
      <Card title="Billing">
        {q.isError ? (
          <LoadError compact error={q.error} onRetry={() => q.refetch()} />
        ) : (
          <Loading lines={2} />
        )}
      </Card>
    );
  const expiresSoon =
    b.card_expires_on !== null && b.next_charge_on !== null && b.card_expires_on < b.next_charge_on;

  return (
    <Card title="Billing">
      <dl className="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
        <div>
          <dt className="text-text-muted">Pays by</dt>
          <dd>
            {b.method === 'card'
              ? (b.card ?? 'Card')
              : b.method === 'debit_order'
                ? `Debit order ${b.debit_order ?? ''}`
                : 'Nothing saved yet'}
            {expiresSoon && (
              <span className="block text-warning">
                Card expires before the next charge; the owner has been emailed.
              </span>
            )}
          </dd>
        </div>
        <div>
          <dt className="text-text-muted">Next charge</dt>
          <dd>
            {b.cancel_at_period_end
              ? 'Ends at the end of this month (cancelled)'
              : b.next_charge_on
                ? day(b.next_charge_on)
                : '—'}
          </dd>
        </div>
      </dl>
      {b.owing && (
        <p className="mt-3 rounded-md border border-border bg-surface-muted p-3 text-sm">
          {b.owing.confirming ? (
            <>
              <strong>{b.owing.number}</strong> ({money(b.owing.total, 'ZAR')}): the bank’s answer
              was lost, so we’re checking with the bank before trying again. Nothing will be charged
              twice.
            </>
          ) : (
            <>
              <strong>{b.owing.number}</strong> ({money(b.owing.total, 'ZAR')}) not paid after{' '}
              {b.owing.attempts} {b.owing.attempts === 1 ? 'try' : 'tries'}
              {b.owing.failure ? `: ${b.owing.failure}` : ''}.{' '}
              {b.owing.next_attempt_on
                ? `Next try ${day(b.owing.next_attempt_on)}.`
                : 'No more tries planned.'}
              {b.past_due_since ? ` Behind since ${day(b.past_due_since)}.` : ''}
            </>
          )}
        </p>
      )}
      {b.invoices.length > 0 && (
        <table className="mt-3 w-full text-sm">
          <thead className="text-left text-text-muted">
            <tr>
              <th className="py-1">Invoice</th>
              <th>Date</th>
              <th className="text-right">Amount</th>
              <th className="text-right">State</th>
            </tr>
          </thead>
          <tbody>
            {b.invoices.map((i) => (
              <tr key={i.id} className="border-t border-border">
                <td className="py-1.5">{i.number}</td>
                <td>{day(i.date)}</td>
                <td className="text-right">
                  {money(i.total, 'ZAR')}
                  {i.refunded > 0 && i.state !== 'refunded' && (
                    <span className="block text-xs text-text-muted">
                      {money(i.refunded, 'ZAR')} refunded
                    </span>
                  )}
                </td>
                <td className={`text-right ${stateWords[i.state].tone}`}>
                  {stateWords[i.state].text}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      )}
    </Card>
  );
}

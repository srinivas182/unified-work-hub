import { useState, type FormEvent } from 'react';
import { BellRing, Banknote, Trash2 } from 'lucide-react';
import { Button } from '../../components/ui';
import { toMinor } from '../../lib/approvals';
import { getJson } from '../../lib/jobs';
import { methodNames, type Invoice } from '../../lib/invoices';
import { money, sendJson } from '../../lib/quotes';
import { longDate, whenWords } from '../quotes/paperUtils';
import { confirmAction } from '../../lib/confirm';

/**
 * Money on an issued invoice (Sprint 22D): what's been paid and how, what's
 * still owed, reminders sent and the next one, "Record a payment" and
 * "Remind now".
 */
export function PaymentPanel({
  invoice,
  onChange,
}: {
  invoice: Invoice;
  onChange: (i: Invoice) => void;
}) {
  const [recording, setRecording] = useState(false);
  const [busy, setBusy] = useState(false);
  const [note, setNote] = useState<string>();
  const [error, setError] = useState<string>();
  const owed = invoice.balance_minor;
  const [today] = useState(() => new Date().toISOString().slice(0, 10));

  async function record(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const d = new FormData(e.currentTarget);
    const amount = toMinor(String(d.get('amount') ?? ''));
    if (amount === null || amount <= 0) {
      setError('Enter the amount received, for example 5000.00');
      return;
    }
    setBusy(true);
    setError(undefined);
    try {
      const res = await sendJson<{ data: Invoice }>(
        'POST',
        `billing/invoices/${invoice.id}/payments`,
        {
          amount_minor: amount,
          method: d.get('method'),
          received_on: d.get('received_on'),
          reference: String(d.get('reference') ?? '').trim() || null,
        },
      );
      onChange(res.data);
      setRecording(false);
      setNote(`Recorded ${money(amount)}.`);
    } catch (err) {
      setError((err as { detail?: string }).detail ?? 'That didn’t save. Try again.');
    } finally {
      setBusy(false);
    }
  }

  async function remind() {
    setBusy(true);
    setError(undefined);
    try {
      const res = await sendJson<{ data: { channel: string } }>(
        'POST',
        `billing/invoices/${invoice.id}/remind`,
      );
      setNote(`Reminder sent ${res.data.channel === 'whatsapp' ? 'on WhatsApp' : 'by email'}.`);
    } catch (err) {
      setError((err as { detail?: string }).detail ?? 'That didn’t send. Try again.');
    } finally {
      setBusy(false);
    }
  }

  async function remove(id: string) {
    if (
      !(await confirmAction(
        'Remove this payment? Use this only for a payment recorded by mistake.',
      ))
    )
      return;
    await sendJson('DELETE', `billing/payments/${id}`);
    onChange((await getJson<{ data: Invoice }>(`billing/invoices/${invoice.id}`)).data);
  }

  return (
    <section
      aria-label="Payments"
      className="mx-auto flex w-full max-w-[860px] flex-col gap-3 rounded-lg border border-border bg-surface p-4 text-sm print:hidden"
    >
      <div className="flex flex-wrap items-center gap-3">
        <h2 className="flex-1 font-semibold">
          {owed === 0 ? 'Paid in full' : `${money(owed)} still owed`}
          {invoice.paid_minor > 0 ? (
            <span className="ml-2 font-normal text-text-muted">
              ({money(invoice.paid_minor)} paid)
            </span>
          ) : null}
        </h2>
        {(invoice.overpaid_minor ?? 0) > 0 ? (
          <p role="status" className="w-full rounded-md border border-warning/40 bg-warning/10 p-2">
            The client has paid {money(invoice.overpaid_minor ?? 0)} more than owed. Refund it
            through the payment provider and make a credit note, or keep it as credit for their next
            invoice.
          </p>
        ) : null}
        {(invoice.to_check ?? []).map((c) => (
          <p
            key={`${c.provider}-${c.at}`}
            role="status"
            className="w-full rounded-md border border-warning/40 bg-warning/10 p-2"
          >
            Check a {c.provider} payment{c.reference ? ` (${c.reference})` : ''}: we asked for{' '}
            {money(c.asked_minor)} but {c.provider} reported a different amount, so nothing was
            recorded. Look it up in your {c.provider} account and record what really arrived.
          </p>
        ))}
        {invoice.can_manage && owed > 0 ? (
          <>
            <Button type="button" variant="secondary" onClick={() => setRecording((r) => !r)}>
              <Banknote aria-hidden className="h-4 w-4" /> Record a payment
            </Button>
            <Button
              type="button"
              variant="secondary"
              onClick={() => void remind()}
              loading={busy && !recording}
            >
              <BellRing aria-hidden className="h-4 w-4" /> Remind now
            </Button>
          </>
        ) : null}
      </div>
      {note ? (
        <p role="status" className="text-success">
          {note}
        </p>
      ) : null}
      {error ? (
        <p role="alert" className="text-danger">
          {error}
        </p>
      ) : null}

      {recording ? (
        <form
          onSubmit={(e) => void record(e)}
          aria-label="Record a payment"
          className="grid gap-3 rounded-md border border-border bg-background p-3 sm:grid-cols-4"
        >
          <label className="flex flex-col gap-1">
            <span>Amount (R)</span>
            <input
              name="amount"
              inputMode="decimal"
              defaultValue={(owed / 100).toFixed(2)}
              className="min-h-10 rounded-md border border-border px-2"
            />
          </label>
          <label className="flex flex-col gap-1">
            <span>How</span>
            <select
              name="method"
              defaultValue="eft"
              className="min-h-10 rounded-md border border-border px-2"
            >
              {['eft', 'cash', 'card', 'other'].map((m) => (
                <option key={m} value={m}>
                  {methodNames[m]}
                </option>
              ))}
            </select>
          </label>
          <label className="flex flex-col gap-1">
            <span>Received on</span>
            <input
              name="received_on"
              type="date"
              defaultValue={today}
              className="min-h-10 rounded-md border border-border px-2"
            />
          </label>
          <label className="flex flex-col gap-1">
            <span>Reference (optional)</span>
            <input
              name="reference"
              className="min-h-10 rounded-md border border-border px-2"
              placeholder="From the bank statement"
            />
          </label>
          <div className="sm:col-span-4">
            <Button type="submit" loading={busy}>
              Save payment
            </Button>
          </div>
        </form>
      ) : null}

      {invoice.payments.length > 0 ? (
        <ul className="divide-y divide-border">
          {invoice.payments.map((p) => (
            <li key={p.id} className="flex items-center gap-3 py-2">
              <span className="w-28 text-text-muted">{longDate(p.received_on)}</span>
              <span className="flex-1">
                {methodNames[p.method] ?? p.method}
                {p.online ? ' (online)' : ''}
                {p.reference ? ` · ${p.reference}` : ''}
              </span>
              <span className="font-semibold tabular-nums">{money(p.amount_minor)}</span>
              {invoice.can_manage && !p.online ? (
                <button
                  type="button"
                  aria-label="Remove this payment"
                  onClick={() => void remove(p.id)}
                  className="rounded p-1 text-text-muted hover:text-danger"
                >
                  <Trash2 aria-hidden className="h-4 w-4" />
                </button>
              ) : null}
            </li>
          ))}
        </ul>
      ) : null}

      {owed > 0 ? (
        <p className="text-text-muted">
          {invoice.reminders.length > 0
            ? `Last reminder ${whenWords(invoice.reminders[0]!.sent_at)} ${invoice.reminders[0]!.channel === 'whatsapp' ? 'on WhatsApp' : 'by email'}. `
            : ''}
          {invoice.next_reminder_at
            ? `Next polite reminder ${whenWords(invoice.next_reminder_at)}.`
            : 'No more reminders are planned.'}
        </p>
      ) : null}
    </section>
  );
}

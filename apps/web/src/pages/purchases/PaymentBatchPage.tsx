import { useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import { AlertTriangle, ArrowLeft, Check, Download, Landmark, X } from 'lucide-react';
import { Button, EmptyState } from '../../components/ui';
import { useSubmit } from '../../lib/forms';
import { money, sendJson } from '../../lib/quotes';
import {
  downloadBankFile,
  payTone,
  shortDate,
  today,
  usePaymentBatch,
  type BatchDetail,
} from '../../lib/payables';
import { FormMessage } from '../auth/AuthLayout';

/**
 * A bank batch (Sprint R3): three steps, one main button at a time.
 * 1 Download the bank file. 2 Upload it to your bank, then say so. 3 Once the bank pays, mark it paid.
 */
export function PaymentBatchPage() {
  const { batchId } = useParams();
  const batch = usePaymentBatch(batchId);
  const b = batch.data;
  if (batch.isError) {
    return (
      <EmptyState
        title="That bank batch isn’t here"
        message="It may have been deleted, or it belongs to a company you can’t see."
        icon={Landmark}
        action={
          <Link to="/to-pay" className="font-semibold text-brand underline">
            Back to To pay
          </Link>
        }
      />
    );
  }
  if (!b) return <p className="text-sm text-text-muted">Loading the batch…</p>;
  return <Batch b={b} />;
}

function Batch({ b }: { b: BatchDetail }) {
  const queryClient = useQueryClient();
  const navigate = useNavigate();
  const act = useSubmit();
  const [downloaded, setDownloaded] = useState(b.downloaded);
  const [paying, setPaying] = useState(false);
  const refresh = () => void queryClient.invalidateQueries({ queryKey: ['purchasing'] });
  const step = b.status === 'open' ? (downloaded ? 2 : 1) : b.status === 'sent' ? 3 : 4;

  async function download() {
    const ok = await act.run(() => downloadBankFile(b.id).then(() => true));
    if (ok) {
      setDownloaded(true);
      refresh();
    }
  }
  async function post(path: string) {
    const r = await act.run(() => sendJson<{ data: BatchDetail }>('POST', path));
    if (r) refresh();
  }
  async function remove(invoiceId: string) {
    const r = await act.run(() =>
      sendJson<{ data: BatchDetail }>(
        'DELETE',
        `purchasing/payment-batches/${b.id}/invoices/${invoiceId}`,
      ),
    );
    if (r) {
      refresh();
      if (r.data.status === 'cancelled') navigate('/to-pay');
    }
  }
  async function deleteBatch() {
    if (!window.confirm(`Delete bank batch ${b.number}? Its invoices will be ready to pay again.`))
      return;
    const ok = await act.run(() =>
      sendJson('DELETE', `purchasing/payment-batches/${b.id}`).then(() => true),
    );
    if (ok) {
      refresh();
      navigate('/to-pay');
    }
  }

  return (
    <div className="mx-auto flex w-full max-w-3xl flex-col gap-4">
      <Link to="/to-pay" className="inline-flex items-center gap-1 text-sm text-text-muted">
        <ArrowLeft aria-hidden className="h-4 w-4" /> To pay
      </Link>
      <header className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h1 className="flex items-center gap-2 text-2xl font-bold">
            <Landmark aria-hidden className="h-6 w-6 text-brand" /> Bank batch {b.number}
          </h1>
          <p className="text-sm text-text-muted">
            {b.invoice_count} {b.invoice_count === 1 ? 'invoice' : 'invoices'} ·{' '}
            {b.created_by ? `made by ${b.created_by}` : 'made'} on{' '}
            {shortDate(b.created_at.slice(0, 10))}
          </p>
        </div>
        <div className="text-right">
          <span
            className={`rounded-full px-2 py-0.5 text-xs font-semibold ${payTone[b.status] ?? ''}`}
          >
            {b.status_words}
          </span>
          <p className="text-2xl font-bold tabular-nums">{money(b.total_minor)}</p>
        </div>
      </header>

      {b.status === 'paid' ? (
        <p
          role="status"
          className="flex items-center gap-2 rounded-xl bg-emerald-50 p-4 text-sm text-emerald-800"
        >
          <Check aria-hidden className="h-5 w-5" /> Paid on {shortDate(b.paid_on)}
          {b.bank_reference ? ` (bank reference ${b.bank_reference})` : ''}. We emailed each
          supplier to say they’re paid, and put it in the books.
        </p>
      ) : (
        <ol aria-label="Steps" className="grid gap-2 sm:grid-cols-3">
          {[
            'Download the bank file',
            'Upload it to your bank, then press “Mark sent to bank”',
            'When the bank has paid, press “Mark paid”',
          ].map((words, i) => (
            <li
              key={words}
              aria-current={step === i + 1 ? 'step' : undefined}
              className={`flex gap-2 rounded-xl border p-3 text-sm ${
                step === i + 1
                  ? 'border-brand bg-surface font-semibold'
                  : step > i + 1
                    ? 'border-border bg-background text-text-muted'
                    : 'border-border bg-surface text-text-muted'
              }`}
            >
              <span
                aria-hidden
                className="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-background text-xs font-bold"
              >
                {step > i + 1 ? <Check className="h-4 w-4" /> : i + 1}
              </span>
              {words}
            </li>
          ))}
        </ol>
      )}

      {b.problems.length > 0 ? (
        <div role="alert" className="flex gap-2 rounded-xl bg-red-50 p-4 text-sm text-danger">
          <AlertTriangle aria-hidden className="h-5 w-5 shrink-0" />
          <div>
            <p className="font-semibold">Fix this before paying</p>
            <ul>
              {b.problems.map((p) => (
                <li key={p}>{p}</li>
              ))}
            </ul>
          </div>
        </div>
      ) : null}

      <FormMessage message={act.message} />

      {b.can_manage && b.status !== 'paid' && b.status !== 'cancelled' ? (
        <div className="flex flex-wrap items-center gap-2">
          {b.status === 'open' ? (
            <>
              <Button
                type="button"
                variant={downloaded ? 'secondary' : 'primary'}
                onClick={() => void download()}
                loading={act.busy}
                disabled={!b.can_download}
              >
                <Download aria-hidden className="h-4 w-4" /> Download bank file
              </Button>
              <Button
                type="button"
                variant={downloaded ? 'primary' : 'secondary'}
                onClick={() => void post(`purchasing/payment-batches/${b.id}/sent`)}
                loading={act.busy}
                disabled={!b.can_send}
              >
                Mark sent to bank
              </Button>
              <Button type="button" variant="ghost" onClick={() => void deleteBatch()}>
                Delete batch
              </Button>
            </>
          ) : null}
          {b.status === 'sent' ? (
            <>
              <Button type="button" onClick={() => setPaying(true)} disabled={paying}>
                Mark paid
              </Button>
              <Button
                type="button"
                variant="secondary"
                onClick={() => void download()}
                loading={act.busy}
                disabled={!b.can_download}
              >
                <Download aria-hidden className="h-4 w-4" /> Download the file again
              </Button>
            </>
          ) : null}
        </div>
      ) : null}
      {b.status === 'open' ? (
        <p className="text-xs text-text-muted">
          The file works with business online banking at FNB, Standard Bank, ABSA, Nedbank and
          others: choose “bulk payment” or “import payments” and pick the file. Columns:{' '}
          {b.file_columns.join(', ')}.
        </p>
      ) : null}
      {b.status === 'sent' ? (
        <p className="text-xs text-text-muted">
          At the bank, so it can’t change. If your bank statement comes into Accounting, matching
          the lines marks these paid by themselves.
        </p>
      ) : null}

      {paying ? (
        <MarkPaid
          b={b}
          onDone={() => {
            setPaying(false);
            refresh();
          }}
        />
      ) : null}

      <ul className="divide-y divide-border overflow-hidden rounded-xl border border-border bg-surface shadow-sm">
        {b.invoices.map((i) => (
          <li key={i.invoice_id} className="flex flex-wrap items-center gap-x-4 gap-y-1 px-4 py-3">
            <span className="min-w-0 flex-1">
              <Link
                to={`/purchases/invoices/${i.invoice_id}`}
                className="block truncate font-semibold"
              >
                {i.supplier.name}
                <span className="font-normal text-text-muted"> · {i.invoice_number ?? ''}</span>
              </Link>
              <span className="block text-sm text-text-muted">
                {i.bank
                  ? `${i.bank.bank} account ending ${i.bank.account_ending}`
                  : 'No bank details'}
                {i.due_date ? ` · due ${shortDate(i.due_date)}` : ''}
              </span>
              {i.problem ? <span className="block text-sm text-danger">{i.problem}</span> : null}
            </span>
            {i.paid ? (
              <span className="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-semibold text-emerald-800">
                Paid
              </span>
            ) : null}
            <span className="w-28 text-right font-semibold tabular-nums">
              {money(i.amount_minor)}
            </span>
            {b.can_change && b.can_manage ? (
              <button
                type="button"
                aria-label={`Take ${i.supplier.name} ${i.invoice_number ?? ''} out of the batch`}
                onClick={() => void remove(i.invoice_id)}
                className="rounded-md p-2 text-text-muted hover:bg-background"
              >
                <X aria-hidden className="h-4 w-4" />
              </button>
            ) : null}
          </li>
        ))}
      </ul>
    </div>
  );
}

/** The bank paid: the day, its reference, and (rarely) which ones it didn't pay. */
function MarkPaid({ b, onDone }: { b: BatchDetail; onDone: () => void }) {
  const [paidOn, setPaidOn] = useState(today());
  const [reference, setReference] = useState('');
  const [someFailed, setSomeFailed] = useState(false);
  const [notPaid, setNotPaid] = useState<Set<string>>(new Set());
  const save = useSubmit();
  const unpaid = b.invoices.filter((i) => !i.paid);
  const total = unpaid
    .filter((i) => !notPaid.has(i.invoice_id))
    .reduce((n, i) => n + i.amount_minor, 0);

  async function submit() {
    const r = await save.run(() =>
      sendJson('POST', `purchasing/payment-batches/${b.id}/paid`, {
        paid_on: paidOn,
        reference: reference.trim() || null,
        not_paid_invoice_ids: [...notPaid],
      }),
    );
    if (r) onDone();
  }

  return (
    <form
      noValidate
      aria-label="Mark paid"
      onSubmit={(e) => {
        e.preventDefault();
        void submit();
      }}
      className="flex flex-col gap-3 rounded-xl border border-border bg-surface p-4 shadow-sm"
    >
      <div className="grid gap-3 sm:grid-cols-2">
        <label className="flex flex-col gap-1 text-sm font-medium">
          Day the bank paid
          <input
            type="date"
            name="paid_on"
            value={paidOn}
            max={today()}
            onChange={(e) => setPaidOn(e.target.value)}
            className="min-h-11 rounded-md border border-border bg-surface px-3 text-sm"
          />
        </label>
        <label className="flex flex-col gap-1 text-sm font-medium">
          Bank reference (if you have it)
          <input
            name="reference"
            value={reference}
            maxLength={60}
            onChange={(e) => setReference(e.target.value)}
            className="min-h-11 rounded-md border border-border bg-surface px-3 text-sm"
          />
        </label>
      </div>
      <label className="flex items-center gap-2 text-sm">
        <input
          type="checkbox"
          checked={someFailed}
          onChange={(e) => {
            setSomeFailed(e.target.checked);
            if (!e.target.checked) setNotPaid(new Set());
          }}
          className="h-5 w-5 accent-brand"
        />
        The bank didn’t pay some of them
      </label>
      {someFailed ? (
        <fieldset className="flex flex-col gap-1 text-sm">
          <legend className="font-semibold">Untick the ones the bank didn’t pay</legend>
          {unpaid.map((i) => (
            <label key={i.invoice_id} className="flex items-center gap-2">
              <input
                type="checkbox"
                checked={!notPaid.has(i.invoice_id)}
                onChange={() =>
                  setNotPaid((s) => {
                    const next = new Set(s);
                    if (next.has(i.invoice_id)) next.delete(i.invoice_id);
                    else next.add(i.invoice_id);
                    return next;
                  })
                }
                className="h-5 w-5 accent-brand"
              />
              {i.supplier.name} · {i.invoice_number ?? ''} · {money(i.amount_minor)}
            </label>
          ))}
          <p className="text-xs text-text-muted">Ones you untick go back to Ready to pay.</p>
        </fieldset>
      ) : null}
      <FormMessage message={save.message ?? Object.values(save.fieldErrors)[0]} />
      <div className="flex flex-wrap items-center gap-2">
        <Button type="submit" loading={save.busy}>
          Mark paid · {money(total)}
        </Button>
        <p className="text-xs text-text-muted">We’ll email each supplier to say they’re paid.</p>
      </div>
    </form>
  );
}

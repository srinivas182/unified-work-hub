import { useState } from 'react';
import { Link, useParams } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import { ArrowLeft, Ban, Download, Mail, PackageCheck, Save, Send } from 'lucide-react';
import { Button } from '../../components/ui';
import { apiOrigin } from '../../lib/api';
import { useSubmit } from '../../lib/forms';
import { formatQuantity, money, sendJson } from '../../lib/quotes';
import {
  blankDraftLine,
  draftTotals,
  toDraftLine,
  historyWords,
  orderLabel,
  usePurchaseOrder,
  type DraftLine,
  type PurchaseOrder,
  type Supplier,
} from '../../lib/purchasing';
import { FormMessage } from '../auth/AuthLayout';
import { Chip, JobSelect, LinesEditor, PhotoStrip } from './parts';
import { ReceivePanel } from './ReceivePanel';
import { OrderThread } from './OrderThread';
import { SupplierPicker } from './SupplierPicker';

const input = 'min-h-11 rounded-md border border-border bg-background px-3 font-normal';

/** A purchase order: edit and send a draft, then record what arrives (Sprint 23A). */
export function OrderPage() {
  const { orderId } = useParams();
  const order = usePurchaseOrder(orderId);
  const o = order.data;
  const queryClient = useQueryClient();
  const act = useSubmit();
  const [receiving, setReceiving] = useState(false);
  const [sending, setSending] = useState(false);

  if (order.isLoading) return <p className="text-sm text-text-muted">Loading…</p>;
  if (!o) return <p className="text-sm text-text-muted">This order isn’t available.</p>;

  const put = (data: PurchaseOrder) => {
    queryClient.setQueryData(['purchasing', 'order', data.id], data);
    void queryClient.invalidateQueries({ queryKey: ['purchasing', 'orders'] });
  };

  async function cancel() {
    const reason = window.prompt('Why cancel this order? (optional)');
    if (reason === null) return;
    const done = await act.run(() =>
      sendJson<{ data: PurchaseOrder }>('POST', `purchasing/orders/${o!.id}/cancel`, {
        reason: reason || null,
      }),
    );
    if (done) put(done.data);
  }

  async function close() {
    const reason = window.prompt('Close the order: why isn’t the rest coming?');
    if (!reason) return;
    const done = await act.run(() =>
      sendJson<{ data: PurchaseOrder }>('POST', `purchasing/orders/${o!.id}/close`, { reason }),
    );
    if (done) put(done.data);
  }

  const pct =
    o.totals.total_minor > 0
      ? Math.min(100, Math.round((o.received_minor / o.totals.total_minor) * 100))
      : 0;

  return (
    <div className="mx-auto flex w-full max-w-3xl flex-col gap-4">
      <Link to="/purchases" className="inline-flex items-center gap-1 text-sm text-text-muted">
        <ArrowLeft aria-hidden className="h-4 w-4" /> Purchases
      </Link>
      <header className="flex flex-wrap items-start justify-between gap-3">
        <div className="min-w-0">
          <p className="font-mono text-sm text-text-muted">Purchase order {o.number}</p>
          <h1 className="text-2xl font-bold break-words">{o.supplier.name ?? 'No supplier yet'}</h1>
          <p className="text-sm text-text-muted">
            {o.title ?? 'Untitled'}
            {o.request ? (
              <>
                {' · from '}
                <Link className="underline" to={`/purchases/requests/${o.request.id}`}>
                  {o.request.number}
                </Link>
                {o.request.requested_by ? ` (${o.request.requested_by})` : ''}
              </>
            ) : null}
          </p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          {o.late ? <Chip status="declined" label="Late" /> : null}
          <Chip status={o.status} label={orderLabel[o.status]} />
        </div>
      </header>

      <div className="flex flex-wrap gap-2">
        {o.can_receive && !receiving ? (
          <Button type="button" onClick={() => setReceiving(true)}>
            <PackageCheck aria-hidden className="h-4 w-4" /> The goods arrived
          </Button>
        ) : null}
        {o.can_send && !o.can_edit ? (
          <Button type="button" variant="secondary" onClick={() => setSending(true)}>
            <Send aria-hidden className="h-4 w-4" /> Send again
          </Button>
        ) : null}
        <a
          href={`${apiOrigin}/api/v1/purchasing/orders/${o.id}/pdf`}
          target="_blank"
          rel="noreferrer"
          className="inline-flex min-h-11 items-center gap-2 rounded-md border border-border bg-surface px-4 text-sm font-semibold hover:border-brand"
        >
          <Download aria-hidden className="h-4 w-4" /> PDF
        </a>
        {o.can_close ? (
          <Button type="button" variant="ghost" onClick={() => void close()} disabled={act.busy}>
            Close: the rest isn’t coming
          </Button>
        ) : null}
        {o.can_cancel ? (
          <Button type="button" variant="ghost" onClick={() => void cancel()} disabled={act.busy}>
            <Ban aria-hidden className="h-4 w-4" /> Cancel order
          </Button>
        ) : null}
      </div>
      <FormMessage message={act.message} />

      {receiving ? <ReceivePanel order={o} onDone={() => setReceiving(false)} /> : null}
      {sending ? (
        <SendBox
          order={o}
          onDone={(d) => {
            put(d);
            setSending(false);
          }}
          onClose={() => setSending(false)}
        />
      ) : null}

      {o.can_edit ? (
        <DraftEditor order={o} onSaved={put} onSend={() => setSending(true)} />
      ) : (
        <section className="rounded-xl border border-border bg-surface p-4 shadow-sm">
          {['sent', 'part_received', 'received'].includes(o.status) ? (
            <div className="mb-3" aria-label={`${pct}% arrived`}>
              <span className="block h-2 overflow-hidden rounded-full bg-border">
                <span className="block h-full bg-brand" style={{ width: `${pct}%` }} />
              </span>
              <span className="text-xs text-text-muted">
                {money(o.received_minor)} of {money(o.totals.total_minor)} arrived
              </span>
            </div>
          ) : null}
          <table className="w-full text-sm">
            <thead>
              <tr className="border-b border-border text-left text-xs text-text-muted uppercase">
                <th className="py-2 font-medium">What</th>
                <th className="py-2 pl-3 text-right font-medium whitespace-nowrap">Ordered</th>
                <th className="py-2 pl-3 text-right font-medium whitespace-nowrap">Arrived</th>
                <th className="py-2 pl-3 text-right font-medium whitespace-nowrap">Amount</th>
              </tr>
            </thead>
            <tbody>
              {o.lines.map((l) => (
                <tr key={l.id} className="border-b border-border/60">
                  <td className="py-2">
                    {l.description}
                    {l.stock_item_id ? (
                      <Link
                        to={`/stock/items/${l.stock_item_id}`}
                        title="When it arrives it goes into stock"
                        className="ml-2 rounded-full bg-brand/10 px-2 py-0.5 text-xs font-semibold text-brand"
                      >
                        Stock
                      </Link>
                    ) : null}
                  </td>
                  <td className="py-2 pl-3 text-right whitespace-nowrap tabular-nums">
                    {formatQuantity(l.quantity_milli)}
                  </td>
                  <td
                    className={`py-2 pl-3 text-right tabular-nums ${l.received_milli >= l.quantity_milli ? 'text-emerald-700' : l.received_milli > 0 ? 'text-amber-700' : 'text-text-muted'}`}
                  >
                    {formatQuantity(l.received_milli)}
                  </td>
                  <td className="py-2 pl-3 text-right whitespace-nowrap tabular-nums">
                    {money(l.total_minor)}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
          <p className="mt-2 flex items-baseline justify-between">
            <span className="text-sm text-text-muted">
              Total{o.vat_registered ? ` (VAT ${money(o.totals.vat_minor)})` : ''}
            </span>
            <span className="text-xl font-bold tabular-nums">{money(o.totals.total_minor)}</span>
          </p>
          <dl className="mt-3 grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-sm">
            {o.expected_on ? (
              <>
                <dt className="text-text-muted">Deliver by</dt>
                <dd>
                  {new Date(o.expected_on).toLocaleDateString('en-ZA', {
                    day: 'numeric',
                    month: 'long',
                    year: 'numeric',
                  })}
                </dd>
              </>
            ) : null}
            {o.deliver_to ? (
              <>
                <dt className="text-text-muted">Deliver to</dt>
                <dd className="whitespace-pre-wrap">{o.deliver_to}</dd>
              </>
            ) : null}
            {o.job ? (
              <>
                <dt className="text-text-muted">Job</dt>
                <dd>
                  <Link className="underline" to={`/jobs/${o.job.id}`}>
                    {o.job.reference}: {o.job.title}
                  </Link>
                </dd>
              </>
            ) : null}
            {o.closed_reason ? (
              <>
                <dt className="text-text-muted">Why closed</dt>
                <dd>{o.closed_reason}</dd>
              </>
            ) : null}
          </dl>
        </section>
      )}

      {o.supplier_answer ? (
        <section
          role="status"
          className={`rounded-xl border p-4 text-sm ${o.supplier_answer.answer === 'accepted' ? 'border-emerald-200 bg-emerald-50 text-emerald-900' : 'border-red-200 bg-red-50 text-red-900'}`}
        >
          <p className="font-semibold">
            {o.supplier_answer.answer === 'accepted'
              ? `${o.supplier.name ?? 'The supplier'} accepted the order${o.supplier_answer.promised_on ? ` and will deliver by ${new Date(o.supplier_answer.promised_on).toLocaleDateString('en-ZA', { day: 'numeric', month: 'long' })}` : ''}.`
              : `${o.supplier.name ?? 'The supplier'} can’t fill this order.`}
          </p>
          {o.supplier_answer.note ? <p className="mt-1">“{o.supplier_answer.note}”</p> : null}
        </section>
      ) : o.status === 'sent' && o.supplier_id ? (
        <p className="text-sm text-text-muted">
          Waiting for {o.supplier.name ?? 'the supplier'} to accept the order.
        </p>
      ) : null}

      {o.status !== 'draft' && o.supplier_id ? (
        <OrderThread
          messages={o.messages ?? []}
          canWrite={o.can_message ?? false}
          busy={act.busy}
          ourSide="staff"
          placeholder={`Write to ${o.supplier.name ?? 'the supplier'}. They get an email and reply here.`}
          error={act.message}
          onSend={async (body) => {
            const done = await act.run(() =>
              sendJson<{ data: PurchaseOrder }>('POST', `purchasing/orders/${o.id}/messages`, {
                body,
              }),
            );
            if (done) put(done.data);
            return Boolean(done);
          }}
        />
      ) : null}

      {o.receipts.length > 0 ? (
        <section className="rounded-xl border border-border bg-surface p-4 shadow-sm">
          <h2 className="mb-2 text-sm font-semibold">Deliveries</h2>
          <ol className="flex flex-col gap-3">
            {o.receipts.map((r) => (
              <li key={r.id} className="rounded-lg border border-border bg-background p-3">
                <p className="flex flex-wrap justify-between gap-2 text-sm">
                  <span className="font-semibold">
                    {r.number} ·{' '}
                    {new Date(r.received_on).toLocaleDateString('en-ZA', {
                      day: 'numeric',
                      month: 'short',
                    })}{' '}
                    · {r.received_by}
                  </span>
                  <span className="tabular-nums">{money(r.value_minor)}</span>
                </p>
                <ul className="mt-1 text-sm">
                  {r.lines.map((l, i) => (
                    <li key={i}>
                      {formatQuantity(l.quantity_milli)} × {l.description}
                      {l.problem ? (
                        <span className="ml-1 rounded bg-amber-100 px-1 text-amber-900">
                          {l.problem}
                        </span>
                      ) : null}
                    </li>
                  ))}
                </ul>
                {r.note ? <p className="mt-1 text-sm text-text-muted">{r.note}</p> : null}
                {r.photos.length ? (
                  <div className="mt-2">
                    <PhotoStrip photos={r.photos} />
                  </div>
                ) : null}
              </li>
            ))}
          </ol>
        </section>
      ) : null}

      <section className="rounded-xl border border-border bg-surface p-4 shadow-sm">
        <h2 className="mb-2 text-sm font-semibold">History</h2>
        <ol className="flex flex-col gap-1 text-sm">
          {o.history.map((h, i) => (
            <li key={i} className="flex justify-between gap-3">
              <span>
                {historyWords(h.kind)}
                {h.by ? <span className="text-text-muted"> · {h.by}</span> : null}
              </span>
              <span className="whitespace-nowrap text-text-muted">
                {new Date(h.at).toLocaleString('en-ZA', {
                  day: 'numeric',
                  month: 'short',
                  hour: '2-digit',
                  minute: '2-digit',
                })}
              </span>
            </li>
          ))}
        </ol>
      </section>
    </div>
  );
}

function DraftEditor({
  order,
  onSaved,
  onSend,
}: {
  order: PurchaseOrder;
  onSaved: (o: PurchaseOrder) => void;
  onSend: () => void;
}) {
  const [supplier, setSupplier] = useState<Supplier>(order.supplier);
  const [supplierId, setSupplierId] = useState<string | null>(order.supplier_id ?? null);
  const [title, setTitle] = useState(order.title ?? '');
  const [deliverTo, setDeliverTo] = useState(order.deliver_to ?? '');
  const [expected, setExpected] = useState(order.expected_on ?? '');
  const [jobId, setJobId] = useState<string | null>(order.job?.id ?? null);
  const [inclusive, setInclusive] = useState(order.prices_include_vat);
  const [lines, setLines] = useState<DraftLine[]>(
    order.lines.length ? order.lines.map(toDraftLine) : [blankDraftLine()],
  );
  const save = useSubmit();
  const snapshot = JSON.stringify([
    supplier,
    title,
    deliverTo,
    expected,
    jobId,
    inclusive,
    lines.map(({ key: _k, ...l }) => l),
  ]);
  const [savedSnapshot, setSavedSnapshot] = useState(snapshot);
  const dirty = snapshot !== savedSnapshot;

  async function store(): Promise<PurchaseOrder | undefined> {
    const done = await save.run(() =>
      sendJson<{ data: PurchaseOrder }>('PUT', `purchasing/orders/${order.id}`, {
        lock_version: order.lock_version,
        ...(supplierId ? { supplier_id: supplierId } : { supplier_id: null, supplier }),
        title: title || null,
        deliver_to: deliverTo || null,
        expected_on: expected || null,
        job_id: jobId,
        prices_include_vat: inclusive,
        lines: lines
          .filter((l) => l.description.trim())
          .map(({ description, quantity_milli, unit_price_minor, vat_code, stock_item_id }) => ({
            description,
            quantity_milli,
            unit_price_minor,
            vat_code,
            stock_item_id: stock_item_id ?? null,
          })),
      }),
    );
    if (done) {
      onSaved(done.data);
      setSavedSnapshot(snapshot);
    }
    return done?.data;
  }

  const totals = draftTotals(lines, order.vat_registered, inclusive);
  const field = (k: keyof Supplier, label: string, type = 'text') => (
    <label className="flex flex-col gap-1 text-sm font-medium">
      {label}
      <input
        type={type}
        value={supplier[k] ?? ''}
        onChange={(e) => setSupplier((s) => ({ ...s, [k]: e.target.value }))}
        className={input}
      />
    </label>
  );

  return (
    <section className="flex flex-col gap-4 rounded-xl border border-border bg-surface p-4 shadow-sm">
      <div className="grid gap-3 sm:grid-cols-2">
        <SupplierPicker
          label="Supplier"
          name={supplier.name ?? ''}
          supplierId={supplierId}
          placeholder="Start typing a supplier’s name"
          onChange={(name, picked) => {
            setSupplierId(picked?.id ?? null);
            setSupplier((s) =>
              picked
                ? { ...s, name: picked.name, email: picked.email, phone: picked.phone }
                : { ...s, name },
            );
          }}
        />
        {field('email', 'Supplier’s email', 'email')}
        {field('phone', 'Supplier’s phone', 'tel')}
        {field('vat_number', 'Supplier’s VAT number')}
      </div>
      <label className="flex flex-col gap-1 text-sm font-medium">
        What it’s for
        <input
          value={title}
          onChange={(e) => setTitle(e.target.value)}
          className={input}
          maxLength={160}
        />
      </label>
      <LinesEditor
        lines={lines}
        onChange={setLines}
        priceLabel={inclusive ? 'Price each (with VAT)' : 'Price each (before VAT)'}
      />
      {order.vat_registered ? (
        <label className="flex items-center gap-2 text-sm">
          <input
            type="checkbox"
            checked={inclusive}
            onChange={(e) => setInclusive(e.target.checked)}
            className="h-4 w-4"
          />{' '}
          Prices include VAT
        </label>
      ) : null}
      <p className="flex items-baseline justify-between border-t border-border pt-3">
        <span className="text-sm text-text-muted">
          Total{order.vat_registered ? ` (VAT ${money(totals.vat_minor)})` : ''}
        </span>
        <span className="text-xl font-bold tabular-nums">{money(totals.total_minor)}</span>
      </p>
      <div className="grid gap-3 sm:grid-cols-2">
        <label className="flex flex-col gap-1 text-sm font-medium">
          Deliver by
          <input
            type="date"
            value={expected}
            onChange={(e) => setExpected(e.target.value)}
            className={input}
          />
        </label>
        <JobSelect companyId={order.company_id} value={jobId} onChange={setJobId} />
      </div>
      <label className="flex flex-col gap-1 text-sm font-medium">
        Deliver to
        <textarea
          value={deliverTo}
          onChange={(e) => setDeliverTo(e.target.value)}
          rows={2}
          className="rounded-md border border-border bg-background px-3 py-2 font-normal"
        />
      </label>
      <FormMessage message={save.message ?? Object.values(save.fieldErrors)[0]} />
      <div className="flex flex-wrap gap-2">
        <Button
          type="button"
          onClick={async () => {
            const saved = dirty ? await store() : order;
            if (saved) onSend();
          }}
          loading={save.busy}
        >
          <Send aria-hidden className="h-4 w-4" /> Send to the supplier
        </Button>
        <Button
          type="button"
          variant="secondary"
          onClick={() => void store()}
          disabled={save.busy || !dirty}
        >
          <Save aria-hidden className="h-4 w-4" /> {dirty ? 'Save' : 'Saved'}
        </Button>
      </div>
    </section>
  );
}

function SendBox({
  order,
  onDone,
  onClose,
}: {
  order: PurchaseOrder;
  onDone: (o: PurchaseOrder) => void;
  onClose: () => void;
}) {
  const [to, setTo] = useState(order.supplier.email ?? '');
  const [message, setMessage] = useState('');
  const send = useSubmit();
  async function go(channel: 'email' | 'shared') {
    const done = await send.run(() =>
      sendJson<{ data: PurchaseOrder }>('POST', `purchasing/orders/${order.id}/send`, {
        channel,
        to: channel === 'email' ? to : null,
        message: message || null,
      }),
    );
    if (done) onDone(done.data);
  }
  return (
    <section
      role="dialog"
      aria-label="Send the order"
      className="flex flex-col gap-3 rounded-xl border-2 border-brand/40 bg-surface p-4 shadow-sm"
    >
      <h2 className="font-semibold">
        Send {order.number} to {order.supplier.name ?? 'the supplier'}
      </h2>
      <label className="flex flex-col gap-1 text-sm font-medium">
        Their email
        <input
          type="email"
          value={to}
          onChange={(e) => setTo(e.target.value)}
          className={input}
          placeholder="orders@supplier.co.za"
        />
      </label>
      <label className="flex flex-col gap-1 text-sm font-medium">
        A note (optional)
        <textarea
          value={message}
          onChange={(e) => setMessage(e.target.value)}
          rows={2}
          className="rounded-md border border-border bg-background px-3 py-2 font-normal"
          placeholder="Please call before delivery."
        />
      </label>
      <p className="text-xs text-text-muted">
        The PDF is attached. It asks them to put {order.number} on the delivery note and invoice.
      </p>
      <FormMessage message={send.message ?? Object.values(send.fieldErrors)[0]} />
      <div className="flex flex-wrap gap-2">
        <Button type="button" onClick={() => void go('email')} loading={send.busy} disabled={!to}>
          <Mail aria-hidden className="h-4 w-4" /> Email it
        </Button>
        <Button
          type="button"
          variant="secondary"
          onClick={() => void go('shared')}
          disabled={send.busy}
        >
          I sent the PDF myself
        </Button>
        <Button type="button" variant="ghost" onClick={onClose}>
          Not now
        </Button>
      </div>
    </section>
  );
}

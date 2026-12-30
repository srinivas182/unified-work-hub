import { Link, useNavigate, useParams } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import { ArrowLeft, Pencil, ShoppingCart, X } from 'lucide-react';
import { Button } from '../../components/ui';
import { useSubmit } from '../../lib/forms';
import { formatQuantity, money, sendJson } from '../../lib/quotes';
import {
  historyWords,
  orderLabel,
  requestLabel,
  requestSteps,
  usePurchaseRequest,
  type PurchaseOrder,
  type PurchaseRequest,
} from '../../lib/purchasing';
import { FormMessage } from '../auth/AuthLayout';
import { Chip, PhotoStrip, Steps } from './parts';
import { confirmAction } from '../../lib/confirm';

/** One purchase request: where it's got to, its photos and lines, and the next step for whoever is looking. */
export function RequestPage() {
  const { requestId } = useParams();
  const request = usePurchaseRequest(requestId);
  const act = useSubmit();
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const r = request.data;

  if (request.isLoading) return <p className="text-sm text-text-muted">Loading…</p>;
  if (!r) return <p className="text-sm text-text-muted">This request isn’t available.</p>;

  async function makeOrder() {
    const o = await act.run(() =>
      sendJson<{ data: PurchaseOrder }>('POST', `purchasing/requests/${r!.id}/order`),
    );
    if (o) {
      void queryClient.invalidateQueries({ queryKey: ['purchasing'] });
      navigate(`/purchases/orders/${o.data.id}`);
    }
  }

  async function cancel() {
    if (!(await confirmAction('Cancel this request?'))) return;
    const done = await act.run(() =>
      sendJson<{ data: PurchaseRequest }>('POST', `purchasing/requests/${r!.id}/cancel`),
    );
    if (done) queryClient.setQueryData(['purchasing', 'request', r!.id], done.data);
  }

  const when = (iso: string) =>
    new Date(iso).toLocaleString('en-ZA', {
      day: 'numeric',
      month: 'short',
      hour: '2-digit',
      minute: '2-digit',
    });

  return (
    <div className="mx-auto flex w-full max-w-2xl flex-col gap-4">
      <Link to="/purchases" className="inline-flex items-center gap-1 text-sm text-text-muted">
        <ArrowLeft aria-hidden className="h-4 w-4" /> Purchases
      </Link>
      <header className="flex flex-wrap items-start justify-between gap-3">
        <div className="min-w-0">
          <p className="font-mono text-sm text-text-muted">{r.number}</p>
          <h1 className="text-2xl font-bold break-words">{r.title}</h1>
          <p className="text-sm text-text-muted">
            Asked by {r.requested_by.name} · {when(r.requested_at)}
          </p>
        </div>
        <Chip status={r.status} label={requestLabel[r.status]} />
      </header>

      <section className="rounded-xl border border-border bg-surface p-4 shadow-sm">
        <Steps steps={requestSteps(r.status, r.order?.status ?? null)} />
        <p className="mt-3 text-sm">
          {r.status === 'awaiting_approval' &&
            'Waiting for approval. You’ll get a message when it’s decided.'}
          {r.status === 'approved' &&
            (r.can_order
              ? 'Approved. Make the order when you’re ready.'
              : 'Approved. A buyer will order it.')}
          {r.status === 'declined' && 'Not approved. Change it and ask again, or cancel it.'}
          {r.status === 'draft' && 'Not sent yet.'}
          {r.status === 'cancelled' && 'Cancelled.'}
          {r.status === 'ordered' && r.order ? (
            <>
              Ordered on{' '}
              <Link to={`/purchases/orders/${r.order.id}`} className="font-semibold underline">
                {r.order.number}
              </Link>{' '}
              · {orderLabel[r.order.status]}
            </>
          ) : null}
        </p>
        <div className="mt-3 flex flex-wrap gap-2">
          {r.can_order ? (
            <Button type="button" onClick={() => void makeOrder()} loading={act.busy}>
              <ShoppingCart aria-hidden className="h-4 w-4" /> Make the order
            </Button>
          ) : null}
          {r.can_edit ? (
            <Link
              to={`/purchases/new?edit=${r.id}`}
              className="inline-flex min-h-11 items-center gap-2 rounded-md border border-border bg-surface px-4 text-sm font-semibold hover:border-brand"
            >
              <Pencil aria-hidden className="h-4 w-4" />{' '}
              {r.status === 'declined' ? 'Change and ask again' : 'Change or send'}
            </Link>
          ) : null}
          {r.can_cancel ? (
            <Button type="button" variant="ghost" onClick={() => void cancel()} disabled={act.busy}>
              <X aria-hidden className="h-4 w-4" /> Cancel request
            </Button>
          ) : null}
        </div>
        <FormMessage message={act.message} />
      </section>

      {r.photos.length > 0 ? (
        <section className="rounded-xl border border-border bg-surface p-4 shadow-sm">
          <h2 className="mb-2 text-sm font-semibold">Photos</h2>
          <PhotoStrip photos={r.photos} />
        </section>
      ) : null}

      <section className="rounded-xl border border-border bg-surface p-4 shadow-sm">
        <ul className="divide-y divide-border">
          {r.lines.map((l) => (
            <li key={l.id} className="flex items-baseline justify-between gap-3 py-2">
              <span className="min-w-0">
                <span className="block">
                  {l.description}
                  {l.stock_item_id ? (
                    <span className="ml-2 rounded-full bg-brand/10 px-2 py-0.5 text-xs font-semibold text-brand">
                      Restock
                    </span>
                  ) : null}
                </span>
                <span className="text-sm text-text-muted">
                  {formatQuantity(l.quantity_milli)} × {money(l.unit_price_minor)}
                </span>
              </span>
              <span className="font-semibold tabular-nums">{money(l.total_minor)}</span>
            </li>
          ))}
        </ul>
        <p className="mt-2 flex items-baseline justify-between border-t border-border pt-2">
          <span className="text-sm text-text-muted">
            Total{r.vat_registered ? ` (VAT ${money(r.totals.vat_minor)})` : ''}
          </span>
          <span className="text-xl font-bold tabular-nums">{money(r.totals.total_minor)}</span>
        </p>
        <dl className="mt-3 grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-sm">
          {r.supplier.name ? (
            <>
              <dt className="text-text-muted">Supplier</dt>
              <dd>{r.supplier.name}</dd>
            </>
          ) : null}
          {r.needed_by ? (
            <>
              <dt className="text-text-muted">Needed by</dt>
              <dd>
                {new Date(r.needed_by).toLocaleDateString('en-ZA', {
                  day: 'numeric',
                  month: 'long',
                })}
              </dd>
            </>
          ) : null}
          {r.job ? (
            <>
              <dt className="text-text-muted">Job</dt>
              <dd>
                <Link to={`/jobs/${r.job.id}`} className="underline">
                  {r.job.reference}: {r.job.title}
                </Link>
              </dd>
            </>
          ) : null}
          {r.reason ? (
            <>
              <dt className="text-text-muted">Why</dt>
              <dd className="whitespace-pre-wrap">{r.reason}</dd>
            </>
          ) : null}
        </dl>
      </section>

      <section className="rounded-xl border border-border bg-surface p-4 shadow-sm">
        <h2 className="mb-2 text-sm font-semibold">History</h2>
        <ol className="flex flex-col gap-1 text-sm">
          {r.history.map((h, i) => (
            <li key={i} className="flex justify-between gap-3">
              <span>
                {historyWords(h.kind)}
                {h.by ? <span className="text-text-muted"> · {h.by}</span> : null}
              </span>
              <span className="whitespace-nowrap text-text-muted">{when(h.at)}</span>
            </li>
          ))}
        </ol>
      </section>
    </div>
  );
}

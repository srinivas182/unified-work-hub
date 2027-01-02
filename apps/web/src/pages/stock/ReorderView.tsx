import { useMemo, useState } from 'react';
import { Link } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import { CheckCircle2, ShoppingCart, Truck } from 'lucide-react';
import { Button } from '../../components/ui';
import { useSubmit } from '../../lib/forms';
import { money, sendJson } from '../../lib/quotes';
import { qty, toMilli, useReorders, type Reorder, type StockItem } from '../../lib/stock';
import { FormMessage } from '../auth/AuthLayout';
import { MoveDialog } from './StockDialogs';
import { LoadError, Loading } from '../../components/PageState';

/**
 * What to reorder (Sprint 40B, ADR-0113): things to buy, grouped by their
 * usual supplier, with one tap to ask to buy; vans and sites to fill from the
 * store; and what's already been asked for.
 */
export function ReorderView({
  companyId,
  canReorder,
  canDismiss,
}: {
  companyId: string;
  canReorder: boolean;
  canDismiss: boolean;
}) {
  const q = useReorders(companyId);
  const [fill, setFill] = useState<{ to: string; rows: Reorder[] }>();
  const d = q.data;
  if (!d) return q.error ? <LoadError error={q.error} onRetry={() => q.refetch()} /> : <Loading />;

  const bySupplier = groupBy(d.buy, (r) => r.supplier ?? '');
  const byPlace = groupBy(d.fill, (r) => r.location_id ?? '');
  const nothing = d.buy.length === 0 && d.fill.length === 0 && d.requested.length === 0;

  return (
    <div className="flex flex-col gap-5">
      {nothing ? (
        <p className="flex items-center gap-2 rounded-lg border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-900">
          <CheckCircle2 aria-hidden className="h-5 w-5" /> Nothing to reorder. Everything is above
          its reorder level.
        </p>
      ) : null}

      {d.buy.length > 0 ? (
        <section className="flex flex-col gap-3">
          <h2 className="text-lg font-semibold">To buy</h2>
          {Object.entries(bySupplier).map(([supplier, rows]) => (
            <BuyGroup
              key={supplier}
              companyId={companyId}
              supplier={supplier || null}
              rows={rows}
              canReorder={canReorder}
              canDismiss={canDismiss}
            />
          ))}
        </section>
      ) : null}

      {d.fill.length > 0 ? (
        <section className="flex flex-col gap-3">
          <h2 className="text-lg font-semibold">
            To fill from {d.from_place?.name ?? 'the store'}
          </h2>
          {Object.entries(byPlace).map(([placeId, rows]) => {
            const short = rows.filter((r) => r.in_store_milli < r.suggested_milli).length;
            return (
              <article
                key={placeId}
                className="flex flex-col gap-3 rounded-lg border border-border bg-surface p-4"
              >
                <header className="flex flex-wrap items-center gap-2">
                  <Truck aria-hidden className="h-5 w-5 text-brand" />
                  <h3 className="flex-1 font-semibold">{rows[0]?.place}</h3>
                  {canReorder && d.from_place ? (
                    <Button className="min-h-9 px-3" onClick={() => setFill({ to: placeId, rows })}>
                      Fill {rows[0]?.place} from {d.from_place.name}
                    </Button>
                  ) : null}
                </header>
                <ul className="divide-y divide-border text-sm">
                  {rows.map((r) => (
                    <li key={r.id} className="flex flex-wrap items-center gap-x-3 py-2">
                      <span className="min-w-[13rem] flex-1">
                        <Link
                          to={`/stock/items/${r.item_id}`}
                          className="font-medium hover:underline"
                        >
                          {r.name}
                        </Link>{' '}
                        <span className="text-text-muted">
                          · has {qty(r.on_hand_milli)} {r.unit}
                        </span>
                      </span>
                      <span className="tabular-nums">Take {qty(r.suggested_milli)}</span>
                      <span
                        className={`text-xs ${r.in_store_milli < r.suggested_milli ? 'font-semibold text-danger' : 'text-text-muted'}`}
                      >
                        {qty(r.in_store_milli)} in {d.from_place?.name ?? 'the store'}
                      </span>
                    </li>
                  ))}
                </ul>
                {short > 0 ? (
                  <p className="text-xs text-text-muted">
                    The store is short on {short === 1 ? 'one item' : `${short} items`}. Buying them
                    is listed under To buy once the store gets down to its own level.
                  </p>
                ) : null}
              </article>
            );
          })}
        </section>
      ) : null}

      {d.requested.length > 0 ? (
        <section className="flex flex-col gap-2">
          <h2 className="text-lg font-semibold">Already asked for</h2>
          <ul className="divide-y divide-border rounded-lg border border-border text-sm">
            {d.requested.map((r) => (
              <li key={r.id} className="flex flex-wrap items-center gap-x-3 px-3 py-2">
                <span className="min-w-[10rem] flex-1">{r.name}</span>
                {r.request_id ? (
                  <Link
                    to={`/purchases/requests/${r.request_id}`}
                    className="font-semibold text-brand hover:underline"
                  >
                    {r.request_number}
                  </Link>
                ) : null}
                <span className="text-xs text-text-muted">Goes into stock when it arrives</span>
              </li>
            ))}
          </ul>
        </section>
      ) : null}

      {fill ? (
        <MoveDialog
          companyId={companyId}
          from={d.from_place?.id}
          to={fill.to}
          onClose={() => setFill(undefined)}
          suggest={fill.rows.map((r) => ({
            item: {
              id: r.item_id,
              name: r.name,
              sku: r.sku,
              unit: r.unit,
              cost_minor: r.cost_minor,
            } as StockItem,
            quantity_milli:
              Math.min(r.suggested_milli, Math.max(0, r.in_store_milli)) || r.suggested_milli,
          }))}
        />
      ) : null}
    </div>
  );
}

function BuyGroup({
  companyId,
  supplier,
  rows,
  canReorder,
  canDismiss,
}: {
  companyId: string;
  supplier: string | null;
  rows: Reorder[];
  canReorder: boolean;
  canDismiss: boolean;
}) {
  const [qtys, setQtys] = useState<Record<string, string>>(() =>
    Object.fromEntries(rows.map((r) => [r.id, String(r.suggested_milli / 1000)])),
  );
  const [picked, setPicked] = useState<Record<string, boolean>>(() =>
    Object.fromEntries(rows.map((r) => [r.id, true])),
  );
  const submit = useSubmit();
  const queryClient = useQueryClient();
  const [made, setMade] = useState<{ id: string; number: string; status: string }[]>();
  const chosen = rows.filter((r) => picked[r.id]);
  const total = useMemo(
    () =>
      chosen.reduce(
        (s, r) => s + Math.round(((toMilli(qtys[r.id] ?? '') ?? 0) * r.cost_minor) / 1000),
        0,
      ),
    [chosen, qtys],
  );

  async function ask() {
    const r = await submit.run(() =>
      sendJson<{ data: { id: string; number: string; status: string }[] }>(
        'POST',
        'stock/reorders/request',
        {
          company_id: companyId,
          send: true,
          lines: chosen.map((x) => ({
            reorder_id: x.id,
            quantity_milli: toMilli(qtys[x.id] ?? '') ?? 0,
          })),
        },
      ),
    );
    if (r) {
      setMade(r.data);
      void queryClient.invalidateQueries({ queryKey: ['stock'] });
      void queryClient.invalidateQueries({ queryKey: ['purchasing'] });
    }
  }
  async function notNow(id: string) {
    const r = await submit.run(() => sendJson('POST', `stock/reorders/${id}/dismiss`));
    if (r !== undefined) void queryClient.invalidateQueries({ queryKey: ['stock'] });
  }

  return (
    <article className="flex flex-col gap-3 rounded-lg border border-border bg-surface p-4">
      <header className="flex flex-wrap items-center gap-2">
        <ShoppingCart aria-hidden className="h-5 w-5 text-brand" />
        <h3 className="flex-1 font-semibold">{supplier ?? 'No usual supplier yet'}</h3>
        <span className="text-sm text-text-muted">About {money(total)} excl. VAT</span>
      </header>
      {made ? (
        <p role="status" className="rounded-md bg-emerald-50 p-3 text-sm text-emerald-900">
          {made.map((m) => (
            <span key={m.id}>
              Asked to buy on{' '}
              <Link to={`/purchases/requests/${m.id}`} className="font-semibold underline">
                {m.number}
              </Link>
              {m.status === 'approved'
                ? ', approved and ready to order.'
                : ', waiting for approval.'}
            </span>
          ))}
        </p>
      ) : null}
      <ul className="divide-y divide-border text-sm">
        {rows.map((r) => (
          <li key={r.id} className="flex flex-wrap items-center gap-3 py-2">
            {canReorder ? (
              <input
                type="checkbox"
                aria-label={`Include ${r.name}`}
                checked={!!picked[r.id]}
                onChange={(e) => setPicked((p) => ({ ...p, [r.id]: e.target.checked }))}
                className="h-4 w-4"
              />
            ) : null}
            <span className="min-w-[13rem] flex-1">
              <Link to={`/stock/items/${r.item_id}`} className="font-medium hover:underline">
                {r.name}
              </Link>
              <span className="block text-xs text-text-muted">
                {qty(r.on_hand_milli)} {r.unit} left{r.place ? ` in ${r.place}` : ''} ·{' '}
                {money(r.cost_minor)} each
              </span>
            </span>
            <label className="ml-7 flex items-center gap-2 sm:ml-0">
              <span className="text-xs text-text-muted">Order</span>
              <input
                aria-label={`How many ${r.name} to order`}
                inputMode="decimal"
                value={qtys[r.id] ?? ''}
                disabled={!canReorder}
                onChange={(e) => setQtys((s) => ({ ...s, [r.id]: e.target.value }))}
                className="h-9 w-20 rounded-md border border-border bg-background px-2 text-right"
              />
              <span className="text-xs text-text-muted">{r.unit}</span>
            </label>
            {canDismiss ? (
              <button
                type="button"
                onClick={() => void notNow(r.id)}
                className="text-xs text-text-muted underline-offset-2 hover:underline"
              >
                Not now
              </button>
            ) : null}
          </li>
        ))}
      </ul>
      <FormMessage message={submit.message ?? Object.values(submit.fieldErrors)[0]} />
      {canReorder && !made ? (
        <div className="flex justify-end">
          <Button onClick={ask} disabled={submit.busy || chosen.length === 0}>
            {submit.busy
              ? 'Asking…'
              : `Ask to buy ${chosen.length === 1 ? 'it' : `these ${chosen.length}`}${supplier ? ` from ${supplier}` : ''}`}
          </Button>
        </div>
      ) : null}
    </article>
  );
}

function groupBy<T>(rows: T[], key: (r: T) => string): Record<string, T[]> {
  const out: Record<string, T[]> = {};
  for (const r of rows) (out[key(r)] ??= []).push(r);
  return out;
}

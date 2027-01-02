import { useState, type FormEvent } from 'react';
import { Link, useParams } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import { ArrowLeft, ArrowLeftRight, PackagePlus, Pencil } from 'lucide-react';
import { Button, Field } from '../../components/ui';
import { useSubmit } from '../../lib/forms';
import { money, sendJson } from '../../lib/quotes';
import {
  movementLabel,
  qty,
  toMilli,
  useStockItem,
  type StockItemShow,
  type StockPlaceLevel,
} from '../../lib/stock';
import { FormMessage } from '../auth/AuthLayout';
import { SupplierPicker } from '../purchases/SupplierPicker';
import { MoveDialog, ReceiveDialog } from './StockDialogs';
import { Dialog } from '../../components/ui/Dialog';
import { placeIcon } from './placeIcon';
import { LoadError, Loading } from '../../components/PageState';

/** One stock item (Sprint 40A): where it is, each place's reorder level, and every movement. */
export function StockItemPage() {
  const { id } = useParams();
  const q = useStockItem(id);
  const [open, setOpen] = useState<'receive' | 'move' | 'edit' | null>(null);
  const [levelFor, setLevelFor] = useState<StockPlaceLevel>();
  const [correct, setCorrect] = useState<StockPlaceLevel>();
  const item = q.data;
  if (!item)
    return q.error ? (
      <LoadError
        error={q.error}
        onRetry={() => q.refetch()}
        notFound="That item isn’t there, or you can’t see it."
      />
    ) : (
      <Loading />
    );

  return (
    <div className="flex flex-col gap-4">
      <Link to="/stock" className="flex items-center gap-1 text-sm text-text-muted hover:underline">
        <ArrowLeft aria-hidden className="h-4 w-4" /> Stock
      </Link>
      <header className="flex flex-wrap items-start gap-3">
        <div className="flex-1">
          <h1 className="text-2xl font-semibold">{item.name}</h1>
          <p className="text-sm text-text-muted">
            {item.sku}
            {item.barcode ? ` · barcode ${item.barcode}` : ''}
            {item.category ? ` · ${item.category}` : ''}
            {item.supplier_name ? ` · from ${item.supplier_name}` : ''}
          </p>
        </div>
        {item.can_move ? (
          <>
            <Button variant="secondary" onClick={() => setOpen('receive')}>
              <PackagePlus aria-hidden className="h-4 w-4" /> Receive
            </Button>
            <Button variant="secondary" onClick={() => setOpen('move')}>
              <ArrowLeftRight aria-hidden className="h-4 w-4" /> Move
            </Button>
          </>
        ) : null}
        {item.can_manage ? (
          <Button variant="secondary" onClick={() => setOpen('edit')}>
            <Pencil aria-hidden className="h-4 w-4" /> Change
          </Button>
        ) : null}
      </header>

      <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <Fact
          label="On hand"
          value={`${qty(item.on_hand_milli)} ${item.unit}`}
          warn={item.low || item.below_zero}
          note={
            item.below_zero
              ? 'Below zero somewhere: count it'
              : item.low
                ? 'Running low'
                : undefined
          }
        />
        <Fact label="Worth" value={money(item.value_minor)} note="At average cost, excl. VAT" />
        <Fact
          label="Cost each"
          value={money(item.cost_minor)}
          note={
            item.sell_price_minor !== null ? `Sells for ${money(item.sell_price_minor)}` : undefined
          }
        />
        <Fact
          label="Reorder"
          value={
            item.reorder_level_milli !== null
              ? `At ${qty(item.reorder_level_milli)} ${item.unit}`
              : 'Not set'
          }
          note={
            item.reorder_to_milli !== null
              ? `Order up to ${qty(item.reorder_to_milli)} ${item.unit}`
              : undefined
          }
        />
      </div>

      <section className="flex flex-col gap-2">
        <h2 className="text-lg font-semibold">Where it is</h2>
        <div className="overflow-hidden rounded-lg border border-border">
          <table className="w-full text-sm">
            <thead className="bg-surface text-left text-xs text-text-muted">
              <tr>
                <th className="px-3 py-2 font-semibold">Place</th>
                <th className="px-3 py-2 text-right font-semibold">On hand</th>
                <th className="hidden px-3 py-2 text-right font-semibold sm:table-cell">
                  Reorder at
                </th>
                <th className="hidden px-3 py-2 text-right font-semibold sm:table-cell">
                  Fill up to
                </th>
                <th className="px-3 py-2">
                  <span className="sr-only">Actions</span>
                </th>
              </tr>
            </thead>
            <tbody className="divide-y divide-border">
              {item.places.map((p) => {
                const Icon = placeIcon[p.kind];
                return (
                  <tr key={p.location_id}>
                    <td className="px-3 py-2.5">
                      <span className="flex items-center gap-2">
                        <Icon aria-hidden className="h-4 w-4 text-text-muted" /> {p.name}
                        {p.low ? (
                          <span className="rounded-full bg-amber-100 px-2 text-xs font-semibold text-amber-950">
                            Low
                          </span>
                        ) : null}
                      </span>
                      {p.counted_at ? (
                        <span className="text-xs text-text-muted">
                          Counted{' '}
                          {new Date(p.counted_at).toLocaleDateString('en-ZA', {
                            day: 'numeric',
                            month: 'short',
                          })}
                        </span>
                      ) : null}
                    </td>
                    <td
                      className={`px-3 py-2.5 text-right tabular-nums ${p.on_hand_milli < 0 ? 'font-semibold text-danger' : ''}`}
                    >
                      {qty(p.on_hand_milli)}
                    </td>
                    <td className="hidden px-3 py-2.5 text-right tabular-nums sm:table-cell">
                      {p.min_milli !== null ? qty(p.min_milli) : '—'}
                    </td>
                    <td className="hidden px-3 py-2.5 text-right tabular-nums sm:table-cell">
                      {p.max_milli !== null ? qty(p.max_milli) : '—'}
                    </td>
                    <td className="px-3 py-2 text-right">
                      {item.can_manage ? (
                        <span className="flex justify-end gap-1">
                          <Button
                            variant="ghost"
                            className="min-h-9 px-2"
                            onClick={() => setLevelFor(p)}
                          >
                            Levels
                          </Button>
                          <Button
                            variant="ghost"
                            className="min-h-9 px-2"
                            onClick={() => setCorrect(p)}
                          >
                            Correct
                          </Button>
                        </span>
                      ) : null}
                    </td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        </div>
      </section>

      <section className="flex flex-col gap-2">
        <h2 className="text-lg font-semibold">What happened</h2>
        {item.movements.length === 0 ? (
          <p className="text-sm text-text-muted">
            Nothing yet. Receiving stock starts the history.
          </p>
        ) : (
          <ol className="divide-y divide-border rounded-lg border border-border">
            {item.movements.map((m) => (
              <li
                key={m.id}
                className="flex flex-wrap items-center gap-x-3 gap-y-0.5 px-3 py-2 text-sm"
              >
                <span
                  className={`w-16 text-right font-semibold tabular-nums ${m.quantity_milli < 0 ? 'text-danger' : 'text-emerald-700'}`}
                >
                  {m.quantity_milli > 0 ? '+' : ''}
                  {qty(m.quantity_milli)}
                </span>
                <span className="flex-1">
                  {movementLabel[m.kind]} · {m.location}
                  {m.reason ? <span className="text-text-muted"> · {m.reason}</span> : null}
                  {m.job_id ? (
                    <>
                      {' · '}
                      <Link to={`/jobs/${m.job_id}`} className="text-brand hover:underline">
                        the job
                      </Link>
                    </>
                  ) : null}
                </span>
                <span className="text-xs text-text-muted">
                  {m.by} ·{' '}
                  {new Date(m.at).toLocaleString('en-ZA', {
                    day: 'numeric',
                    month: 'short',
                    hour: '2-digit',
                    minute: '2-digit',
                  })}{' '}
                  · {qty(m.on_hand_after_milli)} left
                </span>
              </li>
            ))}
          </ol>
        )}
      </section>

      {open === 'receive' ? (
        <ReceiveDialog companyId={item.company_id} onClose={() => setOpen(null)} />
      ) : null}
      {open === 'move' ? (
        <MoveDialog
          companyId={item.company_id}
          onClose={() => setOpen(null)}
          suggest={[{ item, quantity_milli: 1000 }]}
        />
      ) : null}
      {open === 'edit' ? <EditItem item={item} onClose={() => setOpen(null)} /> : null}
      {levelFor ? (
        <LevelDialog item={item} place={levelFor} onClose={() => setLevelFor(undefined)} />
      ) : null}
      {correct ? (
        <CorrectDialog item={item} place={correct} onClose={() => setCorrect(undefined)} />
      ) : null}
    </div>
  );
}

function Fact({
  label,
  value,
  note,
  warn,
}: {
  label: string;
  value: string;
  note?: string;
  warn?: boolean;
}) {
  return (
    <section
      className={`flex flex-col gap-1 rounded-lg border p-4 ${warn ? 'border-amber-300 bg-amber-50' : 'border-border bg-surface'}`}
    >
      <p className="text-sm text-text-muted">{label}</p>
      <p className="text-xl font-semibold tabular-nums">{value}</p>
      {note ? <p className="text-xs text-text-muted">{note}</p> : null}
    </section>
  );
}

function useSaved(onClose: () => void) {
  const queryClient = useQueryClient();
  return () => {
    void queryClient.invalidateQueries({ queryKey: ['stock'] });
    onClose();
  };
}

function LevelDialog({
  item,
  place,
  onClose,
}: {
  item: StockItemShow;
  place: StockPlaceLevel;
  onClose: () => void;
}) {
  const submit = useSubmit();
  const saved = useSaved(onClose);
  async function save(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const f = new FormData(e.currentTarget);
    const r = await submit.run(() =>
      sendJson('PUT', `stock/items/${item.id}/levels/${place.location_id}`, {
        min_milli: toMilli(String(f.get('min') ?? '')),
        max_milli: toMilli(String(f.get('max') ?? '')),
      }),
    );
    if (r) saved();
  }
  return (
    <Dialog
      title={`Levels for ${place.name}`}
      subtitle={`${item.name}. When ${place.name} gets down to the reorder level, it shows as low and is topped up to the fill level.`}
      onClose={onClose}
    >
      <form onSubmit={save} className="grid gap-3 sm:grid-cols-2">
        <Field
          label="Reorder at"
          name="min"
          inputMode="decimal"
          defaultValue={place.min_milli !== null ? place.min_milli / 1000 : ''}
          error={submit.fieldErrors.min_milli}
        />
        <Field
          label="Fill up to"
          name="max"
          inputMode="decimal"
          defaultValue={place.max_milli !== null ? place.max_milli / 1000 : ''}
          error={submit.fieldErrors.max_milli}
        />
        <div className="sm:col-span-2">
          <FormMessage message={submit.message} />
          <div className="flex justify-end gap-2">
            <Button type="button" variant="secondary" onClick={onClose}>
              Cancel
            </Button>
            <Button type="submit" disabled={submit.busy}>
              Save
            </Button>
          </div>
        </div>
      </form>
    </Dialog>
  );
}

function CorrectDialog({
  item,
  place,
  onClose,
}: {
  item: StockItemShow;
  place: StockPlaceLevel;
  onClose: () => void;
}) {
  const submit = useSubmit();
  const saved = useSaved(onClose);
  const [value, setValue] = useState(String(place.on_hand_milli / 1000));
  const n = toMilli(value);
  const diff = n === null ? null : n - place.on_hand_milli;
  async function save(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const reason = String(new FormData(e.currentTarget).get('reason') ?? '').trim();
    const r = await submit.run(() =>
      sendJson('POST', `stock/items/${item.id}/adjust`, {
        location_id: place.location_id,
        on_hand_milli: n ?? 0,
        reason,
      }),
    );
    if (r) saved();
  }
  return (
    <Dialog
      title={`Correct ${place.name}`}
      subtitle={`${item.name} shows ${qty(place.on_hand_milli)} ${item.unit} here.`}
      onClose={onClose}
    >
      <form onSubmit={save} className="flex flex-col gap-3">
        <Field
          label="There are really"
          inputMode="decimal"
          value={value}
          onChange={(e) => setValue(e.target.value)}
          hint={
            diff !== null && diff !== 0
              ? `${diff > 0 ? '+' : ''}${qty(diff)} ${item.unit}, worth ${money(Math.round((diff * item.cost_minor) / 1000))}`
              : undefined
          }
          error={submit.fieldErrors.on_hand_milli}
        />
        <Field
          label="Why"
          name="reason"
          required
          placeholder="Damaged, lost, found…"
          error={submit.fieldErrors.reason}
        />
        <FormMessage message={submit.message} />
        <div className="flex justify-end gap-2">
          <Button type="button" variant="secondary" onClick={onClose}>
            Cancel
          </Button>
          <Button type="submit" disabled={submit.busy || diff === null || diff === 0}>
            Correct
          </Button>
        </div>
      </form>
    </Dialog>
  );
}

function EditItem({ item, onClose }: { item: StockItemShow; onClose: () => void }) {
  const submit = useSubmit();
  const saved = useSaved(onClose);
  const [supplier, setSupplier] = useState<{ name: string; id: string | null }>({
    name: item.supplier_name ?? '',
    id: item.supplier_id,
  });
  async function save(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const f = new FormData(e.currentTarget);
    const text = (k: string) => String(f.get(k) ?? '').trim();
    const r = await submit.run(() =>
      sendJson('PATCH', `stock/items/${item.id}`, {
        supplier_id: supplier.id,
        supplier_name: supplier.name.trim() || null,
        name: text('name'),
        sku: text('sku'),
        unit: text('unit') || 'each',
        barcode: text('barcode') || null,
        category: text('category') || null,
        reorder_level_milli: toMilli(text('reorder')),
        reorder_to_milli: toMilli(text('reorder_to')),
      }),
    );
    if (r) saved();
  }
  const e = submit.fieldErrors;
  return (
    <Dialog title="Change item" onClose={onClose}>
      <form onSubmit={save} className="grid gap-3 sm:grid-cols-2">
        <div className="sm:col-span-2">
          <Field label="Name" name="name" required defaultValue={item.name} error={e.name} />
        </div>
        <Field label="Code (SKU)" name="sku" required defaultValue={item.sku} error={e.sku} />
        <Field label="Barcode" name="barcode" defaultValue={item.barcode ?? ''} error={e.barcode} />
        <Field label="Counted in" name="unit" defaultValue={item.unit} />
        <Field label="Group" name="category" defaultValue={item.category ?? ''} />
        <div className="sm:col-span-2">
          <SupplierPicker
            label="Usual supplier"
            name={supplier.name}
            supplierId={supplier.id}
            placeholder="Who you reorder from"
            onChange={(name, found) => setSupplier({ name, id: found?.id ?? null })}
          />
        </div>
        <Field
          label="Reorder when down to"
          name="reorder"
          inputMode="decimal"
          defaultValue={item.reorder_level_milli !== null ? item.reorder_level_milli / 1000 : ''}
        />
        <Field
          label="Order up to"
          name="reorder_to"
          inputMode="decimal"
          defaultValue={item.reorder_to_milli !== null ? item.reorder_to_milli / 1000 : ''}
        />
        <div className="sm:col-span-2">
          <FormMessage message={submit.message} />
          <div className="flex justify-end gap-2">
            <Button type="button" variant="secondary" onClick={onClose}>
              Cancel
            </Button>
            <Button type="submit" disabled={submit.busy}>
              Save
            </Button>
          </div>
        </div>
      </form>
    </Dialog>
  );
}

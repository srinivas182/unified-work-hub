import { useMemo, useState, type FormEvent, type ReactNode } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { Minus, Plus, ScanLine, Trash2, X } from 'lucide-react';
import { Button, Field } from '../../components/ui';
import { useSubmit } from '../../lib/forms';
import { money, sendJson } from '../../lib/quotes';
import {
  kindLabel,
  qty,
  toMilli,
  toMinor,
  useStock,
  useStockPlaces,
  type PlaceKind,
  type StockItem,
} from '../../lib/stock';
import { FormMessage } from '../auth/AuthLayout';
import { SupplierPicker } from '../purchases/SupplierPicker';

/* The stock forms (Sprint 40A): add an item or a place, receive, move and count. */

export function Dialog({
  title,
  subtitle,
  onClose,
  children,
  wide,
}: {
  title: string;
  subtitle?: string;
  onClose: () => void;
  children: ReactNode;
  wide?: boolean;
}) {
  return (
    <div
      className="fixed inset-0 z-40 flex items-end justify-center bg-black/40 p-0 sm:items-center sm:p-4"
      onClick={onClose}
    >
      <section
        role="dialog"
        aria-modal="true"
        aria-label={title}
        className={`flex max-h-[92vh] w-full ${wide ? 'max-w-2xl' : 'max-w-lg'} flex-col gap-4 overflow-y-auto rounded-t-2xl bg-background p-5 shadow-xl sm:rounded-lg`}
        onClick={(e) => e.stopPropagation()}
      >
        <header className="flex items-start gap-2">
          <div className="flex-1">
            <h2 className="text-lg font-semibold">{title}</h2>
            {subtitle ? <p className="text-sm text-text-muted">{subtitle}</p> : null}
          </div>
          <button
            type="button"
            onClick={onClose}
            aria-label="Close"
            className="rounded p-1 hover:bg-surface"
          >
            <X aria-hidden className="h-5 w-5" />
          </button>
        </header>
        {children}
      </section>
    </div>
  );
}

function useRefresh() {
  const queryClient = useQueryClient();
  return () => void queryClient.invalidateQueries({ queryKey: ['stock'] });
}

export function AddItemDialog({
  companyId,
  onClose,
  onAdded,
}: {
  companyId: string;
  onClose: () => void;
  onAdded: (id: string) => void;
}) {
  const submit = useSubmit();
  const refresh = useRefresh();
  const [supplier, setSupplier] = useState<{ name: string; id: string | null }>({
    name: '',
    id: null,
  });
  async function save(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const f = new FormData(e.currentTarget);
    const text = (k: string) => String(f.get(k) ?? '').trim();
    const r = await submit.run(() =>
      sendJson<{ data: StockItem }>('POST', 'stock/items', {
        supplier_id: supplier.id,
        supplier_name: supplier.name.trim() || null,
        company_id: companyId,
        name: text('name'),
        sku: text('sku'),
        unit: text('unit') || 'each',
        barcode: text('barcode') || null,
        category: text('category') || null,
        cost_minor: toMinor(text('cost')) ?? 0,
        sell_price_minor: toMinor(text('sell')),
        reorder_level_milli: toMilli(text('reorder')),
        reorder_to_milli: toMilli(text('reorder_to')),
      }),
    );
    if (r) {
      refresh();
      onAdded(r.data.id);
    }
  }
  const e = submit.fieldErrors;
  return (
    <Dialog
      title="Add a stock item"
      subtitle="Only the name and code are needed. Add the rest later."
      onClose={onClose}
    >
      <form onSubmit={save} className="grid gap-3 sm:grid-cols-2">
        <div className="sm:col-span-2">
          <Field
            label="Name"
            name="name"
            required
            placeholder="Cat6 cable, 305 m box"
            error={e.name}
          />
        </div>
        <Field label="Code (SKU)" name="sku" required placeholder="CAT6-305" error={e.sku} />
        <Field label="Barcode" name="barcode" placeholder="Scan or type" error={e.barcode} />
        <Field label="Counted in" name="unit" placeholder="each, box, m, litre" error={e.unit} />
        <Field label="Group" name="category" placeholder="Cabling" error={e.category} />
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
          label="Cost each (excl. VAT)"
          name="cost"
          inputMode="decimal"
          placeholder="R 0.00"
          hint="Deliveries update this automatically."
          error={e.cost_minor}
        />
        <Field
          label="Selling price (optional)"
          name="sell"
          inputMode="decimal"
          placeholder="R 0.00"
        />
        <Field
          label="Reorder when down to"
          name="reorder"
          inputMode="decimal"
          hint="Across all places. Leave empty to not reorder."
          error={e.reorder_level_milli}
        />
        <Field
          label="Order up to"
          name="reorder_to"
          inputMode="decimal"
          error={e.reorder_to_milli}
        />
        <div className="sm:col-span-2">
          <FormMessage message={submit.message} />
          <div className="flex justify-end gap-2">
            <Button type="button" variant="secondary" onClick={onClose}>
              Cancel
            </Button>
            <Button type="submit" disabled={submit.busy}>
              {submit.busy ? 'Adding…' : 'Add item'}
            </Button>
          </div>
        </div>
      </form>
    </Dialog>
  );
}

export function AddPlaceDialog({ companyId, onClose }: { companyId: string; onClose: () => void }) {
  const submit = useSubmit();
  const refresh = useRefresh();
  const [kind, setKind] = useState<PlaceKind>('store');
  async function save(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const name = String(new FormData(e.currentTarget).get('name') ?? '').trim();
    const r = await submit.run(() =>
      sendJson('POST', 'stock/locations', { company_id: companyId, name, kind }),
    );
    if (r) {
      refresh();
      onClose();
    }
  }
  return (
    <Dialog title="Add a place for stock" onClose={onClose}>
      <form onSubmit={save} className="flex flex-col gap-3">
        <fieldset className="flex flex-col gap-1.5">
          <legend className="text-sm font-semibold">What is it?</legend>
          <div className="grid grid-cols-3 gap-2">
            {(['store', 'van', 'site'] as const).map((k) => (
              <label
                key={k}
                className={`flex min-h-11 cursor-pointer items-center justify-center rounded-md border text-sm ${kind === k ? 'border-brand bg-brand/10 font-semibold' : 'border-border'}`}
              >
                <input
                  type="radio"
                  name="kind"
                  value={k}
                  checked={kind === k}
                  onChange={() => setKind(k)}
                  className="sr-only"
                />
                {kindLabel[k]}
              </label>
            ))}
          </div>
        </fieldset>
        <Field
          label="Name"
          name="name"
          required
          placeholder={
            kind === 'van' ? 'Van 1 (Sipho)' : kind === 'site' ? 'Menlyn site' : 'Main store'
          }
          error={submit.fieldErrors.name}
        />
        <FormMessage message={submit.message} />
        <div className="flex justify-end gap-2">
          <Button type="button" variant="secondary" onClick={onClose}>
            Cancel
          </Button>
          <Button type="submit" disabled={submit.busy}>
            Add place
          </Button>
        </div>
      </form>
    </Dialog>
  );
}

interface Line {
  key: number;
  item?: StockItem;
  quantity: string;
  cost: string;
}

/** Finds an item by typing a name or scanning a barcode into the same box. */
export function ItemFinder({
  items,
  onPick,
  label = 'Add an item',
}: {
  items: StockItem[];
  onPick: (item: StockItem) => void;
  label?: string;
}) {
  const [text, setText] = useState('');
  const term = text.trim().toLowerCase();
  const matches = useMemo(
    () =>
      term === ''
        ? []
        : items
            .filter(
              (i) =>
                i.name.toLowerCase().includes(term) ||
                i.sku.toLowerCase().includes(term) ||
                i.barcode === text.trim(),
            )
            .slice(0, 6),
    [items, term, text],
  );
  function choose(item: StockItem) {
    onPick(item);
    setText('');
  }
  return (
    <div className="relative">
      <label className="flex min-h-11 items-center gap-2 rounded-md border border-border bg-surface px-3 text-sm">
        <ScanLine aria-hidden className="h-4 w-4 text-text-muted" />
        <span className="sr-only">{label}</span>
        <input
          value={text}
          onChange={(e) => setText(e.target.value)}
          onKeyDown={(e) => {
            if (e.key === 'Enter') {
              e.preventDefault();
              const exact = items.find(
                (i) => i.barcode === text.trim() || i.sku === text.trim().toUpperCase(),
              );
              const pick = exact ?? matches[0];
              if (pick) choose(pick);
            }
          }}
          placeholder={`${label}: type a name or scan`}
          className="min-h-10 flex-1 bg-transparent outline-none"
        />
      </label>
      {matches.length > 0 ? (
        <ul className="absolute z-10 mt-1 w-full overflow-hidden rounded-md border border-border bg-background shadow-lg">
          {matches.map((i) => (
            <li key={i.id}>
              <button
                type="button"
                onClick={() => choose(i)}
                className="flex w-full items-center justify-between gap-2 px-3 py-2 text-left text-sm hover:bg-surface"
              >
                <span>
                  {i.name} <span className="text-text-muted">· {i.sku}</span>
                </span>
                <span className="text-xs text-text-muted">
                  {qty(i.on_hand_milli)} {i.unit} in stock
                </span>
              </button>
            </li>
          ))}
        </ul>
      ) : null}
    </div>
  );
}

function Stepper({
  value,
  onChange,
  label,
  error,
}: {
  value: string;
  onChange: (v: string) => void;
  label: string;
  error?: boolean;
}) {
  const n = toMilli(value) ?? 0;
  return (
    <div className="flex items-center rounded-md border border-border">
      <button
        type="button"
        aria-label={`Less ${label}`}
        onClick={() => onChange(String(Math.max(0, n - 1000) / 1000))}
        className="grid h-10 w-9 place-items-center hover:bg-surface"
      >
        <Minus aria-hidden className="h-4 w-4" />
      </button>
      <input
        aria-label={label}
        aria-invalid={error ? true : undefined}
        inputMode="decimal"
        value={value}
        onChange={(e) => onChange(e.target.value)}
        className={`h-10 w-16 bg-transparent text-center text-sm ${error ? 'text-danger' : ''}`}
      />
      <button
        type="button"
        aria-label={`More ${label}`}
        onClick={() => onChange(String((n + 1000) / 1000))}
        className="grid h-10 w-9 place-items-center hover:bg-surface"
      >
        <Plus aria-hidden className="h-4 w-4" />
      </button>
    </div>
  );
}

export function ReceiveDialog({
  companyId,
  onClose,
  placeId,
}: {
  companyId: string;
  onClose: () => void;
  placeId?: string;
}) {
  const places = useStockPlaces(companyId);
  const items = useStock(companyId, {});
  const submit = useSubmit();
  const refresh = useRefresh();
  const [place, setPlace] = useState(placeId ?? '');
  const [lines, setLines] = useState<Line[]>([]);
  const [note, setNote] = useState('');
  const [done, setDone] = useState<number>();
  const chosen = place || places.data?.[0]?.id || '';
  const total = lines.reduce(
    (s, l) =>
      s +
      Math.round(
        ((toMilli(l.quantity) ?? 0) * (toMinor(l.cost) ?? l.item?.cost_minor ?? 0)) / 1000,
      ),
    0,
  );

  async function save() {
    const r = await submit.run(() =>
      sendJson<{ data: { value_minor: number } }>('POST', 'stock/receive', {
        company_id: companyId,
        location_id: chosen,
        note: note.trim() || null,
        lines: lines.map((l) => ({
          item_id: l.item?.id,
          quantity_milli: toMilli(l.quantity) ?? 0,
          unit_cost_minor: toMinor(l.cost),
        })),
      }),
    );
    if (r) {
      refresh();
      setDone(r.data.value_minor);
    }
  }

  return (
    <Dialog
      title="Receive stock"
      subtitle="For stock that came without a purchase order. Deliveries on an order are received from the order."
      onClose={onClose}
      wide
    >
      {done !== undefined ? (
        <div className="flex flex-col gap-3">
          <p role="status" className="rounded-md bg-emerald-50 p-3 text-sm text-emerald-900">
            Received {lines.length} {lines.length === 1 ? 'item' : 'items'} worth {money(done)}.
          </p>
          <div className="flex justify-end gap-2">
            <Button
              variant="secondary"
              onClick={() => {
                setLines([]);
                setDone(undefined);
              }}
            >
              Receive more
            </Button>
            <Button onClick={onClose}>Done</Button>
          </div>
        </div>
      ) : (
        <>
          <PlaceSelect label="Into" value={chosen} onChange={setPlace} places={places.data ?? []} />
          <ItemFinder
            items={items.data?.data ?? []}
            onPick={(item) =>
              setLines((ls) =>
                ls.some((l) => l.item?.id === item.id)
                  ? ls
                  : [...ls, { key: Date.now(), item, quantity: '1', cost: '' }],
              )
            }
          />
          <LineTable
            lines={lines}
            setLines={setLines}
            withCost
            empty="Scan or search for what arrived."
          />
          <Field
            label="Note (optional)"
            value={note}
            onChange={(e) => setNote(e.target.value)}
            placeholder="Counter purchase at Rectron"
          />
          <FormMessage message={submit.message ?? Object.values(submit.fieldErrors)[0]} />
          <div className="flex items-center justify-between gap-2">
            <p className="text-sm text-text-muted">Worth {money(total)} excl. VAT</p>
            <Button onClick={save} disabled={submit.busy || lines.length === 0 || !chosen}>
              {submit.busy ? 'Receiving…' : 'Receive'}
            </Button>
          </div>
        </>
      )}
    </Dialog>
  );
}

export function MoveDialog({
  companyId,
  onClose,
  from: initialFrom,
  to: initialTo,
  suggest,
}: {
  companyId: string;
  onClose: () => void;
  from?: string;
  to?: string;
  suggest?: { item: StockItem; quantity_milli: number }[];
}) {
  const places = useStockPlaces(companyId);
  const list = places.data ?? [];
  const [from, setFrom] = useState(initialFrom ?? '');
  const [to, setTo] = useState(initialTo ?? '');
  const fromId = from || list.find((p) => p.kind === 'store')?.id || list[0]?.id || '';
  const toId = to || list.find((p) => p.id !== fromId)?.id || '';
  const items = useStock(companyId, { location: fromId });
  const submit = useSubmit();
  const refresh = useRefresh();
  const [lines, setLines] = useState<Line[]>(
    () =>
      suggest?.map((s, i) => ({
        key: i,
        item: s.item,
        quantity: String(s.quantity_milli / 1000),
        cost: '',
      })) ?? [],
  );
  const [done, setDone] = useState(false);

  async function save() {
    const r = await submit.run(() =>
      sendJson('POST', 'stock/move', {
        company_id: companyId,
        from_location_id: fromId,
        to_location_id: toId,
        lines: lines.map((l) => ({
          item_id: l.item?.id,
          quantity_milli: toMilli(l.quantity) ?? 0,
        })),
      }),
    );
    if (r) {
      refresh();
      setDone(true);
    }
  }
  const fromName = list.find((p) => p.id === fromId)?.name;
  const toName = list.find((p) => p.id === toId)?.name;

  return (
    <Dialog
      title="Move stock"
      subtitle="Fill a van from the store, or send stock to a site."
      onClose={onClose}
      wide
    >
      {done ? (
        <div className="flex flex-col gap-3">
          <p role="status" className="rounded-md bg-emerald-50 p-3 text-sm text-emerald-900">
            Moved {lines.length} {lines.length === 1 ? 'item' : 'items'} from {fromName} to {toName}
            .
          </p>
          <div className="flex justify-end">
            <Button onClick={onClose}>Done</Button>
          </div>
        </div>
      ) : (
        <>
          <div className="grid gap-3 sm:grid-cols-2">
            <PlaceSelect label="From" value={fromId} onChange={setFrom} places={list} />
            <PlaceSelect
              label="To"
              value={toId}
              onChange={setTo}
              places={list.filter((p) => p.id !== fromId)}
            />
          </div>
          <ItemFinder
            items={items.data?.data ?? []}
            onPick={(item) =>
              setLines((ls) =>
                ls.some((l) => l.item?.id === item.id)
                  ? ls
                  : [...ls, { key: Date.now(), item, quantity: '1', cost: '' }],
              )
            }
          />
          <LineTable
            lines={lines}
            setLines={setLines}
            available={(id) => items.data?.data.find((i) => i.id === id)?.here_milli ?? 0}
            empty={`Scan or search for what you’re taking from ${fromName ?? 'the store'}.`}
          />
          <FormMessage message={submit.message ?? Object.values(submit.fieldErrors)[0]} />
          <div className="flex justify-end">
            <Button onClick={save} disabled={submit.busy || lines.length === 0 || !toId}>
              {submit.busy ? 'Moving…' : `Move to ${toName ?? '…'}`}
            </Button>
          </div>
        </>
      )}
    </Dialog>
  );
}

export function CountDialog({
  companyId,
  placeId,
  onClose,
}: {
  companyId: string;
  placeId?: string;
  onClose: () => void;
}) {
  const places = useStockPlaces(companyId);
  const [place, setPlace] = useState(placeId ?? '');
  const chosen = place || places.data?.[0]?.id || '';
  const here = useStock(companyId, { location: chosen });
  const all = useStock(companyId, {});
  const [counts, setCounts] = useState<Record<string, string>>({});
  const [blind, setBlind] = useState(false);
  const [extra, setExtra] = useState<StockItem[]>([]);
  const submit = useSubmit();
  const refresh = useRefresh();
  const [result, setResult] = useState<{
    differences: { name: string; difference_milli: number; value_minor: number }[];
    value_minor: number;
  }>();
  const rows = [
    ...(here.data?.data ?? []),
    ...extra.filter((x) => !here.data?.data.some((i) => i.id === x.id)),
  ];
  const counted = rows.filter((i) => toMilli(counts[i.id] ?? '') !== null);

  async function save() {
    const r = await submit.run(() =>
      sendJson<{ data: NonNullable<typeof result> }>('POST', 'stock/counts', {
        company_id: companyId,
        location_id: chosen,
        lines: counted.map((i) => ({
          item_id: i.id,
          counted_milli: toMilli(counts[i.id] ?? '') ?? 0,
        })),
      }),
    );
    if (r) {
      refresh();
      setResult(r.data);
    }
  }

  return (
    <Dialog
      title="Count stock"
      subtitle="Type what you count. Only the items you fill in are changed, so you can count one shelf at a time."
      onClose={onClose}
      wide
    >
      {result ? (
        <div className="flex flex-col gap-3 text-sm">
          {result.differences.length === 0 ? (
            <p role="status" className="rounded-md bg-emerald-50 p-3 text-emerald-900">
              Everything you counted matched. {counted.length}{' '}
              {counted.length === 1 ? 'item' : 'items'} checked.
            </p>
          ) : (
            <>
              <p role="status" className="rounded-md bg-amber-50 p-3 text-amber-950">
                {result.differences.length}{' '}
                {result.differences.length === 1 ? 'difference' : 'differences'}, worth{' '}
                {money(result.value_minor)} in total. The stock now shows what you counted.
              </p>
              <ul className="divide-y divide-border rounded-md border border-border">
                {result.differences.map((d) => (
                  <li key={d.name} className="flex justify-between px-3 py-2">
                    <span>{d.name}</span>
                    <span className={d.difference_milli < 0 ? 'text-danger' : 'text-emerald-700'}>
                      {d.difference_milli > 0 ? '+' : ''}
                      {qty(d.difference_milli)} · {money(d.value_minor)}
                    </span>
                  </li>
                ))}
              </ul>
            </>
          )}
          <div className="flex justify-end">
            <Button onClick={onClose}>Done</Button>
          </div>
        </div>
      ) : (
        <>
          <PlaceSelect
            label="Place"
            value={chosen}
            onChange={(v) => {
              setPlace(v);
              setCounts({});
            }}
            places={places.data ?? []}
          />
          <label className="flex items-center gap-2 text-sm">
            <input
              type="checkbox"
              checked={blind}
              onChange={(e) => setBlind(e.target.checked)}
              className="h-4 w-4"
            />
            Count without seeing what it should be (a fairer count)
          </label>
          <div className="overflow-hidden rounded-md border border-border">
            <table className="w-full text-sm">
              <thead className="bg-surface text-left text-xs text-text-muted">
                <tr>
                  <th className="px-3 py-2 font-semibold">Item</th>
                  {blind ? null : <th className="px-3 py-2 text-right font-semibold">Should be</th>}
                  <th className="px-3 py-2 text-right font-semibold">Counted</th>
                  {blind ? null : (
                    <th className="px-3 py-2 text-right font-semibold">Difference</th>
                  )}
                </tr>
              </thead>
              <tbody className="divide-y divide-border">
                {rows.map((i) => {
                  const c = toMilli(counts[i.id] ?? '');
                  const diff = c === null ? null : c - (i.here_milli ?? 0);
                  return (
                    <tr key={i.id}>
                      <td className="px-3 py-2">
                        {i.name} <span className="text-xs text-text-muted">· {i.sku}</span>
                      </td>
                      {blind ? null : (
                        <td className="whitespace-nowrap px-3 py-2 text-right tabular-nums">
                          {qty(i.here_milli ?? 0)} {i.unit}
                        </td>
                      )}
                      <td className="px-3 py-1 text-right">
                        <input
                          aria-label={`Counted ${i.name}`}
                          inputMode="decimal"
                          value={counts[i.id] ?? ''}
                          onChange={(e) => setCounts((s) => ({ ...s, [i.id]: e.target.value }))}
                          className="h-9 w-20 rounded-md border border-border bg-surface px-2 text-right"
                        />
                      </td>
                      {blind ? null : (
                        <td
                          className={`px-3 py-2 text-right tabular-nums ${diff === null || diff === 0 ? 'text-text-muted' : diff < 0 ? 'text-danger' : 'text-emerald-700'}`}
                        >
                          {diff === null
                            ? ''
                            : diff === 0
                              ? 'Matches'
                              : `${diff > 0 ? '+' : ''}${qty(diff)}`}
                        </td>
                      )}
                    </tr>
                  );
                })}
                {rows.length === 0 ? (
                  <tr>
                    <td colSpan={blind ? 2 : 4} className="px-3 py-4 text-center text-text-muted">
                      Nothing is recorded here yet. Add what you find below.
                    </td>
                  </tr>
                ) : null}
              </tbody>
            </table>
          </div>
          <ItemFinder
            label="Found something else"
            items={all.data?.data ?? []}
            onPick={(item) =>
              setExtra((xs) =>
                xs.some((x) => x.id === item.id) ? xs : [...xs, { ...item, here_milli: 0 }],
              )
            }
          />
          <FormMessage message={submit.message ?? Object.values(submit.fieldErrors)[0]} />
          <div className="flex items-center justify-between gap-2">
            <p className="text-sm text-text-muted">
              {counted.length} of {rows.length} counted
            </p>
            <Button onClick={save} disabled={submit.busy || counted.length === 0}>
              {submit.busy ? 'Saving…' : 'Save the count'}
            </Button>
          </div>
        </>
      )}
    </Dialog>
  );
}

export function PlaceSelect({
  label,
  value,
  onChange,
  places,
}: {
  label: string;
  value: string;
  onChange: (v: string) => void;
  places: { id: string; name: string; kind: PlaceKind }[];
}) {
  return (
    <label className="flex flex-col gap-1.5 text-sm font-semibold">
      {label}
      <select
        value={value}
        onChange={(e) => onChange(e.target.value)}
        className="min-h-11 rounded-md border border-border bg-surface px-2 font-normal"
      >
        {places.map((p) => (
          <option key={p.id} value={p.id}>
            {p.name} ({kindLabel[p.kind].toLowerCase()})
          </option>
        ))}
      </select>
    </label>
  );
}

function LineTable({
  lines,
  setLines,
  withCost,
  available,
  empty,
}: {
  lines: Line[];
  setLines: (f: (ls: Line[]) => Line[]) => void;
  withCost?: boolean;
  available?: (itemId: string) => number;
  empty: string;
}) {
  if (lines.length === 0)
    return (
      <p className="rounded-md border border-dashed border-border p-4 text-center text-sm text-text-muted">
        {empty}
      </p>
    );
  return (
    <ul className="divide-y divide-border rounded-md border border-border">
      {lines.map((l) => {
        const n = toMilli(l.quantity);
        const have = available && l.item ? available(l.item.id) : null;
        const over = have !== null && n !== null && n > have;
        return (
          <li key={l.key} className="flex flex-wrap items-center gap-3 px-3 py-2 text-sm">
            <div className="min-w-0 flex-1">
              <p className="truncate font-medium">{l.item?.name}</p>
              <p className="text-xs text-text-muted">
                {l.item?.sku}
                {have !== null ? ` · ${qty(have)} ${l.item?.unit} here` : ''}
                {over ? ' · more than is recorded here' : ''}
              </p>
            </div>
            <Stepper
              label={`Quantity of ${l.item?.name ?? 'item'}`}
              value={l.quantity}
              error={n === null || n <= 0 || over}
              onChange={(v) =>
                setLines((ls) => ls.map((x) => (x.key === l.key ? { ...x, quantity: v } : x)))
              }
            />
            {withCost ? (
              <input
                aria-label={`Cost each for ${l.item?.name ?? 'item'}`}
                inputMode="decimal"
                placeholder={l.item ? money(l.item.cost_minor) : 'Cost each'}
                value={l.cost}
                onChange={(e) =>
                  setLines((ls) =>
                    ls.map((x) => (x.key === l.key ? { ...x, cost: e.target.value } : x)),
                  )
                }
                className="h-10 w-28 rounded-md border border-border bg-surface px-2 text-right"
              />
            ) : null}
            <button
              type="button"
              aria-label={`Remove ${l.item?.name ?? 'item'}`}
              onClick={() => setLines((ls) => ls.filter((x) => x.key !== l.key))}
              className="grid h-10 w-10 place-items-center rounded-md hover:bg-surface"
            >
              <Trash2 aria-hidden className="h-4 w-4" />
            </button>
          </li>
        );
      })}
    </ul>
  );
}

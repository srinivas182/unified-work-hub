import { useState } from 'react';
import { ModuleKpis } from '../../components/ModuleKpis';
import { Link, useNavigate, useSearchParams } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import {
  ArrowLeftRight,
  Boxes,
  ClipboardCheck,
  PackagePlus,
  Plus,
  Search,
  TriangleAlert,
} from 'lucide-react';
import { Button, EmptyState } from '../../components/ui';
import { useMe } from '../../lib/api';
import { companiesWhere, memberCompanies } from '../../lib/permissions';
import { money, sendJson } from '../../lib/quotes';
import {
  kindLabel,
  qty,
  useReorders,
  useStock,
  useStockPlaces,
  type StockItem,
} from '../../lib/stock';
import { placeIcon } from './placeIcon';
import { ReorderView } from './ReorderView';
import {
  AddItemDialog,
  AddPlaceDialog,
  CountDialog,
  MoveDialog,
  ReceiveDialog,
} from './StockDialogs';

type Open = 'item' | 'place' | 'receive' | 'move' | 'count' | null;

/**
 * Stock (Sprint 40A, ADR-0112): what you have, where it is and what it's
 * worth, with what's running low first. Receive, move and count from here.
 */
export function StockPage() {
  const me = useMe();
  const sees = [
    ...companiesWhere(me.data, 'stock.item.view'),
    ...companiesWhere(me.data, 'stock.part.use'),
    ...companiesWhere(me.data, 'stock.movement.record'),
    ...companiesWhere(me.data, 'stock.item.manage'),
  ];
  const companies = memberCompanies(me.data).filter((c) => sees.includes(c.id));
  const [companyId, setCompanyId] = useState<string>();
  const company = companyId ?? companies[0]?.id;
  const manages = company ? companiesWhere(me.data, 'stock.item.manage').includes(company) : false;
  const moves = company
    ? manages || companiesWhere(me.data, 'stock.movement.record').includes(company)
    : false;
  const [params] = useSearchParams();
  const [view, setView] = useState<'items' | 'places' | 'reorder'>(() =>
    params.get('view') === 'reorder' ? 'reorder' : 'items',
  );
  const reorders = useReorders(company);
  const toReorder = (reorders.data?.buy.length ?? 0) + (reorders.data?.fill.length ?? 0);
  const queryClient = useQueryClient();
  const [search, setSearch] = useState('');
  const [place, setPlace] = useState('');
  const [low, setLow] = useState(false);
  const stock = useStock(company, {
    q: search.trim() || undefined,
    location: place || undefined,
    low,
  });
  const places = useStockPlaces(company);
  const [open, setOpen] = useState<Open>(null);
  const [placeFor, setPlaceFor] = useState<string>();
  const navigate = useNavigate();

  if (me.data && companies.length === 0)
    return (
      <EmptyState
        icon={Boxes}
        title="No stock to see here"
        message="Ask an admin to let you see stock."
      />
    );

  const s = stock.data?.summary;
  const items = stock.data?.data ?? [];
  const noPlaces = places.data !== undefined && places.data.length === 0;
  const noItems = s !== undefined && s.items === 0;

  return (
    <div className="flex flex-col gap-4">
      <header className="flex flex-wrap items-center gap-3">
        <h1 className="flex-1 text-2xl font-semibold">Stock</h1>
        {companies.length > 1 ? (
          <select
            aria-label="Company"
            value={company}
            onChange={(e) => {
              setCompanyId(e.target.value);
              setPlace('');
            }}
            className="min-h-10 rounded-md border border-border bg-surface px-2 text-sm"
          >
            {companies.map((c) => (
              <option key={c.id} value={c.id}>
                {c.name}
              </option>
            ))}
          </select>
        ) : null}
        {moves && !noPlaces && !noItems ? (
          <>
            <Button variant="secondary" onClick={() => setOpen('receive')}>
              <PackagePlus aria-hidden className="h-4 w-4" /> Receive
            </Button>
            <Button variant="secondary" onClick={() => setOpen('move')}>
              <ArrowLeftRight aria-hidden className="h-4 w-4" /> Move
            </Button>
            <Button variant="secondary" onClick={() => setOpen('count')}>
              <ClipboardCheck aria-hidden className="h-4 w-4" /> Count
            </Button>
          </>
        ) : null}
        {manages && !noPlaces ? (
          <Button onClick={() => setOpen('item')}>
            <Plus aria-hidden className="h-4 w-4" /> Add item
          </Button>
        ) : null}
      </header>
      {company ? (
        <ModuleKpis module="stock" companyId={company} title="Trends" tiles={false} />
      ) : null}

      {noPlaces || noItems ? (
        <FirstSteps
          noPlaces={noPlaces}
          manages={manages}
          onPlace={() => setOpen('place')}
          onItem={() => setOpen('item')}
        />
      ) : (
        <>
          <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
            <Tile label="Items" value={s ? String(s.items) : '…'} />
            <Tile
              label="Stock value"
              value={s ? money(s.value_minor) : '…'}
              note="At average cost, excl. VAT"
            />
            <Tile
              label="Running low"
              value={s ? String(s.low) : '…'}
              warn={(s?.low ?? 0) > 0}
              action={
                toReorder > 0
                  ? ['See what to reorder', () => setView('reorder')]
                  : (s?.low ?? 0) > 0
                    ? [
                        'Show them',
                        () => {
                          setLow(true);
                          setView('items');
                        },
                      ]
                    : undefined
              }
            />
            <Tile
              label="Below zero"
              value={s ? String(s.below_zero) : '…'}
              warn={(s?.below_zero ?? 0) > 0}
              note={
                (s?.below_zero ?? 0) > 0
                  ? 'Used before it was received. Count these.'
                  : 'All accounted for'
              }
            />
          </div>

          <div className="flex flex-wrap items-center gap-2">
            <div
              role="tablist"
              aria-label="View"
              className="flex rounded-full border border-border bg-surface p-0.5"
            >
              {(['items', 'places', 'reorder'] as const).map((v) => (
                <button
                  key={v}
                  type="button"
                  role="tab"
                  aria-selected={view === v}
                  onClick={() => setView(v)}
                  className={`flex min-h-9 items-center gap-1.5 rounded-full px-3 text-sm ${view === v ? 'bg-brand font-semibold text-brand-contrast' : ''}`}
                >
                  {v === 'items' ? 'Items' : v === 'places' ? 'Places' : 'Reorder'}
                  {v === 'reorder' && toReorder > 0 ? (
                    <span
                      className={`rounded-full px-1.5 text-xs font-semibold ${view === v ? 'bg-white/25' : 'bg-amber-100 text-amber-950'}`}
                    >
                      {toReorder}
                    </span>
                  ) : null}
                </button>
              ))}
            </div>
            {view === 'items' ? (
              <>
                <label className="flex min-h-10 flex-1 items-center gap-2 rounded-md border border-border bg-surface px-3 text-sm sm:max-w-xs">
                  <Search aria-hidden className="h-4 w-4 text-text-muted" />
                  <span className="sr-only">Search stock</span>
                  <input
                    value={search}
                    onChange={(e) => setSearch(e.target.value)}
                    placeholder="Name, code or barcode"
                    className="min-h-9 flex-1 bg-transparent outline-none"
                  />
                </label>
                <select
                  aria-label="Place"
                  value={place}
                  onChange={(e) => setPlace(e.target.value)}
                  className="min-h-10 rounded-md border border-border bg-surface px-2 text-sm"
                >
                  <option value="">Everywhere</option>
                  {(places.data ?? []).map((p) => (
                    <option key={p.id} value={p.id}>
                      {p.name}
                    </option>
                  ))}
                </select>
                <button
                  type="button"
                  aria-pressed={low}
                  onClick={() => setLow((v) => !v)}
                  className={`min-h-10 rounded-full border px-3 text-sm ${low ? 'border-amber-400 bg-amber-50 font-semibold text-amber-950' : 'border-border'}`}
                >
                  Running low
                </button>
              </>
            ) : view === 'places' && manages ? (
              <Button variant="secondary" onClick={() => setOpen('place')}>
                <Plus aria-hidden className="h-4 w-4" /> Add a place
              </Button>
            ) : null}
          </div>

          {view === 'reorder' && company ? (
            <ReorderView companyId={company} canReorder={moves} canDismiss={manages} />
          ) : view === 'items' ? (
            <ItemsTable
              items={items}
              here={!!place}
              loading={stock.isLoading}
              onOpen={(id) => navigate(`/stock/items/${id}`)}
            />
          ) : (
            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
              {(places.data ?? []).map((p) => {
                const Icon = placeIcon[p.kind];
                return (
                  <article
                    key={p.id}
                    className="flex flex-col gap-3 rounded-lg border border-border bg-surface p-4"
                  >
                    <div className="flex items-start gap-3">
                      <span className="grid h-10 w-10 place-items-center rounded-full bg-brand/10 text-brand">
                        <Icon aria-hidden className="h-5 w-5" />
                      </span>
                      <div className="flex-1">
                        <h2 className="font-semibold">{p.name}</h2>
                        <p className="text-xs text-text-muted">
                          {kindLabel[p.kind]}
                          {p.holder ? ` · ${p.holder}` : ''}
                        </p>
                      </div>
                      {p.low > 0 ? (
                        <span className="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-950">
                          {p.low} low
                        </span>
                      ) : null}
                    </div>
                    {p.receives_deliveries ? (
                      <p className="text-xs font-semibold text-brand">
                        Purchase order deliveries arrive here
                      </p>
                    ) : null}
                    <p className="text-sm">
                      <span className="text-lg font-semibold">{money(p.value_minor)}</span>{' '}
                      <span className="text-text-muted">
                        · {p.lines} {p.lines === 1 ? 'item' : 'items'}
                      </span>
                    </p>
                    <div className="flex flex-wrap gap-2">
                      <Button
                        variant="secondary"
                        className="min-h-9 px-3"
                        onClick={() => {
                          setPlace(p.id);
                          setView('items');
                        }}
                      >
                        See stock
                      </Button>
                      {moves ? (
                        <Button
                          variant="ghost"
                          className="min-h-9 px-3"
                          onClick={() => {
                            setPlaceFor(p.id);
                            setOpen('count');
                          }}
                        >
                          Count
                        </Button>
                      ) : null}
                      {manages && p.kind === 'store' && !p.receives_deliveries ? (
                        <Button
                          variant="ghost"
                          className="min-h-9 px-3"
                          onClick={() =>
                            void sendJson('PATCH', `stock/locations/${p.id}`, {
                              receives_deliveries: true,
                            }).then(() => queryClient.invalidateQueries({ queryKey: ['stock'] }))
                          }
                        >
                          Deliveries arrive here
                        </Button>
                      ) : null}
                    </div>
                  </article>
                );
              })}
            </div>
          )}
        </>
      )}

      {company && open === 'item' ? (
        <AddItemDialog
          companyId={company}
          onClose={() => setOpen(null)}
          onAdded={(id) => navigate(`/stock/items/${id}`)}
        />
      ) : null}
      {company && open === 'place' ? (
        <AddPlaceDialog companyId={company} onClose={() => setOpen(null)} />
      ) : null}
      {company && open === 'receive' ? (
        <ReceiveDialog companyId={company} onClose={() => setOpen(null)} />
      ) : null}
      {company && open === 'move' ? (
        <MoveDialog companyId={company} onClose={() => setOpen(null)} />
      ) : null}
      {company && open === 'count' ? (
        <CountDialog
          companyId={company}
          placeId={placeFor}
          onClose={() => {
            setOpen(null);
            setPlaceFor(undefined);
          }}
        />
      ) : null}
    </div>
  );
}

function FirstSteps({
  noPlaces,
  manages,
  onPlace,
  onItem,
}: {
  noPlaces: boolean;
  manages: boolean;
  onPlace: () => void;
  onItem: () => void;
}) {
  // Places are in: one step left, so a single line rather than a big card.
  if (!noPlaces)
    return (
      <section className="flex flex-wrap items-center gap-3 rounded-lg border border-border bg-surface px-4 py-3">
        <span className="grid h-9 w-9 place-items-center rounded-full bg-brand/10 text-brand">
          <Boxes aria-hidden className="h-5 w-5" />
        </span>
        <p className="min-w-0 flex-1 text-sm">
          <span className="font-semibold">Places are ready. Last step: add your items.</span>{' '}
          <span className="text-text-muted">
            Name and code are enough. Scan barcodes if they have them.
          </span>
        </p>
        {manages ? (
          <Button className="min-h-9 px-3" onClick={onItem}>
            Add an item
          </Button>
        ) : (
          <span className="text-sm text-text-muted">Ask an admin to add items.</span>
        )}
      </section>
    );
  return (
    <section className="flex flex-col gap-4 rounded-lg border border-border bg-surface p-6">
      <div className="flex items-center gap-3">
        <span className="grid h-12 w-12 place-items-center rounded-full bg-brand/10 text-brand">
          <Boxes aria-hidden className="h-6 w-6" />
        </span>
        <div>
          <h2 className="text-lg font-semibold">Set up stock in two steps</h2>
          <p className="text-sm text-text-muted">
            Then using parts on a job takes them off the van, and running low starts a purchase
            request.
          </p>
        </div>
      </div>
      <ol className="grid gap-3 sm:grid-cols-2">
        <Step
          n={1}
          done={!noPlaces}
          title="Add where you keep stock"
          text="Your store, each van, a big site."
          action={manages && noPlaces ? ['Add a place', onPlace] : undefined}
        />
        <Step
          n={2}
          done={false}
          title="Add your items"
          text="Name and code are enough. Scan barcodes if they have them."
          action={manages && !noPlaces ? ['Add an item', onItem] : undefined}
        />
      </ol>
      {!manages ? <p className="text-sm text-text-muted">Ask an admin to set up stock.</p> : null}
    </section>
  );
}

function Step({
  n,
  done,
  title,
  text,
  action,
}: {
  n: number;
  done: boolean;
  title: string;
  text: string;
  action?: [string, () => void];
}) {
  return (
    <li
      className={`flex flex-col gap-2 rounded-md border p-4 ${done ? 'border-emerald-200 bg-emerald-50' : 'border-border bg-background'}`}
    >
      <p className="text-sm font-semibold">
        {done ? '✓' : `${n}.`} {title}
      </p>
      <p className="text-sm text-text-muted">{text}</p>
      {action ? (
        <div>
          <Button className="min-h-9 px-3" onClick={action[1]}>
            {action[0]}
          </Button>
        </div>
      ) : null}
    </li>
  );
}

function Tile({
  label,
  value,
  note,
  warn,
  action,
}: {
  label: string;
  value: string;
  note?: string;
  warn?: boolean;
  action?: [string, () => void];
}) {
  return (
    <section
      className={`flex flex-col gap-1 rounded-lg border p-3 sm:p-4 ${warn ? 'border-amber-300 bg-amber-50' : 'border-border bg-surface'}`}
    >
      <p className="flex items-center gap-1.5 text-sm text-text-muted">
        {warn ? <TriangleAlert aria-hidden className="h-4 w-4 text-amber-700" /> : null}
        {label}
      </p>
      <p className="text-xl font-semibold tabular-nums sm:text-2xl">{value}</p>
      {note ? <p className="hidden text-xs text-text-muted sm:block">{note}</p> : null}
      {action ? (
        <button
          type="button"
          onClick={action[1]}
          className="self-start text-sm font-semibold text-brand underline-offset-2 hover:underline"
        >
          {action[0]}
        </button>
      ) : null}
    </section>
  );
}

function ItemsTable({
  items,
  here,
  loading,
  onOpen,
}: {
  items: StockItem[];
  here: boolean;
  loading: boolean;
  onOpen: (id: string) => void;
}) {
  if (loading) return <p className="text-sm text-text-muted">Loading…</p>;
  if (items.length === 0)
    return (
      <p className="rounded-lg border border-dashed border-border p-6 text-center text-sm text-text-muted">
        Nothing matches.
      </p>
    );
  return (
    <div className="overflow-hidden rounded-lg border border-border">
      <table className="w-full text-sm">
        <thead className="bg-surface text-left text-xs text-text-muted">
          <tr>
            <th className="px-3 py-2 font-semibold">Item</th>
            <th className="px-3 py-2 text-right font-semibold">{here ? 'Here' : 'On hand'}</th>
            <th className="hidden px-3 py-2 text-right font-semibold sm:table-cell">Value</th>
            <th className="px-3 py-2 font-semibold">
              <span className="sr-only">State</span>
            </th>
          </tr>
        </thead>
        <tbody className="divide-y divide-border">
          {items.map((i) => (
            <tr key={i.id} className="cursor-pointer hover:bg-surface" onClick={() => onOpen(i.id)}>
              <td className="px-3 py-2.5">
                <Link
                  to={`/stock/items/${i.id}`}
                  className="font-medium hover:underline"
                  onClick={(e) => e.stopPropagation()}
                >
                  {i.name}
                </Link>
                <p className="text-xs text-text-muted">
                  {i.sku}
                  {i.category ? ` · ${i.category}` : ''}
                </p>
              </td>
              <td className="whitespace-nowrap px-3 py-2.5 text-right tabular-nums">
                {qty(here ? (i.here_milli ?? 0) : i.on_hand_milli)}{' '}
                <span className="text-text-muted">{i.unit}</span>
              </td>
              <td className="hidden px-3 py-2.5 text-right tabular-nums sm:table-cell">
                {money(i.value_minor)}
              </td>
              <td className="px-3 py-2.5 text-right">
                {i.below_zero ? (
                  <span className="whitespace-nowrap rounded-full bg-red-100 px-2 py-0.5 text-xs font-semibold text-red-900">
                    Count it
                  </span>
                ) : i.low ? (
                  <span className="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-950">
                    Low
                  </span>
                ) : null}
              </td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}

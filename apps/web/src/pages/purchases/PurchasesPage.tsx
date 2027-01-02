import { useState } from 'react';
import { ModuleKpis } from '../../components/ModuleKpis';
import { Link, useNavigate, useSearchParams } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import { Camera, Image as ImageIcon, Plus, Settings2, ShoppingCart, Truck } from 'lucide-react';
import { Button, EmptyState } from '../../components/ui';
import { useMe } from '../../lib/api';
import { useSubmit } from '../../lib/forms';
import { companiesWhere, memberCompanies } from '../../lib/permissions';
import { money, sendJson } from '../../lib/quotes';
import {
  orderLabel,
  requestLabel,
  usePurchaseOrders,
  usePurchaseRequests,
  useSupplierInvoices,
  type PurchaseOrder,
  type RequestShow,
} from '../../lib/purchasing';
import { FormMessage } from '../auth/AuthLayout';
import { Chip } from './parts';
import { SuppliersTab } from './SuppliersTab';
import { InvoicesTab } from './InvoicesTab';

type Tab = RequestShow | 'orders' | 'suppliers' | 'invoices';

/** Purchases (Sprint 23A): my requests, what's ready to order, every request, and orders on their way. */
export function PurchasesPage() {
  const me = useMe();
  const canAsk = companiesWhere(me.data, 'purchasing.request.create');
  const canSee = companiesWhere(me.data, 'purchasing.purchase.view');
  const canOrder = companiesWhere(me.data, 'purchasing.order.manage');
  const canReceive = companiesWhere(me.data, 'purchasing.goods.receive');
  const companies = memberCompanies(me.data).filter(
    (c) =>
      canAsk.includes(c.id) ||
      canSee.includes(c.id) ||
      canOrder.includes(c.id) ||
      canReceive.includes(c.id),
  );
  const [companyId, setCompanyId] = useState<string>();
  const company = companyId ?? companies[0]?.id;
  const buyer = company ? canOrder.includes(company) : false;
  const seesAll = company ? buyer || canSee.includes(company) : false;
  const receives = company ? canReceive.includes(company) || seesAll : false;
  const [params] = useSearchParams();
  const [tab, setTab] = useState<Tab | undefined>(() =>
    params.get('tab') === 'suppliers'
      ? 'suppliers'
      : params.get('tab') === 'invoices'
        ? 'invoices'
        : undefined,
  );
  const current: Tab = tab ?? (buyer ? 'to_order' : 'mine');
  const requests = usePurchaseRequests(
    company,
    current === 'orders' || current === 'suppliers' || current === 'invoices' ? 'mine' : current,
  );
  const orders = usePurchaseOrders(company, current === 'orders');
  const start = useSubmit();
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const canSuppliers = companiesWhere(me.data, 'purchasing.supplier.manage').length > 0;
  const checksInvoices = companiesWhere(me.data, 'purchasing.invoice.manage').length > 0;
  const invoices = useSupplierInvoices(checksInvoices);
  const canSettings = company
    ? companiesWhere(me.data, 'purchasing.settings.manage').includes(company)
    : false;

  async function newOrder() {
    if (!company) return;
    const o = await start.run(() =>
      sendJson<{ data: PurchaseOrder }>('POST', 'purchasing/orders', { company_id: company }),
    );
    if (o) {
      void queryClient.invalidateQueries({ queryKey: ['purchasing'] });
      navigate(`/purchases/orders/${o.data.id}`);
    }
  }

  if (me.data && companies.length === 0) {
    return (
      <EmptyState
        title="Nothing to buy here"
        message="Ask an admin to let you ask to buy things."
        icon={ShoppingCart}
      />
    );
  }

  const tabs: { key: Tab; label: string; badge?: number }[] = [
    ...(buyer
      ? [
          {
            key: 'to_order' as Tab,
            label: 'Ready to order',
            badge: requests.data?.to_order_count ?? 0,
          },
        ]
      : []),
    { key: 'mine', label: 'My requests' },
    ...(seesAll ? [{ key: 'all' as Tab, label: 'All requests' }] : []),
    ...(receives ? [{ key: 'orders' as Tab, label: 'Orders' }] : []),
    ...(checksInvoices
      ? [
          {
            key: 'invoices' as Tab,
            label: 'Supplier invoices',
            badge: invoices.data?.counts.to_check ?? 0,
          },
        ]
      : []),
    ...(seesAll || canSuppliers ? [{ key: 'suppliers' as Tab, label: 'Suppliers' }] : []),
  ];
  const rows = requests.data?.requests ?? [];

  return (
    <div className="flex flex-col gap-4">
      <header className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="flex items-center gap-2 text-2xl font-bold">
            <ShoppingCart aria-hidden className="h-6 w-6 text-brand" /> Purchases
          </h1>
          <p className="text-sm text-text-muted">
            Ask with a photo, get it approved, order it and tick it off when it arrives.
          </p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          {companies.length > 1 ? (
            <select
              aria-label="Company"
              value={company}
              onChange={(e) => setCompanyId(e.target.value)}
              className="min-h-10 rounded-md border border-border bg-surface px-2 text-sm"
            >
              {companies.map((c) => (
                <option key={c.id} value={c.id}>
                  {c.name}
                </option>
              ))}
            </select>
          ) : null}
          {canSettings ? (
            <Link
              to={`/settings/purchasing${company ? `?company=${company}` : ''}`}
              className="inline-flex min-h-10 items-center gap-1 rounded-md border border-border bg-surface px-3 text-sm hover:border-brand"
            >
              <Settings2 aria-hidden className="h-4 w-4" /> Settings
            </Link>
          ) : null}
          {buyer ? (
            <Button
              type="button"
              variant="secondary"
              onClick={() => void newOrder()}
              loading={start.busy}
            >
              <Plus aria-hidden className="h-4 w-4" /> New order
            </Button>
          ) : null}
          {company && canAsk.includes(company) ? (
            <Link
              to={`/purchases/new?company=${company}`}
              className="inline-flex min-h-11 items-center gap-2 rounded-md bg-brand px-4 text-sm font-semibold text-white hover:bg-brand/90"
            >
              <Camera aria-hidden className="h-4 w-4" /> Ask to buy
            </Link>
          ) : null}
        </div>
      </header>
      {company ? <ModuleKpis module="purchasing" companyId={company} /> : null}
      <FormMessage message={start.message} />

      <div
        role="tablist"
        aria-label="Show"
        className="flex flex-wrap gap-1 self-start rounded-lg border border-border bg-surface p-1"
      >
        {tabs.map((t) => (
          <button
            key={t.key}
            role="tab"
            type="button"
            aria-selected={current === t.key}
            onClick={() => setTab(t.key)}
            className={`inline-flex min-h-9 items-center gap-1.5 rounded-md px-3 text-sm ${current === t.key ? 'bg-brand font-semibold text-white' : 'hover:bg-background'}`}
          >
            {t.label}
            {t.badge ? (
              <span
                className={`rounded-full px-1.5 text-xs font-bold ${current === t.key ? 'bg-white text-brand' : 'bg-amber-400 text-amber-950'}`}
              >
                {t.badge}
              </span>
            ) : null}
          </button>
        ))}
      </div>

      {current === 'invoices' ? (
        <InvoicesTab companyId={company} />
      ) : current === 'suppliers' ? (
        <SuppliersTab />
      ) : current === 'orders' ? (
        orders.isLoading ? (
          <p className="text-sm text-text-muted">Loading orders…</p>
        ) : (orders.data?.orders ?? []).length === 0 ? (
          <EmptyState
            title="No orders yet"
            message="Orders appear here once a buyer makes them from approved requests."
            icon={Truck}
          />
        ) : (
          <ul className="divide-y divide-border overflow-hidden rounded-lg border border-border bg-surface shadow-sm">
            {orders.data!.orders.map((o) => {
              const pct =
                o.total_minor > 0
                  ? Math.min(100, Math.round((o.received_minor / o.total_minor) * 100))
                  : 0;
              return (
                <li key={o.id}>
                  <Link
                    to={`/purchases/orders/${o.id}`}
                    className="flex flex-wrap items-center gap-x-4 gap-y-1 px-4 py-3 hover:bg-background"
                  >
                    <span className="w-28 font-mono text-sm text-text-muted">{o.number}</span>
                    <span className="min-w-0 flex-1">
                      <span className="block truncate font-semibold">
                        {o.supplier_name ?? 'No supplier yet'}
                      </span>
                      <span className="block truncate text-sm text-text-muted">
                        {o.title ?? 'Untitled'}
                      </span>
                    </span>
                    {['sent', 'part_received', 'received'].includes(o.status) ? (
                      <span className="hidden w-28 sm:block" aria-label={`${pct}% arrived`}>
                        <span className="block h-1.5 overflow-hidden rounded-full bg-border">
                          <span className="block h-full bg-brand" style={{ width: `${pct}%` }} />
                        </span>
                        <span className="text-xs text-text-muted">{pct}% arrived</span>
                      </span>
                    ) : null}
                    {o.late ? <Chip status="declined" label="Late" /> : null}
                    <Chip status={o.status} label={orderLabel[o.status]} />
                    <span className="w-28 text-right font-semibold tabular-nums">
                      {money(o.total_minor)}
                    </span>
                  </Link>
                </li>
              );
            })}
          </ul>
        )
      ) : requests.isLoading ? (
        <p className="text-sm text-text-muted">Loading requests…</p>
      ) : rows.length === 0 ? (
        <EmptyState
          title={current === 'to_order' ? 'Nothing waiting to be ordered' : 'No requests yet'}
          message={
            current === 'to_order'
              ? 'Approved requests land here, ready to order in one tap.'
              : 'Need something? Take a photo and ask. It goes to the right person for approval.'
          }
          icon={ShoppingCart}
          action={
            company && canAsk.includes(company) && current !== 'to_order' ? (
              <Link
                to={`/purchases/new?company=${company}`}
                className="inline-flex min-h-11 items-center gap-2 rounded-md bg-brand px-4 text-sm font-semibold text-white"
              >
                <Camera aria-hidden className="h-4 w-4" /> Ask to buy
              </Link>
            ) : undefined
          }
        />
      ) : (
        <ul className="divide-y divide-border overflow-hidden rounded-lg border border-border bg-surface shadow-sm">
          {rows.map((r) => (
            <li key={r.id}>
              <Link
                to={`/purchases/requests/${r.id}`}
                className="flex flex-wrap items-center gap-x-4 gap-y-1 px-4 py-3 hover:bg-background"
              >
                <span className="w-20 font-mono text-sm text-text-muted">{r.number}</span>
                <span className="min-w-0 flex-1">
                  <span className="flex items-center gap-1.5 truncate font-semibold">
                    {r.title}
                    {r.photo_count > 0 ? (
                      <span
                        className="inline-flex items-center gap-0.5 text-xs font-normal text-text-muted"
                        aria-label={`${r.photo_count} photos`}
                      >
                        <ImageIcon aria-hidden className="h-3.5 w-3.5" />
                        {r.photo_count}
                      </span>
                    ) : null}
                  </span>
                  <span className="block truncate text-sm text-text-muted">
                    {r.requested_by_name}
                    {r.supplier_name ? ` · ${r.supplier_name}` : ''}
                    {r.order_number ? ` · ${r.order_number}` : ''}
                  </span>
                </span>
                <Chip status={r.status} label={requestLabel[r.status]} />
                <span className="w-28 text-right font-semibold tabular-nums">
                  {money(r.total_minor)}
                </span>
              </Link>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}

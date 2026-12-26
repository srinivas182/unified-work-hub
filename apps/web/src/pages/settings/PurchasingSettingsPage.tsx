import { useState, type FormEvent } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { Check, ShoppingCart } from 'lucide-react';
import { Button, EmptyState } from '../../components/ui';
import { useMe } from '../../lib/api';
import { useSubmit } from '../../lib/forms';
import { companiesWhere, memberCompanies } from '../../lib/permissions';
import { sendJson } from '../../lib/quotes';
import {
  parseRand,
  randInput,
  usePurchasingSettings,
  type PurchasingSettings,
  useSupplierInvoices,
} from '../../lib/purchasing';
import { InvoiceAddresses } from '../purchases/InvoicesTab';
import { FormMessage } from '../auth/AuthLayout';

function InvoiceAddressList() {
  const me = useMe();
  const invoices = useSupplierInvoices(
    companiesWhere(me.data, 'purchasing.invoice.manage').length > 0,
  );
  return <InvoiceAddresses addresses={invoices.data?.addresses ?? []} />;
}

/** Each company's purchasing settings (Sprint 23A): where goods go, order terms, numbering and the automatic approval limit. */
export function PurchasingSettingsPage() {
  const me = useMe();
  const companies = memberCompanies(me.data).filter((c) =>
    companiesWhere(me.data, 'purchasing.settings.manage').includes(c.id),
  );
  const [companyId, setCompanyId] = useState<string | undefined>(
    () => new URLSearchParams(window.location.search).get('company') ?? undefined,
  );
  const company = companies.some((c) => c.id === companyId) ? companyId : companies[0]?.id;
  const settings = usePurchasingSettings(company);

  if (me.data && companies.length === 0) {
    return (
      <EmptyState
        title="Nothing to set here"
        message="Ask an admin for access to purchasing settings."
        icon={ShoppingCart}
      />
    );
  }
  return (
    <div className="flex max-w-2xl flex-col gap-4">
      <header className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="flex items-center gap-2 text-2xl font-bold">
            <ShoppingCart aria-hidden className="h-6 w-6 text-brand" /> Purchasing settings
          </h1>
          <p className="text-sm text-text-muted">
            How each company asks for, approves and orders what it buys.
          </p>
        </div>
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
      </header>
      {settings.data && company ? (
        <SettingsForm key={company} companyId={company} settings={settings.data} />
      ) : null}
      <InvoiceAddressList />
    </div>
  );
}

function SettingsForm({
  companyId,
  settings,
}: {
  companyId: string;
  settings: PurchasingSettings;
}) {
  const [limit, setLimit] = useState(
    settings.approve_below_minor === null ? '' : randInput(settings.approve_below_minor),
  );
  const save = useSubmit();
  const [saved, setSaved] = useState(false);
  const queryClient = useQueryClient();

  async function submit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const f = new FormData(e.currentTarget);
    const text = (k: string) => String(f.get(k) ?? '').trim();
    const done = await save.run(() =>
      sendJson<{ data: PurchasingSettings }>('PUT', 'purchasing/settings', {
        company_id: companyId,
        deliver_to: text('deliver_to') || null,
        order_terms: text('order_terms') || null,
        request_prefix: text('request_prefix'),
        order_prefix: text('order_prefix'),
        receipt_prefix: text('receipt_prefix'),
        approve_below_minor: limit.trim() === '' ? null : parseRand(limit),
      }),
    );
    if (done) {
      queryClient.setQueryData(['purchasing', 'settings', companyId], done.data);
      setSaved(true);
    }
  }

  const area = 'rounded-md border border-border bg-background px-3 py-2 font-normal';
  return (
    <form
      onSubmit={(e) => void submit(e)}
      onChange={() => setSaved(false)}
      className="flex flex-col gap-4 rounded-xl border border-border bg-surface p-4 shadow-sm"
    >
      <label className="flex flex-col gap-1 text-sm font-medium">
        Approve straight away when the total is under
        <span className="flex max-w-xs items-center rounded-md border border-border bg-background pl-3">
          R
          <input
            inputMode="decimal"
            value={limit}
            onChange={(e) => setLimit(e.target.value)}
            placeholder="Always ask"
            className="min-h-11 w-full rounded-md bg-transparent px-2 font-normal"
          />
        </span>
        <span className="text-xs font-normal text-text-muted">
          Leave empty to send every request for approval. Above the limit, your approval rules
          decide who says yes.
        </span>
      </label>
      <label className="flex flex-col gap-1 text-sm font-medium">
        Deliver to
        <textarea
          name="deliver_to"
          defaultValue={settings.deliver_to ?? ''}
          rows={2}
          maxLength={500}
          className={area}
        />
      </label>
      <label className="flex flex-col gap-1 text-sm font-medium">
        Terms on every order
        <textarea
          name="order_terms"
          defaultValue={settings.order_terms ?? ''}
          rows={3}
          maxLength={10000}
          className={area}
          placeholder="e.g. Deliver weekdays 8–4. Put our order number on your invoice."
        />
      </label>
      <fieldset className="grid gap-3 sm:grid-cols-3">
        <legend className="mb-1 text-sm font-medium">Numbers start with</legend>
        {(
          [
            ['request_prefix', 'Requests', settings.request_prefix],
            ['order_prefix', 'Orders', settings.order_prefix],
            ['receipt_prefix', 'Deliveries', settings.receipt_prefix],
          ] as const
        ).map(([name, label, value]) => (
          <label key={name} className="flex flex-col gap-1 text-xs text-text-muted">
            {label}
            <input
              name={name}
              defaultValue={value}
              maxLength={10}
              pattern="[A-Za-z0-9-]{1,10}"
              className="min-h-11 rounded-md border border-border bg-background px-3 font-mono text-sm text-text"
            />
          </label>
        ))}
      </fieldset>
      <FormMessage message={save.message ?? Object.values(save.fieldErrors)[0]} />
      <div className="flex items-center gap-3">
        <Button type="submit" loading={save.busy}>
          Save
        </Button>
        {saved ? (
          <span role="status" className="inline-flex items-center gap-1 text-sm text-emerald-700">
            <Check aria-hidden className="h-4 w-4" /> Saved
          </span>
        ) : null}
      </div>
    </form>
  );
}

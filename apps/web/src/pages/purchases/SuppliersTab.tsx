import { useState, type FormEvent } from 'react';
import { Link, useNavigate } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import { Plus, Search, Truck } from 'lucide-react';
import { Button, EmptyState } from '../../components/ui';
import { useSubmit } from '../../lib/forms';
import { money, sendJson } from '../../lib/quotes';
import {
  docStateTone,
  docStateWords,
  useSuppliers,
  type DocState,
  type SupplierDetail,
} from '../../lib/purchasing';
import { FormMessage } from '../auth/AuthLayout';

export function DocChip({ label, state }: { label: string; state: DocState }) {
  return (
    <span
      className={`rounded-full px-2 py-0.5 text-xs font-semibold whitespace-nowrap ${docStateTone[state]}`}
    >
      {label}: {docStateWords[state]}
    </span>
  );
}

/** The group's suppliers: one list for every company, with what's on order, last year's spend and their documents. */
export function SuppliersTab() {
  const [q, setQ] = useState('');
  const suppliers = useSuppliers(q);
  const [adding, setAdding] = useState(false);
  const rows = suppliers.data?.suppliers ?? [];
  return (
    <div className="flex flex-col gap-3">
      <div className="flex flex-wrap items-center gap-2">
        <label className="relative max-w-sm flex-1">
          <span className="sr-only">Search suppliers</span>
          <Search
            aria-hidden
            className="pointer-events-none absolute top-2.5 left-2.5 h-4 w-4 text-text-muted"
          />
          <input
            type="search"
            value={q}
            onChange={(e) => setQ(e.target.value)}
            placeholder="Name, email or VAT number"
            className="min-h-10 w-full rounded-md border border-border bg-surface pr-2 pl-8 text-sm"
          />
        </label>
        {suppliers.data?.can_manage ? (
          <Button type="button" variant="secondary" onClick={() => setAdding(true)}>
            <Plus aria-hidden className="h-4 w-4" /> Add a supplier
          </Button>
        ) : null}
      </div>
      {adding ? <NewSupplier onClose={() => setAdding(false)} /> : null}
      {suppliers.isLoading ? (
        <p className="text-sm text-text-muted">Loading suppliers…</p>
      ) : rows.length === 0 ? (
        <EmptyState
          title={q ? 'No suppliers match' : 'No suppliers yet'}
          message="Suppliers are added when you send them an order, or add one here. Every company in the group shares the list."
          icon={Truck}
        />
      ) : (
        <ul className="divide-y divide-border overflow-hidden rounded-lg border border-border bg-surface shadow-sm">
          {rows.map((s) => (
            <li key={s.id}>
              <Link
                to={`/purchases/suppliers/${s.id}`}
                className="flex flex-wrap items-center gap-x-4 gap-y-1 px-4 py-3 hover:bg-background"
              >
                <span className="min-w-0 flex-1">
                  <span className="block truncate font-semibold">{s.name}</span>
                  <span className="block truncate text-sm text-text-muted">
                    {s.companies.length ? s.companies.join(', ') : 'Not used yet'}
                    {s.bbbee_level !== null ? ` · B-BBEE level ${s.bbbee_level}` : ''}
                  </span>
                </span>
                <span className="flex flex-wrap gap-1">
                  <DocChip label="B-BBEE" state={s.documents.bbbee} />
                  <DocChip label="Tax" state={s.documents.tax_clearance} />
                  {s.bank_change_pending ? (
                    <span className="rounded-full bg-red-100 px-2 py-0.5 text-xs font-semibold whitespace-nowrap text-red-800">
                      Bank change to check
                    </span>
                  ) : null}
                </span>
                <span className="w-24 text-right text-sm text-text-muted">
                  {s.open_orders ? `${s.open_orders} on order` : ''}
                </span>
                <span className="w-32 text-right">
                  <span className="block font-semibold tabular-nums">
                    {money(s.spend_12m_minor)}
                  </span>
                  <span className="text-xs text-text-muted">last 12 months</span>
                </span>
              </Link>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}

function NewSupplier({ onClose }: { onClose: () => void }) {
  const save = useSubmit();
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const [existing, setExisting] = useState<{ id: string; name: string } | null>(null);

  async function submit(e: FormEvent<HTMLFormElement>, force = false) {
    e.preventDefault();
    const f = new FormData(e.currentTarget);
    const text = (k: string) => String(f.get(k) ?? '').trim() || null;
    const done = await save.run(() =>
      sendJson<{ data: SupplierDetail }>('POST', 'purchasing/suppliers', {
        name: text('name'),
        email: text('email'),
        phone: text('phone'),
        vat_number: text('vat_number'),
        force,
      }).catch((err: { status?: number; existing?: { id: string; name: string } }) => {
        if (err.status === 409 && err.existing) setExisting(err.existing);
        throw err;
      }),
    );
    if (done) {
      void queryClient.invalidateQueries({ queryKey: ['purchasing', 'suppliers'] });
      navigate(`/purchases/suppliers/${done.data.id}`);
    }
  }

  const input = 'min-h-11 rounded-md border border-border bg-background px-3 font-normal';
  return (
    <form
      aria-label="Add a supplier"
      onSubmit={(e) => void submit(e)}
      className="grid gap-3 rounded-xl border-2 border-brand/40 bg-surface p-4 shadow-sm sm:grid-cols-2"
    >
      <label className="flex flex-col gap-1 text-sm font-medium">
        Name
        <input name="name" required maxLength={160} className={input} />
      </label>
      <label className="flex flex-col gap-1 text-sm font-medium">
        Email for orders
        <input name="email" type="email" className={input} />
      </label>
      <label className="flex flex-col gap-1 text-sm font-medium">
        Phone
        <input name="phone" type="tel" className={input} />
      </label>
      <label className="flex flex-col gap-1 text-sm font-medium">
        VAT number
        <input
          name="vat_number"
          inputMode="numeric"
          pattern="4\d{9}"
          placeholder="4…"
          className={input}
        />
      </label>
      <div className="sm:col-span-2">
        {existing ? (
          <p role="alert" className="mb-2 rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-900">
            <Link to={`/purchases/suppliers/${existing.id}`} className="font-semibold underline">
              {existing.name}
            </Link>{' '}
            is already a supplier. Open it instead, or add this one anyway.
          </p>
        ) : (
          <FormMessage message={save.message ?? Object.values(save.fieldErrors)[0]} />
        )}
        <div className="flex flex-wrap gap-2">
          <Button type="submit" loading={save.busy}>
            Add supplier
          </Button>
          {existing ? (
            <Button
              type="button"
              variant="secondary"
              onClick={(e) =>
                void submit(
                  {
                    preventDefault: () => undefined,
                    currentTarget: (e.currentTarget as HTMLButtonElement).form!,
                  } as unknown as FormEvent<HTMLFormElement>,
                  true,
                )
              }
            >
              Add anyway
            </Button>
          ) : null}
          <Button type="button" variant="ghost" onClick={onClose}>
            Cancel
          </Button>
        </div>
      </div>
    </form>
  );
}

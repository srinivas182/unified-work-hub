import { useState, type FormEvent } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Button, Card, Field } from '../components/ui';
import { field, useSubmit } from '../lib/forms';
import { FormMessage } from '../pages/auth/AuthLayout';
import { confirmAction } from '../lib/confirm';
import { hq, money } from './client';

export interface Addon {
  id: string;
  key: string;
  name: string;
  description: string | null;
  pricing: 'per_person' | 'flat';
  price_minor: number;
  currency: string;
  module: string | null;
  status: 'draft' | 'published' | 'retired';
  customers: number;
}

const statusLabel: Record<Addon['status'], string> = {
  draft: 'Draft',
  published: 'On sale',
  retired: 'Not sold any more',
};

const selectClass = 'min-h-11 rounded-md border border-border bg-surface px-3 font-normal';

/**
 * Add-ons (Sprint 57H, ADR-0165): extras sold on top of a package, per person or flat a month.
 * A new price applies from each customer's next charge.
 */
export function AddonsCard({ canManage }: { canManage: boolean }) {
  const queryClient = useQueryClient();
  const [editing, setEditing] = useState<Addon | 'new'>();
  const action = useSubmit();
  const list = useQuery({
    queryKey: ['hq-addons'],
    queryFn: () => hq<{ data: Addon[] }>('GET', 'addons'),
  });
  const refresh = () => queryClient.invalidateQueries({ queryKey: ['hq-addons'] });

  async function status(a: Addon, to: 'published' | 'retired') {
    if (
      to === 'retired' &&
      !(await confirmAction(`Stop selling ${a.name}? Customers who have it keep it.`, {
        confirmLabel: 'Stop selling',
      }))
    )
      return;
    if (await action.run(() => hq('POST', `addons/${a.id}/status`, { status: to })))
      await refresh();
  }

  return (
    <Card title="Add-ons">
      <p className="text-sm text-text-muted">
        Extras customers add on top of their package, like payroll on Starter. Prices are before
        VAT.
      </p>
      <FormMessage message={action.message} />
      {editing ? (
        <AddonEditor
          editing={editing}
          onDone={() => {
            setEditing(undefined);
            void refresh();
          }}
        />
      ) : canManage ? (
        <div>
          <Button type="button" variant="secondary" onClick={() => setEditing('new')}>
            New add-on
          </Button>
        </div>
      ) : null}
      {list.data?.data.length === 0 ? (
        <p className="text-sm text-text-muted">No add-ons yet.</p>
      ) : null}
      <ul className="flex flex-col divide-y divide-border">
        {(list.data?.data ?? []).map((a) => (
          <li key={a.id} className="flex flex-wrap items-center justify-between gap-3 py-3 text-sm">
            <span>
              <span className="font-semibold">{a.name}</span>{' '}
              <span className="text-xs text-text-muted">· {statusLabel[a.status]}</span>
              <span className="block text-xs text-text-muted">
                {money(a.price_minor, a.currency)}{' '}
                {a.pricing === 'per_person' ? 'a person a month' : 'a month'}
                {a.module ? ` · switches on ${a.module}` : ''} · {a.customers}{' '}
                {a.customers === 1 ? 'customer' : 'customers'}
              </span>
            </span>
            {canManage && a.status !== 'retired' ? (
              <span className="flex gap-2">
                <Button type="button" variant="ghost" onClick={() => setEditing(a)}>
                  Change
                </Button>
                {a.status === 'draft' ? (
                  <Button type="button" onClick={() => void status(a, 'published')}>
                    Put on sale
                  </Button>
                ) : (
                  <Button type="button" variant="ghost" onClick={() => void status(a, 'retired')}>
                    Stop selling
                  </Button>
                )}
              </span>
            ) : null}
          </li>
        ))}
      </ul>
    </Card>
  );
}

function AddonEditor({ editing, onDone }: { editing: Addon | 'new'; onDone: () => void }) {
  const form = useSubmit();
  const existing = editing === 'new' ? undefined : editing;
  const registry = useQuery({
    queryKey: ['hq-modules'],
    queryFn: () =>
      hq<{ data: { key: string; name: string; core: boolean; roles: string[] }[] }>(
        'GET',
        'modules',
      ),
  });
  const optional = (registry.data?.data ?? []).filter((m) => m.roles.includes('cell') && !m.core);

  async function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const data = new FormData(event.currentTarget);
    const key = field(data, 'key');
    if (
      !form.check({
        key:
          !existing &&
          !/^[a-z][a-z0-9-]{1,39}$/.test(key) &&
          'Use lowercase letters, numbers and dashes, like payroll.',
        name: !field(data, 'name') && 'Fill in the add-on’s name.',
        price_minor: field(data, 'price') === '' && 'Fill in the price.',
      })
    )
      return;
    const body = {
      name: field(data, 'name'),
      description: field(data, 'description') || null,
      pricing: field(data, 'pricing'),
      price_minor: Math.round(Number(field(data, 'price')) * 100),
      module: field(data, 'module') || null,
    };
    const ok = await form.run(() =>
      existing ? hq('PUT', `addons/${existing.id}`, body) : hq('POST', 'addons', { ...body, key }),
    );
    if (ok) onDone();
  }

  return (
    <form
      className="grid gap-3 rounded-md border border-border p-3 sm:grid-cols-2"
      onSubmit={onSubmit}
      noValidate
    >
      <div className="sm:col-span-2">
        <FormMessage message={form.message} />
      </div>
      {existing ? null : (
        <Field
          name="key"
          label="Key"
          hint="Lowercase, e.g. payroll"
          required
          error={form.fieldErrors.key}
        />
      )}
      <Field
        name="name"
        label="Name"
        defaultValue={existing?.name}
        required
        error={form.fieldErrors.name}
      />
      <div className="sm:col-span-2">
        <Field
          name="description"
          label="What customers get"
          defaultValue={existing?.description ?? ''}
        />
      </div>
      <Field
        name="price"
        type="number"
        step="0.01"
        min={0}
        label="Price a month (rand, before VAT)"
        defaultValue={existing ? String(existing.price_minor / 100) : ''}
        required
        error={form.fieldErrors.price_minor}
      />
      <label className="flex flex-col gap-1.5 text-sm font-semibold">
        Charged
        <select
          name="pricing"
          className={selectClass}
          defaultValue={existing?.pricing ?? 'per_person'}
        >
          <option value="per_person">Per person</option>
          <option value="flat">One price</option>
        </select>
      </label>
      <label className="flex flex-col gap-1.5 text-sm font-semibold sm:col-span-2">
        Switches on
        <select name="module" className={selectClass} defaultValue={existing?.module ?? ''}>
          <option value="">Nothing (a service, like support)</option>
          {optional.map((m) => (
            <option key={m.key} value={m.key}>
              {m.name}
            </option>
          ))}
        </select>
        {form.fieldErrors.module ? (
          <span className="text-xs text-danger">{form.fieldErrors.module}</span>
        ) : null}
      </label>
      <div className="flex gap-2 sm:col-span-2">
        <Button type="submit" loading={form.busy}>
          {existing ? 'Save' : 'Save as a draft'}
        </Button>
        <Button type="button" variant="ghost" onClick={onDone}>
          Cancel
        </Button>
      </div>
    </form>
  );
}

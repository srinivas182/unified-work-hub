import { useState, type FormEvent } from 'react';
import type { ModuleInsights } from '../lib/insights';
import { ModuleKpis } from '../components/ModuleKpis';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Button, Card, Field } from '../components/ui';
import { field, useSubmit } from '../lib/forms';
import { FormMessage } from '../pages/auth/AuthLayout';
import { hq, money, type Package } from './client';
import { useHqCan } from './hooks';
import { confirmAction } from '../lib/confirm';
import { AddonsCard } from './AddonsCard';

interface Registry {
  data: { key: string; name: string; core: boolean; roles: string[] }[];
  features: { key: string; description: string }[];
}

const statusLabel: Record<Package['status'], string> = {
  draft: 'Draft',
  published: 'On sale',
  superseded: 'Older version',
  retired: 'Retired',
};

/**
 * Packages: draft, publish, and new versions. A published version never
 * changes, so customers keep exactly what they bought.
 */
export function PackagesPage() {
  const queryClient = useQueryClient();
  const canManage = useHqCan('packages.manage');
  const [editing, setEditing] = useState<Package | 'new'>();
  const action = useSubmit();
  const packages = useQuery({
    queryKey: ['hq-packages'],
    queryFn: () => hq<{ data: Package[] }>('GET', 'packages'),
  });
  const refresh = () => queryClient.invalidateQueries({ queryKey: ['hq-packages'] });

  async function run(path: string, confirmText?: string) {
    if (confirmText && !(await confirmAction(confirmText))) return;
    if (await action.run(() => hq('POST', path))) await refresh();
  }

  return (
    <div className="mx-auto flex max-w-4xl flex-col gap-6">
      <div className="flex items-center justify-between">
        <h1 className="text-2xl font-bold">Packages</h1>
        {canManage ? (
          <Button type="button" onClick={() => setEditing('new')}>
            New package
          </Button>
        ) : null}
      </div>
      <ModuleKpis
        module="hq-packages"
        load={async () => (await hq<{ data: ModuleInsights }>('GET', 'insights/packages')).data}
      />
      <FormMessage message={action.message} />
      {editing ? (
        <PackageEditor
          editing={editing}
          onDone={() => {
            setEditing(undefined);
            void refresh();
          }}
        />
      ) : null}

      <Card title="All versions">
        <ul className="flex flex-col divide-y divide-border">
          {(packages.data?.data ?? []).map((p) => (
            <li
              key={p.id}
              className="flex flex-wrap items-center justify-between gap-3 py-3 text-sm"
            >
              <span>
                <span className="font-semibold">{p.name}</span>{' '}
                <span className="text-xs text-text-muted">
                  v{p.version} · {statusLabel[p.status]}
                </span>
                <span className="block text-xs text-text-muted">
                  {money(p.price_per_seat_minor, p.currency)} per paid seat a month · at least{' '}
                  {p.min_seats} · guests free · {p.modules?.length ?? 0} modules
                  {p.limits?.companies
                    ? p.limits.companies === 1
                      ? ' · one company'
                      : ` · up to ${p.limits.companies} companies`
                    : ''}
                  {p.limits?.people ? ` · up to ${p.limits.people} people` : ''}
                  {` · ${p.limits?.ai_credits_per_person ?? 50} AI credits a person a month`} ·{' '}
                  {p.customers} {p.customers === 1 ? 'customer' : 'customers'}
                </span>
              </span>
              {canManage ? (
                <span className="flex gap-2">
                  {p.status === 'draft' ? (
                    <>
                      <Button type="button" variant="ghost" onClick={() => setEditing(p)}>
                        Change
                      </Button>
                      <Button
                        type="button"
                        onClick={() =>
                          void run(
                            `packages/${p.id}/publish`,
                            `Publish ${p.name} v${p.version}? It can’t be changed afterwards.`,
                          )
                        }
                      >
                        Publish
                      </Button>
                    </>
                  ) : (
                    <Button
                      type="button"
                      variant="ghost"
                      onClick={() => void run(`packages/${p.id}/new-version`)}
                    >
                      New version
                    </Button>
                  )}
                  {p.status === 'published' ? (
                    <Button
                      type="button"
                      variant="ghost"
                      onClick={() =>
                        void run(
                          `packages/${p.id}/retire`,
                          `Stop offering ${p.name}? Customers who have it keep it.`,
                        )
                      }
                    >
                      Retire
                    </Button>
                  ) : null}
                </span>
              ) : null}
            </li>
          ))}
        </ul>
      </Card>
      <AddonsCard canManage={canManage} />
    </div>
  );
}

function PackageEditor({ editing, onDone }: { editing: Package | 'new'; onDone: () => void }) {
  const form = useSubmit();
  const existing = editing === 'new' ? undefined : editing;
  const registry = useQuery({
    queryKey: ['hq-modules'],
    queryFn: () => hq<Registry>('GET', 'modules'),
  });
  const [modules, setModules] = useState<Set<string>>(new Set(existing?.modules ?? []));
  const [features, setFeatures] = useState<Set<string>>(new Set(existing?.features ?? []));
  const optional = (registry.data?.data ?? []).filter((m) => m.roles.includes('cell') && !m.core);

  async function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const data = new FormData(event.currentTarget);
    const key = field(data, 'key');
    if (
      !form.check({
        key:
          !existing &&
          (!key
            ? 'Fill in a key, like work-hub.'
            : !/^[a-z][a-z0-9-]*$/.test(key) &&
              'Start with a letter, then lowercase letters, numbers and dashes, like work-hub.'),
        name: !field(data, 'name') && 'Fill in the package name.',
      })
    )
      return;
    const body = {
      name: field(data, 'name'),
      description: field(data, 'description') || null,
      modules: [...modules],
      features: [...features],
      price_per_seat_minor: Math.round(Number(field(data, 'price')) * 100),
      currency: field(data, 'currency'),
      min_seats: Number(field(data, 'min_seats')),
      limits: {
        companies: Number(field(data, 'limit_companies')) || null,
        people: Number(field(data, 'limit_people')) || null,
        ai_credits_per_person:
          field(data, 'ai_credits') === '' ? null : Math.max(0, Number(field(data, 'ai_credits'))),
      },
      trial_days: Number(field(data, 'trial_days') || 14),
    };
    const ok = await form.run(() =>
      existing
        ? hq('PUT', `packages/${existing.id}`, body)
        : hq('POST', 'packages', { ...body, key }),
    );
    if (ok) onDone();
  }

  const toggle = (set: Set<string>, update: (s: Set<string>) => void, key: string, on: boolean) => {
    const next = new Set(set);
    if (on) next.add(key);
    else next.delete(key);
    update(next);
  };

  return (
    <Card title={existing ? `Change ${existing.name} v${existing.version}` : 'New package'}>
      <form className="grid gap-3 sm:grid-cols-2" onSubmit={onSubmit} noValidate>
        <div className="sm:col-span-2">
          <FormMessage message={form.message} />
        </div>
        {existing ? null : (
          <Field
            name="key"
            label="Key"
            hint="Lowercase, e.g. work-hub"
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
            label="Description"
            defaultValue={existing?.description ?? ''}
          />
        </div>
        <Field
          name="price"
          type="number"
          step="0.01"
          min={0}
          label="Price per paid seat a month"
          defaultValue={existing ? String(existing.price_per_seat_minor / 100) : ''}
          required
          error={form.fieldErrors.price_per_seat_minor}
        />
        <label className="flex flex-col gap-1.5 text-sm font-semibold">
          Currency
          <select
            name="currency"
            className="min-h-11 rounded-md border border-border bg-surface px-3 font-normal"
            defaultValue={existing?.currency ?? 'ZAR'}
          >
            {['ZAR', 'BWP', 'NAD', 'KES', 'NGN', 'USD', 'EUR'].map((c) => (
              <option key={c}>{c}</option>
            ))}
          </select>
        </label>
        <Field
          name="min_seats"
          type="number"
          min={1}
          label="Fewest seats"
          hint="No buckets: customers pay for the seats they choose."
          defaultValue={String(existing?.min_seats ?? 1)}
          required
        />
        <Field
          name="limit_companies"
          type="number"
          min={1}
          label="Most companies (empty: no limit)"
          defaultValue={existing?.limits?.companies ? String(existing.limits.companies) : ''}
        />
        <Field
          name="limit_people"
          type="number"
          min={1}
          label="Most people (empty: no limit; guests are free)"
          defaultValue={existing?.limits?.people ? String(existing.limits.people) : ''}
        />
        <Field
          name="ai_credits"
          type="number"
          min={0}
          label="AI credits a person a month (empty: 50)"
          hint="One credit is one question to My Buddy or one drafted workflow. Customers buy more when they run out."
          defaultValue={
            existing?.limits?.ai_credits_per_person != null
              ? String(existing.limits.ai_credits_per_person)
              : ''
          }
        />
        <Field
          name="trial_days"
          type="number"
          min={0}
          max={60}
          label="Days to try a module from a bigger package"
          hint="Customers see “In Growth: try free for 14 days” where they need it. 0: no trials."
          defaultValue={String(existing?.trial_days ?? 14)}
        />
        <fieldset className="sm:col-span-2">
          <legend className="text-sm font-semibold">
            Modules (core modules are always included)
          </legend>
          {optional.length === 0 ? (
            <p className="text-xs text-text-muted">
              No optional modules yet: they arrive with later sprints.
            </p>
          ) : null}
          {optional.map((m) => (
            <label key={m.key} className="flex min-h-10 items-center gap-2 text-sm">
              <input
                type="checkbox"
                className="size-5"
                checked={modules.has(m.key)}
                onChange={(e) => toggle(modules, setModules, m.key, e.currentTarget.checked)}
              />
              {m.name}
            </label>
          ))}
        </fieldset>
        <fieldset className="sm:col-span-2">
          <legend className="text-sm font-semibold">Features switched on</legend>
          {(registry.data?.features ?? []).map((f) => (
            <label key={f.key} className="flex min-h-10 items-center gap-2 text-sm">
              <input
                type="checkbox"
                className="size-5"
                checked={features.has(f.key)}
                onChange={(e) => toggle(features, setFeatures, f.key, e.currentTarget.checked)}
              />
              {f.description}
            </label>
          ))}
        </fieldset>
        <p className="text-xs text-text-muted sm:col-span-2">
          Guests (clients, suppliers, outside helpers) are always free.
        </p>
        <span className="flex gap-2">
          <Button type="submit" loading={form.busy}>
            {existing ? 'Save draft' : 'Create draft'}
          </Button>
          <Button type="button" variant="ghost" onClick={onDone}>
            Cancel
          </Button>
        </span>
      </form>
    </Card>
  );
}

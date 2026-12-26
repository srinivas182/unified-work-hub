import { useState } from 'react';
import { ModuleKpis } from '../../components/ModuleKpis';
import { Link } from 'react-router';
import { Building, CalendarClock, Plus, Search, Wrench } from 'lucide-react';
import { Button, EmptyState } from '../../components/ui';
import { rand } from '../../lib/costing';
import { dayLabel } from '../../lib/leave';
import { useUnits, type UnitCard } from '../../lib/property';
import { UnitForm } from './UnitForm';

/**
 * Units by building, each with its tenant, when the lease ends and repairs in
 * progress (Sprint 28A). Leases ending in the next 90 days stand out.
 */
export function PropertiesPage() {
  const [q, setQ] = useState('');
  const [adding, setAdding] = useState(false);
  const units = useUnits(q.trim());
  const rows = units.data?.units ?? [];
  const canAdd = (units.data?.can_manage ?? []).length > 0;
  const buildings = new Map<string, UnitCard[]>();
  for (const u of rows) {
    const key = u.building ?? 'Other units';
    buildings.set(key, [...(buildings.get(key) ?? []), u]);
  }
  const ending = rows.filter((u) => u.ending_soon).length;
  const repairs = rows.reduce((n, u) => n + u.open_repairs, 0);
  return (
    <div className="flex max-w-5xl flex-col gap-4">
      <header className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="flex items-center gap-2 text-2xl font-bold">
            <Building aria-hidden className="h-6 w-6 text-brand" /> Properties
          </h1>
          <p className="text-sm text-text-muted">
            Units, owners and leases. Reminders come before renewals, rent increases and move-outs.
          </p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <label className="relative">
            <span className="sr-only">Search units, tenants or owners</span>
            <Search
              aria-hidden
              className="pointer-events-none absolute top-3 left-3 h-4 w-4 text-text-muted"
            />
            <input
              value={q}
              onChange={(e) => setQ(e.target.value)}
              placeholder="Unit, tenant or owner"
              className="min-h-10 w-60 rounded-md border border-border bg-surface pr-3 pl-9 text-sm"
            />
          </label>
          {canAdd ? (
            <Button onClick={() => setAdding(true)}>
              <Plus aria-hidden className="h-4 w-4" /> Add a unit
            </Button>
          ) : null}
        </div>
      </header>
      <ModuleKpis module="property" />
      {rows.length ? (
        <div className="flex flex-wrap gap-2 text-sm">
          <span className="rounded-full bg-surface px-3 py-1 shadow-sm">
            {rows.length} {rows.length === 1 ? 'unit' : 'units'}
          </span>
          {ending ? (
            <span className="rounded-full bg-amber-100 px-3 py-1 font-semibold text-amber-900">
              {ending} {ending === 1 ? 'lease ends' : 'leases end'} in the next 90 days
            </span>
          ) : null}
          {repairs ? (
            <span className="rounded-full bg-sky-100 px-3 py-1 font-semibold text-sky-900">
              {repairs} {repairs === 1 ? 'repair' : 'repairs'} in progress
            </span>
          ) : null}
        </div>
      ) : null}
      {adding ? (
        <UnitForm
          companies={units.data?.can_manage ?? []}
          onClose={() => setAdding(false)}
          onSaved={() => setAdding(false)}
        />
      ) : null}
      {units.isLoading ? (
        <p className="text-sm text-text-muted">Loading…</p>
      ) : rows.length === 0 ? (
        <EmptyState
          icon={Building}
          title={q ? 'No units match' : 'Add your first unit'}
          message={
            q
              ? 'Try the unit name, the tenant or the owner.'
              : 'Add a unit with its owner and the amount you may approve without asking them. Then add the lease.'
          }
          action={
            !q && canAdd ? <Button onClick={() => setAdding(true)}>Add a unit</Button> : undefined
          }
        />
      ) : (
        [...buildings.entries()].map(([building, list]) => (
          <section key={building} aria-label={building} className="flex flex-col gap-2">
            <h2 className="text-sm font-semibold text-text-muted">{building}</h2>
            <ul className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
              {list.map((u) => (
                <li key={u.id}>
                  <Link
                    to={`/properties/${u.id}`}
                    className="flex h-full flex-col gap-2 rounded-xl border border-border bg-surface p-4 shadow-sm hover:border-brand"
                  >
                    <span className="flex items-center justify-between gap-2">
                      <span className="text-lg font-semibold">{u.label}</span>
                      {u.open_repairs ? (
                        <span className="inline-flex items-center gap-1 rounded-full bg-sky-100 px-2 py-0.5 text-xs font-semibold text-sky-900">
                          <Wrench aria-hidden className="h-3 w-3" /> {u.open_repairs}
                        </span>
                      ) : null}
                    </span>
                    {u.lease ? (
                      <>
                        <span className="text-sm">
                          {u.lease.tenant_name} · {rand(u.lease.rent_minor)} a month
                        </span>
                        <span
                          className={`inline-flex w-fit items-center gap-1 rounded-full px-2 py-0.5 text-xs font-semibold ${u.ending_soon ? 'bg-amber-100 text-amber-900' : 'bg-background text-text-muted'}`}
                        >
                          <CalendarClock aria-hidden className="h-3 w-3" />
                          {u.lease.days_left < 0
                            ? 'Lease ended'
                            : `Lease ends ${dayLabel(u.lease.ends_on)}`}
                        </span>
                      </>
                    ) : (
                      <span className="text-sm text-text-muted">Vacant</span>
                    )}
                    {u.owner_name ? (
                      <span className="mt-auto text-xs text-text-muted">Owner: {u.owner_name}</span>
                    ) : null}
                  </Link>
                </li>
              ))}
            </ul>
          </section>
        ))
      )}
    </div>
  );
}

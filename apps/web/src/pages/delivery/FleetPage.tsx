import { memberCompanies } from '../../lib/permissions';
import { useState } from 'react';
import { ModuleKpis } from '../../components/ModuleKpis';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Link } from 'react-router';
import { CarFront, Plus } from 'lucide-react';
import { Button, EmptyState, Field } from '../../components/ui';
import { useMe } from '../../lib/api';
import { useSubmit } from '../../lib/forms';
import { getJson } from '../../lib/jobs';
import { dayLabel } from '../../lib/leave';
import { moduleOn } from '../../lib/modules';
import { sendJson } from '../../lib/quotes';
import { FormMessage } from '../auth/AuthLayout';

interface DateState {
  field: string;
  label: string;
  on: string | null;
  days: number | null;
  state: 'ok' | 'soon' | 'overdue' | 'missing';
}
interface Fleet {
  vehicles: {
    id: string;
    registration: string;
    description: string | null;
    driver_id: string | null;
    driver: string | null;
    dates: DateState[];
  }[];
  drivers: { id: string; name: string; licence_code: string | null; dates: DateState[] }[];
  /** Vans brought over to Equipment (Sprint 41B); they're looked after there now. */
  moved_to_equipment?: number;
}

const tone: Record<DateState['state'], string> = {
  ok: 'bg-emerald-50 text-emerald-900',
  soon: 'bg-amber-100 text-amber-900',
  overdue: 'bg-red-100 text-red-900',
  missing: 'bg-slate-100 text-slate-600',
};

function Dates({ dates }: { dates: DateState[] }) {
  return (
    <div className="flex flex-wrap gap-1.5">
      {dates.map((d) => (
        <span
          key={d.field}
          className={`rounded-full px-2 py-0.5 text-xs font-semibold ${tone[d.state]}`}
        >
          {d.label}:{' '}
          {d.on === null
            ? 'not added'
            : d.state === 'overdue'
              ? `ran out ${dayLabel(d.on)}`
              : d.state === 'soon'
                ? `${dayLabel(d.on)} (${d.days === 0 ? 'today' : `${d.days} days`})`
                : dayLabel(d.on)}
        </span>
      ))}
    </div>
  );
}

/**
 * Fleet paperwork (Sprint 28B-2): licence discs, services and roadworthies on
 * vehicles, driving licences and PrDPs on drivers; reminders come before each.
 */
export function FleetPage() {
  const me = useMe();
  const queryClient = useQueryClient();
  const companies = memberCompanies(me.data).filter((c) => moduleOn(me.data, 'delivery', c.id));
  const company = companies[0]?.id ?? '';
  const q = useQuery({
    enabled: company !== '',
    queryKey: ['delivery', 'fleet', company],
    queryFn: async () => (await getJson<{ data: Fleet }>(`companies/${company}/fleet`)).data,
  });
  const [editing, setEditing] = useState<string | null>(null);
  const f = q.data;
  const attention = [...(f?.vehicles ?? []), ...(f?.drivers ?? [])]
    .flatMap((x) => x.dates)
    .filter((d) => d.state === 'soon' || d.state === 'overdue').length;
  const saved = (data: Fleet) => {
    queryClient.setQueryData(['delivery', 'fleet', company], data);
    setEditing(null);
  };
  return (
    <div className="flex max-w-4xl flex-col gap-4">
      <header className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="flex items-center gap-2 text-2xl font-bold">
            <CarFront aria-hidden className="h-6 w-6 text-brand" /> Fleet
          </h1>
          <p className="text-sm text-text-muted">
            Licence discs, services and roadworthies; drivers’ licences and PrDPs. You and the
            driver get reminders before each date.
          </p>
        </div>
        <Button onClick={() => setEditing('new')}>
          <Plus aria-hidden className="h-4 w-4" /> Add a vehicle
        </Button>
      </header>
      {company ? <ModuleKpis module="fleet" companyId={company} /> : null}
      {attention ? (
        <p className="w-fit rounded-full bg-amber-100 px-3 py-1 text-sm font-semibold text-amber-900">
          {attention} {attention === 1 ? 'needs' : 'need'} attention
        </p>
      ) : null}
      {editing === 'new' ? (
        <VehicleForm
          company={company}
          drivers={f?.drivers ?? []}
          onSaved={saved}
          onCancel={() => setEditing(null)}
        />
      ) : null}
      <section aria-label="Vehicles" className="flex flex-col gap-2">
        <h2 className="font-semibold">Vehicles</h2>
        {(f?.moved_to_equipment ?? 0) > 0 ? (
          <p className="rounded-md bg-surface px-3 py-2 text-sm text-text-muted ring-1 ring-border">
            {f?.moved_to_equipment === 1 ? '1 van is' : `${f?.moved_to_equipment} vans are`} now
            looked after in{' '}
            <Link to="/assets?kind=vehicle" className="font-semibold text-brand hover:underline">
              Equipment
            </Link>
            , with services, papers and trips in one place.
          </p>
        ) : null}
        {f && f.vehicles.length === 0 && !f.moved_to_equipment && editing !== 'new' ? (
          <EmptyState
            icon={CarFront}
            title="Add your first vehicle"
            message="Add the registration and the dates on its licence disc, service and roadworthy."
          />
        ) : null}
        {(f?.vehicles ?? []).map((v) =>
          editing === v.id ? (
            <VehicleForm
              key={v.id}
              company={company}
              vehicle={v}
              drivers={f?.drivers ?? []}
              onSaved={saved}
              onCancel={() => setEditing(null)}
            />
          ) : (
            <button
              key={v.id}
              type="button"
              onClick={() => setEditing(v.id)}
              className="flex flex-col gap-2 rounded-xl border border-border bg-surface p-3 text-left shadow-sm hover:border-brand"
            >
              <span className="flex flex-wrap items-baseline gap-2">
                <span className="font-mono text-lg font-bold">{v.registration}</span>
                <span className="text-sm text-text-muted">
                  {[v.description, v.driver].filter(Boolean).join(' · ')}
                </span>
              </span>
              <Dates dates={v.dates} />
            </button>
          ),
        )}
      </section>
      <section aria-label="Drivers" className="flex flex-col gap-2">
        <h2 className="font-semibold">Drivers</h2>
        {(f?.drivers ?? []).map((d) =>
          editing === d.id ? (
            <PapersForm
              key={d.id}
              company={company}
              driver={d}
              onSaved={saved}
              onCancel={() => setEditing(null)}
            />
          ) : (
            <button
              key={d.id}
              type="button"
              onClick={() => setEditing(d.id)}
              className="flex flex-col gap-2 rounded-xl border border-border bg-surface p-3 text-left shadow-sm hover:border-brand"
            >
              <span className="font-semibold">
                {d.name}
                {d.licence_code ? (
                  <span className="ml-2 text-sm font-normal text-text-muted">
                    Code {d.licence_code}
                  </span>
                ) : null}
              </span>
              <Dates dates={d.dates} />
            </button>
          ),
        )}
      </section>
    </div>
  );
}

function VehicleForm({
  company,
  vehicle,
  drivers,
  onSaved,
  onCancel,
}: {
  company: string;
  vehicle?: Fleet['vehicles'][number];
  drivers: Fleet['drivers'];
  onSaved: (f: Fleet) => void;
  onCancel: () => void;
}) {
  const { busy, fieldErrors, message, run } = useSubmit();
  const on = (field: string) => vehicle?.dates.find((d) => d.field === field)?.on ?? '';
  const [v, setV] = useState({
    registration: vehicle?.registration ?? '',
    description: vehicle?.description ?? '',
    driver_id: vehicle?.driver_id ?? '',
    disc: on('disc_expires_on'),
    service: on('service_due_on'),
    roadworthy: on('roadworthy_expires_on'),
  });
  const set = (k: keyof typeof v) => (e: { target: { value: string } }) =>
    setV((x) => ({ ...x, [k]: e.target.value }));
  async function save() {
    const body = {
      registration: v.registration,
      description: v.description || null,
      driver_id: v.driver_id || null,
      disc_expires_on: v.disc || null,
      service_due_on: v.service || null,
      roadworthy_expires_on: v.roadworthy || null,
    };
    const r = await run(() =>
      vehicle
        ? sendJson<{ data: Fleet }>(
            'PATCH',
            `companies/${company}/fleet/vehicles/${vehicle.id}`,
            body,
          )
        : sendJson<{ data: Fleet }>('POST', `companies/${company}/fleet/vehicles`, body),
    );
    if (r) onSaved(r.data);
  }
  return (
    <form
      aria-label={vehicle ? `Change ${vehicle.registration}` : 'Add a vehicle'}
      onSubmit={(e) => {
        e.preventDefault();
        void save();
      }}
      className="flex flex-col gap-3 rounded-xl border border-border bg-surface p-4 shadow-sm"
    >
      <div className="grid gap-3 sm:grid-cols-3">
        <Field
          label="Registration"
          value={v.registration}
          onChange={set('registration')}
          error={fieldErrors.registration}
          required
        />
        <Field
          label="Vehicle (optional)"
          value={v.description}
          onChange={set('description')}
          placeholder="Isuzu NPR 400"
        />
        <label className="flex flex-col gap-1.5 text-sm font-semibold">
          Usual driver
          <select
            value={v.driver_id}
            onChange={set('driver_id')}
            className="min-h-11 rounded-md border border-border bg-surface px-3 font-normal"
          >
            <option value="">Nobody</option>
            {drivers.map((d) => (
              <option key={d.id} value={d.id}>
                {d.name}
              </option>
            ))}
          </select>
        </label>
      </div>
      <div className="grid gap-3 sm:grid-cols-3">
        <Field label="Licence disc expires" type="date" value={v.disc} onChange={set('disc')} />
        <Field label="Next service" type="date" value={v.service} onChange={set('service')} />
        <Field
          label="Roadworthy expires"
          type="date"
          value={v.roadworthy}
          onChange={set('roadworthy')}
        />
      </div>
      <FormMessage message={message} />
      <div className="flex gap-2">
        <Button type="submit" loading={busy}>
          {vehicle ? 'Save' : 'Add the vehicle'}
        </Button>
        <Button type="button" variant="ghost" onClick={onCancel}>
          Cancel
        </Button>
      </div>
    </form>
  );
}

function PapersForm({
  company,
  driver,
  onSaved,
  onCancel,
}: {
  company: string;
  driver: Fleet['drivers'][number];
  onSaved: (f: Fleet) => void;
  onCancel: () => void;
}) {
  const { busy, message, run } = useSubmit();
  const on = (field: string) => driver.dates.find((d) => d.field === field)?.on ?? '';
  const [p, setP] = useState({
    licence: on('licence_expires_on'),
    code: driver.licence_code ?? '',
    prdp: on('prdp_expires_on'),
  });
  async function save() {
    const r = await run(() =>
      sendJson<{ data: Fleet }>('PUT', `companies/${company}/fleet/drivers/${driver.id}`, {
        licence_expires_on: p.licence || null,
        licence_code: p.code || null,
        prdp_expires_on: p.prdp || null,
      }),
    );
    if (r) onSaved(r.data);
  }
  return (
    <form
      aria-label={`${driver.name}’s papers`}
      onSubmit={(e) => {
        e.preventDefault();
        void save();
      }}
      className="flex flex-col gap-3 rounded-xl border border-border bg-surface p-4 shadow-sm"
    >
      <p className="font-semibold">{driver.name}</p>
      <div className="grid gap-3 sm:grid-cols-3">
        <Field
          label="Driving licence expires"
          type="date"
          value={p.licence}
          onChange={(e) => setP((x) => ({ ...x, licence: e.target.value }))}
        />
        <Field
          label="Licence code"
          value={p.code}
          onChange={(e) => setP((x) => ({ ...x, code: e.target.value }))}
          placeholder="C1, EC"
        />
        <Field
          label="PrDP expires"
          type="date"
          value={p.prdp}
          onChange={(e) => setP((x) => ({ ...x, prdp: e.target.value }))}
        />
      </div>
      <FormMessage message={message} />
      <div className="flex gap-2">
        <Button type="submit" loading={busy}>
          Save
        </Button>
        <Button type="button" variant="ghost" onClick={onCancel}>
          Cancel
        </Button>
      </div>
    </form>
  );
}

import { useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { CalendarClock, Laptop, Plus } from 'lucide-react';
import { Button, Field } from '../../components/ui';
import { rand } from '../../lib/costing';
import {
  kindLabel,
  kinds,
  toMinutes,
  useClientIt,
  type Device,
  type SupportContract,
} from '../../lib/clientIt';
import { useSubmit } from '../../lib/forms';
import { dayLabel } from '../../lib/leave';
import { sendJson } from '../../lib/quotes';
import { FormMessage } from '../auth/AuthLayout';
import { ContractLine } from './ContractLine';

const warrantyTone: Record<Device['warranty'], string> = {
  ok: 'bg-emerald-50 text-emerald-900',
  ending: 'bg-amber-100 text-amber-900',
  ended: 'bg-red-100 text-red-900',
  unknown: 'bg-slate-100 text-slate-600',
};

/** A client's IT on their page (Sprint 28C): their contract, its hours and visits, and their devices. */
export function ClientIt({ clientId }: { clientId: string }) {
  const q = useClientIt(clientId);
  const [adding, setAdding] = useState<'device' | 'contract' | null>(null);
  const [editing, setEditing] = useState<string | null>(null);
  const d = q.data;
  if (!d) return null;
  const company = d.can_devices[0] ?? d.can_contracts[0] ?? '';
  const contract = d.contracts.find((c) => c.active) ?? d.contracts[0];
  return (
    <section
      aria-label="IT"
      className="flex flex-col gap-3 rounded-xl border border-border bg-surface p-4 shadow-sm"
    >
      <div className="flex items-center gap-2">
        <Laptop aria-hidden className="h-5 w-5 text-brand" />
        <h2 className="flex-1 font-semibold">IT</h2>
      </div>
      {contract && editing !== contract.id ? (
        <button
          type="button"
          onClick={() => d.can_contracts.includes(contract.company_id) && setEditing(contract.id)}
          className="rounded-lg bg-background p-3 text-left"
        >
          <ContractLine contract={contract} />
          {contract.next_visit_on ? (
            <p className="mt-2 flex items-center gap-1 text-xs text-text-muted">
              <CalendarClock aria-hidden className="h-3 w-3" /> Next maintenance visit{' '}
              {dayLabel(contract.next_visit_on)} (every {contract.visit_every_months} months)
            </p>
          ) : null}
          {contract.monthly_fee_minor ? (
            <p className="mt-1 text-xs text-text-muted">
              {rand(contract.monthly_fee_minor)} a month
            </p>
          ) : null}
        </button>
      ) : null}
      {contract && editing === contract.id ? (
        <ContractForm
          clientId={clientId}
          company={company}
          contract={contract}
          onDone={() => setEditing(null)}
        />
      ) : null}
      {!contract && d.can_contracts.length && adding !== 'contract' ? (
        <Button variant="secondary" onClick={() => setAdding('contract')}>
          <Plus aria-hidden className="h-4 w-4" /> Support contract
        </Button>
      ) : null}
      {adding === 'contract' ? (
        <ContractForm
          clientId={clientId}
          company={d.can_contracts[0] ?? company}
          onDone={() => setAdding(null)}
        />
      ) : null}
      <div className="flex items-center justify-between">
        <h3 className="text-sm font-semibold">Devices ({d.devices.length})</h3>
        {d.can_devices.length && adding !== 'device' ? (
          <Button
            variant="ghost"
            className="min-h-8 px-2 text-xs"
            onClick={() => setAdding('device')}
          >
            <Plus aria-hidden className="h-4 w-4" /> Add
          </Button>
        ) : null}
      </div>
      {adding === 'device' ? (
        <DeviceForm
          clientId={clientId}
          company={d.can_devices[0] ?? company}
          onDone={() => setAdding(null)}
        />
      ) : null}
      <ul className="flex flex-col divide-y divide-border">
        {d.devices.map((x) =>
          editing === x.id ? (
            <li key={x.id} className="py-2">
              <DeviceForm
                clientId={clientId}
                company={x.company_id}
                device={x}
                onDone={() => setEditing(null)}
              />
            </li>
          ) : (
            <li key={x.id}>
              <button
                type="button"
                onClick={() => setEditing(x.id)}
                className="flex w-full flex-col gap-1 py-2 text-left text-sm"
              >
                <span className="flex items-baseline gap-2">
                  <span className="font-medium">{x.name}</span>
                  <span className="text-xs text-text-muted">{kindLabel(x.kind)}</span>
                </span>
                {x.make_model || x.site || x.used_by ? (
                  <span className="text-xs text-text-muted">
                    {[x.make_model, x.site, x.used_by].filter(Boolean).join(' · ')}
                  </span>
                ) : null}
                <span className="flex flex-wrap gap-1.5">
                  {x.warranty !== 'unknown' ? (
                    <span
                      className={`rounded-full px-2 py-0.5 text-xs font-semibold ${warrantyTone[x.warranty]}`}
                    >
                      {x.warranty === 'ended'
                        ? 'Warranty ended'
                        : `Warranty to ${dayLabel(x.warranty_ends_on ?? '')}`}
                    </span>
                  ) : null}
                  {x.tickets ? (
                    <span className="rounded-full bg-background px-2 py-0.5 text-xs">
                      {x.tickets} {x.tickets === 1 ? 'ticket' : 'tickets'}
                    </span>
                  ) : null}
                </span>
              </button>
            </li>
          ),
        )}
      </ul>
      {d.devices.length === 0 && adding !== 'device' ? (
        <p className="text-sm text-text-muted">
          Add their PCs, printers, routers and servers: tickets link to them, and you see each
          device’s history.
        </p>
      ) : null}
    </section>
  );
}

function DeviceForm({
  clientId,
  company,
  device,
  onDone,
}: {
  clientId: string;
  company: string;
  device?: Device;
  onDone: () => void;
}) {
  const queryClient = useQueryClient();
  const { busy, fieldErrors, message, run } = useSubmit();
  const [f, setF] = useState({
    name: device?.name ?? '',
    kind: device?.kind ?? 'desktop',
    make_model: device?.make_model ?? '',
    serial: device?.serial ?? '',
    site: device?.site ?? '',
    used_by: device?.used_by ?? '',
    warranty_ends_on: device?.warranty_ends_on ?? '',
  });
  const set = (k: keyof typeof f) => (e: { target: { value: string } }) =>
    setF((x) => ({ ...x, [k]: e.target.value }));
  async function save() {
    const body = {
      ...f,
      make_model: f.make_model || null,
      serial: f.serial || null,
      site: f.site || null,
      used_by: f.used_by || null,
      warranty_ends_on: f.warranty_ends_on || null,
    };
    const ok = await run(() =>
      device
        ? sendJson('PATCH', `devices/${device.id}`, body)
        : sendJson('POST', `clients/${clientId}/devices`, { ...body, company_id: company }),
    );
    if (ok) {
      await queryClient.invalidateQueries({ queryKey: ['client-it', clientId] });
      onDone();
    }
  }
  return (
    <form
      aria-label={device ? `Change ${device.name}` : 'Add a device'}
      onSubmit={(e) => {
        e.preventDefault();
        void save();
      }}
      className="flex flex-col gap-2 rounded-lg bg-background p-3"
    >
      <div className="grid gap-2 sm:grid-cols-2">
        <Field
          label="Name"
          value={f.name}
          onChange={set('name')}
          placeholder="Reception PC"
          error={fieldErrors.name}
          required
        />
        <label className="flex flex-col gap-1.5 text-sm font-semibold">
          Kind
          <select
            value={f.kind}
            onChange={set('kind')}
            className="min-h-11 rounded-md border border-border bg-surface px-3 font-normal"
          >
            {kinds.map((k) => (
              <option key={k.key} value={k.key}>
                {k.label}
              </option>
            ))}
          </select>
        </label>
        <Field label="Make and model" value={f.make_model} onChange={set('make_model')} />
        <Field label="Serial number" value={f.serial} onChange={set('serial')} />
        <Field label="Where" value={f.site} onChange={set('site')} placeholder="Front desk" />
        <Field label="Who uses it" value={f.used_by} onChange={set('used_by')} />
        <Field
          label="Warranty ends"
          type="date"
          value={f.warranty_ends_on}
          onChange={set('warranty_ends_on')}
        />
      </div>
      <p className="text-xs text-text-muted">
        Never type passwords here; keep them in a password manager.
      </p>
      <FormMessage message={message} />
      <div className="flex gap-2">
        <Button type="submit" loading={busy}>
          {device ? 'Save' : 'Add the device'}
        </Button>
        <Button type="button" variant="ghost" onClick={onDone}>
          Cancel
        </Button>
      </div>
    </form>
  );
}

function ContractForm({
  clientId,
  company,
  contract,
  onDone,
}: {
  clientId: string;
  company: string;
  contract?: SupportContract;
  onDone: () => void;
}) {
  const queryClient = useQueryClient();
  const { busy, fieldErrors, message, run } = useSubmit();
  const [f, setF] = useState(() => ({
    plan: contract?.plan ?? 'Gold',
    hours: contract ? String(contract.monthly_minutes / 60) : '10',
    respond: contract?.respond_minutes ? String(contract.respond_minutes / 60) : '1',
    resolve: contract?.resolve_minutes ? String(contract.resolve_minutes / 60) : '8',
    fee: contract ? String(contract.monthly_fee_minor / 100) : '',
    starts_on: contract?.starts_on ?? new Date().toISOString().slice(0, 10),
    every: contract?.visit_every_months ? String(contract.visit_every_months) : '3',
    after_hours: contract?.after_hours ?? false,
  }));
  const set = (k: keyof typeof f) => (e: { target: { value: string } }) =>
    setF((x) => ({ ...x, [k]: e.target.value }));
  async function save() {
    const body = {
      plan: f.plan,
      monthly_minutes: toMinutes(f.hours),
      respond_minutes: toMinutes(f.respond) || null,
      resolve_minutes: toMinutes(f.resolve) || null,
      monthly_fee_minor: Math.round(Number(f.fee || 0) * 100),
      starts_on: f.starts_on,
      visit_every_months: Number(f.every) || null,
      after_hours: f.after_hours,
    };
    const ok = await run(() =>
      contract
        ? sendJson('PATCH', `support-contracts/${contract.id}`, body)
        : sendJson('POST', `clients/${clientId}/contracts`, { ...body, company_id: company }),
    );
    if (ok) {
      await queryClient.invalidateQueries({ queryKey: ['client-it', clientId] });
      onDone();
    }
  }
  return (
    <form
      aria-label="Support contract"
      onSubmit={(e) => {
        e.preventDefault();
        void save();
      }}
      className="flex flex-col gap-2 rounded-lg bg-background p-3"
    >
      <div className="grid gap-2 sm:grid-cols-2">
        <Field
          label="Plan"
          value={f.plan}
          onChange={set('plan')}
          error={fieldErrors.plan}
          required
        />
        <Field
          label="Hours included a month"
          value={f.hours}
          onChange={set('hours')}
          inputMode="decimal"
        />
        <Field
          label="Reply within (hours)"
          value={f.respond}
          onChange={set('respond')}
          inputMode="decimal"
          hint="Their tickets get these time targets."
        />
        <Field
          label="Fix within (hours)"
          value={f.resolve}
          onChange={set('resolve')}
          inputMode="decimal"
        />
        <Field label="Fee a month (R)" value={f.fee} onChange={set('fee')} inputMode="decimal" />
        <Field
          label="Starts"
          type="date"
          value={f.starts_on}
          onChange={set('starts_on')}
          error={fieldErrors.starts_on}
        />
        <Field
          label="Maintenance visit every (months)"
          value={f.every}
          onChange={set('every')}
          inputMode="numeric"
          hint="A visit job is created on the day, with their devices listed."
        />
      </div>
      <label className="flex items-center gap-2 text-sm">
        <input
          type="checkbox"
          checked={f.after_hours}
          onChange={(e) => setF((x) => ({ ...x, after_hours: e.target.checked }))}
          className="h-4 w-4"
        />
        Includes after-hours call-outs
      </label>
      <FormMessage message={message} />
      <div className="flex gap-2">
        <Button type="submit" loading={busy}>
          Save the contract
        </Button>
        <Button type="button" variant="ghost" onClick={onDone}>
          Cancel
        </Button>
      </div>
    </form>
  );
}

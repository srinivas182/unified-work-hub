import { useState, type FormEvent } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { Button, Field } from '../../components/ui';
import { useSubmit } from '../../lib/forms';
import { useAssignable } from '../../lib/jobs';
import { sendJson } from '../../lib/quotes';
import { kindWords, type Asset, type AssetKind, type AssetShow, type Plan } from '../../lib/assets';
import { toMinor } from '../../lib/stock';
import { FormMessage } from '../auth/AuthLayout';
import { Dialog } from '../stock/StockDialogs';

/* The assets forms (Sprint 41A): add or change an asset, a maintenance plan, a reading, a fault, maintenance done. */

function useRefresh() {
  const queryClient = useQueryClient();
  return () => {
    void queryClient.invalidateQueries({ queryKey: ['assets'] });
    void queryClient.invalidateQueries({ queryKey: ['jobs'] });
  };
}

const num = (v: FormDataEntryValue | null): number | null => {
  const s = String(v ?? '').replace(/\s/g, '');
  return s === '' || Number.isNaN(Number(s)) ? null : Math.round(Number(s));
};
const text = (v: FormDataEntryValue | null): string | null => {
  const s = String(v ?? '').trim();
  return s === '' ? null : s;
};

export function AssetForm({
  companyId,
  asset,
  onClose,
  onSaved,
}: {
  companyId: string;
  asset?: AssetShow;
  onClose: () => void;
  onSaved: (id: string) => void;
}) {
  const submit = useSubmit();
  const refresh = useRefresh();
  const people = useAssignable(companyId);
  const [kind, setKind] = useState<AssetKind>(asset?.kind ?? 'equipment');
  const [unit, setUnit] = useState<string>(asset?.meter_unit ?? (kind === 'vehicle' ? 'km' : ''));

  async function save(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const f = new FormData(e.currentTarget);
    const body: Record<string, unknown> = {
      name: text(f.get('name')),
      kind,
      make: text(f.get('make')),
      model: text(f.get('model')),
      serial: text(f.get('serial')),
      category: text(f.get('category')),
      location: text(f.get('location')),
      holder_id: text(f.get('holder_id')),
      bought_on: text(f.get('bought_on')),
      cost_minor: toMinor(String(f.get('cost') ?? '')),
      warranty_until: text(f.get('warranty_until')),
      meter_unit: unit || null,
    };
    if (!asset) body.meter_reading = unit ? num(f.get('meter_reading')) : null;
    const r = await submit.run(() =>
      asset
        ? sendJson<{ data: Asset }>('PATCH', `assets/${asset.id}`, body)
        : sendJson<{ data: Asset }>('POST', 'assets', { company_id: companyId, ...body }),
    );
    if (r) {
      refresh();
      onSaved(r.data.id);
    }
  }
  const e = submit.fieldErrors;
  return (
    <Dialog
      title={asset ? `Change ${asset.name}` : 'Add equipment or a vehicle'}
      subtitle={
        asset ? undefined : 'Only the name is needed. A tag like A-0001 is given for its label.'
      }
      onClose={onClose}
      wide
    >
      <form onSubmit={save} className="grid gap-3 sm:grid-cols-2">
        <fieldset className="flex flex-col gap-1.5 sm:col-span-2">
          <legend className="text-sm font-semibold">What is it?</legend>
          <div className="grid grid-cols-2 gap-2 sm:grid-cols-4">
            {(Object.keys(kindWords) as AssetKind[]).map((k) => (
              <label
                key={k}
                className={`flex min-h-11 cursor-pointer items-center justify-center rounded-md border text-sm ${kind === k ? 'border-brand bg-brand/10 font-semibold' : 'border-border'}`}
              >
                <input
                  type="radio"
                  name="kind"
                  className="sr-only"
                  checked={kind === k}
                  onChange={() => {
                    setKind(k);
                    if (k === 'vehicle' && !unit) setUnit('km');
                  }}
                />
                {kindWords[k]}
              </label>
            ))}
          </div>
        </fieldset>
        <div className="sm:col-span-2">
          <Field
            label="Name"
            name="name"
            required
            defaultValue={asset?.name}
            placeholder={kind === 'vehicle' ? 'Toyota Hilux, CA 123-456' : 'Generator 6.5 kVA'}
            error={e.name}
          />
        </div>
        <Field label="Make" name="make" defaultValue={asset?.make ?? ''} placeholder="Honda" />
        <Field label="Model" name="model" defaultValue={asset?.model ?? ''} placeholder="EG6500" />
        <Field label="Serial number" name="serial" defaultValue={asset?.serial ?? ''} />
        <Field
          label="Group"
          name="category"
          defaultValue={asset?.category ?? ''}
          placeholder="Power"
        />
        <Field
          label="Where it’s kept"
          name="location"
          defaultValue={asset?.location ?? ''}
          placeholder="Main store, Soweto"
        />
        <label className="flex flex-col gap-1.5 text-sm font-semibold">
          Who has it
          <select
            name="holder_id"
            defaultValue={asset?.holder_id ?? ''}
            className="min-h-11 rounded-md border border-border bg-surface px-2 font-normal"
          >
            <option value="">Nobody in particular</option>
            {(people.data ?? []).map((p) => (
              <option key={p.id} value={p.id}>
                {p.name}
              </option>
            ))}
          </select>
        </label>
        <Field
          label="Bought on"
          name="bought_on"
          type="date"
          defaultValue={asset?.bought_on ?? ''}
        />
        <Field
          label="Cost (excl. VAT)"
          name="cost"
          inputMode="decimal"
          defaultValue={asset?.cost_minor ? String(asset.cost_minor / 100) : ''}
          placeholder="R 0.00"
        />
        <Field
          label="Warranty until"
          name="warranty_until"
          type="date"
          defaultValue={asset?.warranty_until ?? ''}
        />
        <label className="flex flex-col gap-1.5 text-sm font-semibold">
          Meter
          <select
            value={unit}
            onChange={(ev) => setUnit(ev.target.value)}
            className="min-h-11 rounded-md border border-border bg-surface px-2 font-normal"
          >
            <option value="">No meter</option>
            <option value="km">Kilometres (odometer)</option>
            <option value="hours">Hours (hour meter)</option>
          </select>
        </label>
        {!asset && unit ? (
          <Field
            label={unit === 'km' ? 'Odometer now' : 'Hour meter now'}
            name="meter_reading"
            inputMode="numeric"
            error={e.meter_reading}
          />
        ) : null}
        <div className="sm:col-span-2">
          <FormMessage message={submit.message} />
          <div className="flex justify-end gap-2">
            <Button type="button" variant="secondary" onClick={onClose}>
              Cancel
            </Button>
            <Button type="submit" disabled={submit.busy}>
              {asset ? 'Save' : 'Add'}
            </Button>
          </div>
        </div>
      </form>
    </Dialog>
  );
}

export function PlanForm({
  asset,
  plan,
  onClose,
}: {
  asset: AssetShow;
  plan?: Plan;
  onClose: () => void;
}) {
  const submit = useSubmit();
  const refresh = useRefresh();
  const people = useAssignable(asset.company_id);
  const unit = asset.meter_unit;
  async function save(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const f = new FormData(e.currentTarget);
    const body = {
      name: text(f.get('name')),
      every_months: num(f.get('every_months')),
      every_meter: unit ? num(f.get('every_meter')) : null,
      last_done_on: text(f.get('last_done_on')),
      last_done_meter: unit ? num(f.get('last_done_meter')) : null,
      lead_days: num(f.get('lead_days')) ?? 14,
      owner_id: text(f.get('owner_id')),
      checklist: text(f.get('checklist')),
      make_job: f.get('make_job') === 'on',
    };
    const r = await submit.run(() =>
      plan
        ? sendJson('PATCH', `asset-plans/${plan.id}`, body)
        : sendJson('POST', `assets/${asset.id}/plans`, body),
    );
    if (r) {
      refresh();
      onClose();
    }
  }
  const e = submit.fieldErrors;
  return (
    <Dialog
      title={plan ? `Change ${plan.name}` : 'Plan maintenance'}
      subtitle={`${asset.name}. When it comes due, a job is made for whoever looks after it.`}
      onClose={onClose}
      wide
    >
      <form onSubmit={save} className="grid gap-3 sm:grid-cols-2">
        <div className="sm:col-span-2">
          <Field
            label="What"
            name="name"
            required
            defaultValue={plan?.name ?? 'Service'}
            placeholder="Service, safety inspection, filter change"
            error={e.name}
          />
        </div>
        <Field
          label="Every how many months"
          name="every_months"
          inputMode="numeric"
          defaultValue={plan?.every_months ?? ''}
          placeholder="6"
          error={e.every_months}
        />
        {unit ? (
          <Field
            label={`Or every how many ${unit === 'km' ? 'kilometres' : 'hours'}`}
            name="every_meter"
            inputMode="numeric"
            defaultValue={plan?.every_meter ?? ''}
            placeholder={unit === 'km' ? '15000' : '250'}
            hint="Whichever comes first."
            error={e.every_meter}
          />
        ) : (
          <div />
        )}
        <Field
          label="Last done on"
          name="last_done_on"
          type="date"
          defaultValue={plan?.last_done_on ?? ''}
          hint="Leave empty to count from today."
        />
        {unit ? (
          <Field
            label={`Last done at (${unit})`}
            name="last_done_meter"
            inputMode="numeric"
            defaultValue={plan?.last_done_meter ?? ''}
            hint="Leave empty to count from the reading now."
          />
        ) : (
          <div />
        )}
        <Field
          label="Make the job this many days before"
          name="lead_days"
          inputMode="numeric"
          defaultValue={plan?.lead_days ?? 14}
        />
        <label className="flex flex-col gap-1.5 text-sm font-semibold">
          Who looks after it
          <select
            name="owner_id"
            defaultValue={plan?.owner_id ?? asset.holder_id ?? ''}
            className="min-h-11 rounded-md border border-border bg-surface px-2 font-normal"
          >
            <option value="">Whoever has the asset</option>
            {(people.data ?? []).map((p) => (
              <option key={p.id} value={p.id}>
                {p.name}
              </option>
            ))}
          </select>
        </label>
        <label className="flex flex-col gap-1.5 text-sm font-semibold sm:col-span-2">
          Checklist (one step per line)
          <textarea
            name="checklist"
            rows={3}
            defaultValue={plan?.checklist ?? ''}
            placeholder={'Change the oil\nClean the air filter'}
            className="rounded-md border border-border bg-surface p-3 font-normal"
          />
        </label>
        <label className="flex items-center gap-2 text-sm sm:col-span-2">
          <input
            type="checkbox"
            name="make_job"
            defaultChecked={plan?.make_job ?? true}
            className="h-4 w-4"
          />
          Make the job by itself when it comes due
        </label>
        <div className="sm:col-span-2">
          <FormMessage message={submit.message} />
          <div className="flex justify-end gap-2">
            <Button type="button" variant="secondary" onClick={onClose}>
              Cancel
            </Button>
            <Button type="submit" disabled={submit.busy}>
              {plan ? 'Save' : 'Add plan'}
            </Button>
          </div>
        </div>
      </form>
    </Dialog>
  );
}

export function ReadingForm({ asset, onClose }: { asset: AssetShow; onClose: () => void }) {
  const submit = useSubmit();
  const refresh = useRefresh();
  async function save(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const r = await submit.run(() =>
      sendJson('POST', `assets/${asset.id}/readings`, {
        reading: num(new FormData(e.currentTarget).get('reading')),
      }),
    );
    if (r) {
      refresh();
      onClose();
    }
  }
  return (
    <Dialog
      title={asset.meter_unit === 'km' ? 'Odometer reading' : 'Hour meter reading'}
      subtitle={
        asset.meter_reading !== null
          ? `Last: ${asset.meter_reading.toLocaleString('en-ZA').replace(/,/g, ' ')} ${asset.meter_unit}`
          : undefined
      }
      onClose={onClose}
    >
      <form onSubmit={save} className="flex flex-col gap-3">
        <Field
          label={`Reading now (${asset.meter_unit})`}
          name="reading"
          inputMode="numeric"
          required
          autoFocus
          error={submit.fieldErrors.reading}
        />
        <FormMessage message={submit.message} />
        <div className="flex justify-end gap-2">
          <Button type="button" variant="secondary" onClick={onClose}>
            Cancel
          </Button>
          <Button type="submit" disabled={submit.busy}>
            Save
          </Button>
        </div>
      </form>
    </Dialog>
  );
}

export function LogForm({
  asset,
  kind,
  onClose,
}: {
  asset: AssetShow;
  kind: 'fault' | 'repair' | 'inspection';
  onClose: () => void;
}) {
  const submit = useSubmit();
  const refresh = useRefresh();
  const [made, setMade] = useState<string>();
  async function save(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const f = new FormData(e.currentTarget);
    const r = await submit.run(() =>
      sendJson<{ data: { job: { id: string; reference: string } | null } }>(
        'POST',
        `assets/${asset.id}/log`,
        {
          kind,
          note: text(f.get('note')),
          cost_minor: kind === 'fault' ? null : toMinor(String(f.get('cost') ?? '')),
          make_job: kind === 'fault' && f.get('make_job') === 'on',
        },
      ),
    );
    if (r) {
      refresh();
      if (r.data.job) setMade(r.data.job.reference);
      else onClose();
    }
  }
  const title =
    kind === 'fault'
      ? 'Report a fault'
      : kind === 'repair'
        ? 'Record a repair'
        : 'Record an inspection';
  return (
    <Dialog title={title} subtitle={asset.name} onClose={onClose}>
      {made ? (
        <div className="flex flex-col gap-3">
          <p role="status" className="rounded-md bg-emerald-50 p-3 text-sm text-emerald-900">
            Reported. Repair job {made} is on the jobs board.
          </p>
          <div className="flex justify-end">
            <Button onClick={onClose}>Done</Button>
          </div>
        </div>
      ) : (
        <form onSubmit={save} className="flex flex-col gap-3">
          <label className="flex flex-col gap-1.5 text-sm font-semibold">
            {kind === 'fault' ? 'What’s wrong' : 'What was done'}
            <textarea
              name="note"
              required
              rows={3}
              className="rounded-md border border-border bg-surface p-3 font-normal"
            />
          </label>
          {kind !== 'fault' ? (
            <Field label="Cost (excl. VAT)" name="cost" inputMode="decimal" placeholder="R 0.00" />
          ) : null}
          {kind === 'fault' ? (
            <label className="flex items-center gap-2 text-sm">
              <input type="checkbox" name="make_job" defaultChecked className="h-4 w-4" /> Make a
              repair job
            </label>
          ) : null}
          <FormMessage message={submit.message ?? Object.values(submit.fieldErrors)[0]} />
          <div className="flex justify-end gap-2">
            <Button type="button" variant="secondary" onClick={onClose}>
              Cancel
            </Button>
            <Button type="submit" disabled={submit.busy}>
              {kind === 'fault' ? 'Report it' : 'Save'}
            </Button>
          </div>
        </form>
      )}
    </Dialog>
  );
}

export function DoneForm({
  asset,
  plan,
  onClose,
}: {
  asset: AssetShow;
  plan: Plan;
  onClose: () => void;
}) {
  const submit = useSubmit();
  const refresh = useRefresh();
  async function save(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const f = new FormData(e.currentTarget);
    const r = await submit.run(() =>
      sendJson('POST', `asset-plans/${plan.id}/done`, {
        on: text(f.get('on')),
        meter: asset.meter_unit ? num(f.get('meter')) : null,
        cost_minor: toMinor(String(f.get('cost') ?? '')),
        note: text(f.get('note')),
      }),
    );
    if (r) {
      refresh();
      onClose();
    }
  }
  const [today] = useState(() => new Date().toISOString().slice(0, 10));
  return (
    <Dialog
      title={`${plan.name} done`}
      subtitle={`${asset.name}. The next one is worked out from this.`}
      onClose={onClose}
    >
      <form onSubmit={save} className="grid gap-3 sm:grid-cols-2">
        <Field label="Done on" name="on" type="date" defaultValue={today} max={today} />
        {asset.meter_unit ? (
          <Field
            label={`At (${asset.meter_unit})`}
            name="meter"
            inputMode="numeric"
            defaultValue={asset.meter_reading ?? ''}
          />
        ) : (
          <div />
        )}
        <Field label="Cost (excl. VAT)" name="cost" inputMode="decimal" placeholder="R 0.00" />
        <Field label="Note" name="note" placeholder="Done by Toyota Rosebank" />
        <div className="sm:col-span-2">
          <FormMessage message={submit.message ?? Object.values(submit.fieldErrors)[0]} />
          <div className="flex justify-end gap-2">
            <Button type="button" variant="secondary" onClick={onClose}>
              Cancel
            </Button>
            <Button type="submit" disabled={submit.busy}>
              Save
            </Button>
          </div>
        </div>
      </form>
    </Dialog>
  );
}

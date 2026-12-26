import { memberCompanies } from '../../lib/permissions';
import { useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { Button, Field } from '../../components/ui';
import { useMe } from '../../lib/api';
import { useSubmit } from '../../lib/forms';
import { toMinor, type UnitDetail } from '../../lib/property';
import { sendJson } from '../../lib/quotes';
import { FormMessage } from '../auth/AuthLayout';

/** Add or change a unit and its owner (Sprint 28A). */
export function UnitForm({
  unit,
  companies,
  onClose,
  onSaved,
}: {
  unit?: UnitDetail;
  companies: string[];
  onClose: () => void;
  onSaved: (u: UnitDetail) => void;
}) {
  const me = useMe();
  const queryClient = useQueryClient();
  const { busy, fieldErrors, message, run } = useSubmit();
  const names = Object.fromEntries(memberCompanies(me.data).map((c) => [c.id, c.name]));
  const [companyId, setCompanyId] = useState(unit?.company_id ?? companies[0] ?? '');
  const [f, setF] = useState({
    building: unit?.building ?? '',
    label: unit?.label ?? '',
    address: unit?.address ?? '',
    owner_name: unit?.owner_name ?? '',
    owner_phone: unit?.owner_phone ?? '',
    owner_email: unit?.owner_email ?? '',
    limit: unit ? String(unit.approval_limit_minor / 100) : '2000',
  });
  const set = (k: keyof typeof f) => (e: { target: { value: string } }) =>
    setF((x) => ({ ...x, [k]: e.target.value }));
  async function save() {
    const body = {
      building: f.building || null,
      label: f.label,
      address: f.address || null,
      owner_name: f.owner_name || null,
      owner_phone: f.owner_phone || null,
      owner_email: f.owner_email || null,
      approval_limit_minor: toMinor(f.limit),
    };
    const saved = await run(() =>
      unit
        ? sendJson<{ data: UnitDetail }>('PATCH', `property/units/${unit.id}`, body)
        : sendJson<{ data: UnitDetail }>('POST', 'property/units', {
            ...body,
            company_id: companyId,
          }),
    );
    if (saved) {
      await queryClient.invalidateQueries({ queryKey: ['property'] });
      onSaved(saved.data);
    }
  }
  return (
    <form
      aria-label={unit ? 'Change the unit' : 'Add a unit'}
      onSubmit={(e) => {
        e.preventDefault();
        void save();
      }}
      className="flex flex-col gap-3 rounded-xl border border-border bg-surface p-4 shadow-sm"
    >
      <h2 className="font-semibold">{unit ? 'Change the unit' : 'Add a unit'}</h2>
      {!unit && companies.length > 1 ? (
        <label className="flex flex-col gap-1.5 text-sm font-semibold">
          Company
          <select
            value={companyId}
            onChange={(e) => setCompanyId(e.target.value)}
            className="min-h-11 rounded-md border border-border bg-surface px-3 font-normal"
          >
            {companies.map((c) => (
              <option key={c} value={c}>
                {names[c] ?? c}
              </option>
            ))}
          </select>
        </label>
      ) : null}
      <div className="grid gap-3 sm:grid-cols-2">
        <Field
          label="Unit"
          value={f.label}
          onChange={set('label')}
          placeholder="Unit 4"
          error={fieldErrors.label}
          required
        />
        <Field
          label="Building or complex (optional)"
          value={f.building}
          onChange={set('building')}
          placeholder="Sunset Court"
        />
      </div>
      <Field label="Address (optional)" value={f.address} onChange={set('address')} />
      <div className="grid gap-3 sm:grid-cols-3">
        <Field label="Owner" value={f.owner_name} onChange={set('owner_name')} />
        <Field
          label="Owner’s cell"
          value={f.owner_phone}
          onChange={set('owner_phone')}
          inputMode="tel"
          error={fieldErrors.phone}
        />
        <Field
          label="Owner’s email"
          type="email"
          value={f.owner_email}
          onChange={set('owner_email')}
          error={fieldErrors.owner_email}
        />
      </div>
      <Field
        label="You may approve repairs up to (R)"
        value={f.limit}
        onChange={set('limit')}
        inputMode="decimal"
        hint="Quotes above this go to the owner to approve with one tap."
      />
      <FormMessage message={message} />
      <div className="flex gap-2">
        <Button type="submit" loading={busy}>
          {unit ? 'Save' : 'Add the unit'}
        </Button>
        <Button type="button" variant="ghost" onClick={onClose}>
          Cancel
        </Button>
      </div>
    </form>
  );
}

import { useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { useSubmit } from '../../lib/forms';
import { usePaySettings, type PaySettings } from '../../lib/payroll';
import { sendJson } from '../../lib/quotes';
import { FormMessage } from '../auth/AuthLayout';

const field = 'min-h-10 rounded-md border border-border bg-surface px-2 text-sm';

/** Pay day, SARS references and SDL (Sprint 37A). */
export function PaySettingsView({ companyId }: { companyId: string }) {
  const settings = usePaySettings(companyId);
  if (!settings.data) return <p className="text-sm text-text-muted">Opening…</p>;
  return <SettingsForm key={companyId} companyId={companyId} initial={settings.data} />;
}

function SettingsForm({ companyId, initial }: { companyId: string; initial: PaySettings }) {
  const queryClient = useQueryClient();
  const form = useSubmit();
  const [s, setS] = useState(initial);
  const [saved, setSaved] = useState(false);

  async function save(e: React.FormEvent) {
    e.preventDefault();
    setSaved(false);
    const r = await form.run(() =>
      sendJson('PUT', 'payroll/settings', { company_id: companyId, ...s }),
    );
    if (r === undefined) return;
    setSaved(true);
    void queryClient.invalidateQueries({ queryKey: ['pay-settings', companyId] });
  }

  return (
    <form
      onSubmit={(e) => void save(e)}
      className="max-w-2xl rounded-lg border border-border bg-surface p-4"
    >
      <label className="flex max-w-xs flex-col gap-1 text-sm">
        <span className="font-semibold">Pay day</span>
        <select
          value={s.pay_day}
          onChange={(e) => setS({ ...s, pay_day: Number(e.target.value) })}
          className={field}
        >
          {Array.from({ length: 31 }, (_, i) => i + 1).map((d) => (
            <option key={d} value={d}>
              The {d}
              {d === 1 || d === 21 || d === 31
                ? 'st'
                : d === 2 || d === 22
                  ? 'nd'
                  : d === 3 || d === 23
                    ? 'rd'
                    : 'th'}{' '}
              of the month
            </option>
          ))}
        </select>
        <span className="text-xs text-text-muted">
          If it falls on a weekend or public holiday, pay the working day before.
        </span>
      </label>
      <fieldset className="mt-4 grid gap-3 sm:grid-cols-3">
        <legend className="mb-1 text-sm font-semibold">Your SARS references</legend>
        {(
          [
            ['paye_reference', 'PAYE', '7xxxxxxxxx'],
            ['uif_reference', 'UIF', 'Uxxxxxxxxx'],
            ['sdl_reference', 'SDL', 'Lxxxxxxxxx'],
          ] as const
        ).map(([k, label, hint]) => (
          <label key={k} className="flex flex-col gap-1 text-sm">
            <span className="text-xs text-text-muted">{label} reference</span>
            <input
              value={s[k] ?? ''}
              onChange={(e) => setS({ ...s, [k]: e.target.value || null })}
              placeholder={hint}
              className={field}
            />
          </label>
        ))}
      </fieldset>
      <fieldset className="mt-4 grid gap-3 sm:grid-cols-2">
        <legend className="mb-1 text-sm font-semibold">
          For the EMP501{' '}
          <span className="font-normal text-text-muted">(SARS asks for these once a year)</span>
        </legend>
        {(
          [
            ['contact_name', 'Contact person (first name and surname)', 100, 'text'],
            ['contact_phone', 'Contact phone', 15, 'tel'],
            ['contact_email', 'Contact email', 70, 'email'],
            ['sic7', 'SIC7 code (5 digits, on your SARS registration)', 5, 'text'],
            ['street', 'Business street address', 26, 'text'],
            ['suburb', 'Suburb', 33, 'text'],
            ['city', 'City or town', 21, 'text'],
            ['postal_code', 'Postal code', 4, 'text'],
          ] as const
        ).map(([k, label, max, type]) => (
          <label key={k} className="flex flex-col gap-1 text-sm">
            <span className="text-xs text-text-muted">{label}</span>
            <input
              type={type}
              value={s[k] ?? ''}
              maxLength={max}
              onChange={(e) => setS({ ...s, [k]: e.target.value || null })}
              className={field}
            />
          </label>
        ))}
      </fieldset>
      <fieldset className="mt-4 text-sm">
        <legend className="mb-1 font-semibold">Skills development levy (SDL)</legend>
        {(
          [
            ['auto', 'Work it out: pay it once the payroll is over R500 000 a year'],
            ['yes', 'Always pay it'],
            ['no', 'Don’t pay it (exempt, e.g. a public benefit organisation)'],
          ] as const
        ).map(([v, label]) => (
          <label key={v} className="flex min-h-9 items-center gap-2">
            <input
              type="radio"
              name="sdl"
              checked={s.sdl === v}
              onChange={() => setS({ ...s, sdl: v })}
            />{' '}
            {label}
          </label>
        ))}
      </fieldset>
      <label className="mt-4 flex min-h-10 items-center gap-2 text-sm">
        <input
          type="checkbox"
          checked={Boolean(s.needs_approval)}
          onChange={(e) => setS({ ...s, needs_approval: e.target.checked })}
        />
        <span>
          <span className="font-semibold">Pay runs need approval before they’re final</span>
          <span className="block text-xs text-text-muted">
            Someone else approves under your approval rules (Settings, Approvals).
          </span>
        </span>
      </label>
      <div className="mt-4 flex items-center gap-3">
        <button
          type="submit"
          disabled={form.busy}
          className="min-h-10 rounded-md bg-brand px-4 text-sm font-semibold text-white"
        >
          Save
        </button>
        {saved ? (
          <span role="status" className="text-sm text-emerald-800">
            Saved.
          </span>
        ) : null}
      </div>
      <FormMessage message={form.message} />
    </form>
  );
}

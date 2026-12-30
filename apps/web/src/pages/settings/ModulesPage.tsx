import { createElement, useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { Blocks, ChevronDown, Eye, Link2, Lock, ShieldCheck } from 'lucide-react';
import { Button } from '../../components/ui';
import { useMe } from '../../lib/api';
import { useSubmit } from '../../lib/forms';
import {
  moduleIcon,
  useCompanyModules,
  type CompanyModule,
  type ModuleSetting,
} from '../../lib/modules';
import { can, memberCompanies } from '../../lib/permissions';
import { sendJson } from '../../lib/quotes';
import { FormMessage } from '../auth/AuthLayout';
import { confirmAction } from '../../lib/confirm';

/**
 * Settings → Modules (Sprint 26C, ADR-0065): what each module does, what it
 * keeps and can see, switching optional ones on or off per company (data is
 * kept), and settings forms drawn from what each module declares.
 */
export function ModulesPage() {
  const me = useMe();
  const companies = memberCompanies(me.data);
  const [picked, setPicked] = useState<string>();
  const companyId = picked ?? companies[0]?.id;
  const list = useCompanyModules(companyId);
  const canChange = Boolean(companyId) && can(me.data, 'organisation.company.manage', companyId);
  const optional = (list.data ?? []).filter((m) => m.can_switch_off);
  const core = (list.data ?? []).filter((m) => !m.can_switch_off);
  return (
    <div className="flex max-w-5xl flex-col gap-5">
      <header className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="flex items-center gap-2 text-2xl font-bold">
            <Blocks aria-hidden className="h-6 w-6 text-brand" /> Modules
          </h1>
          <p className="text-sm text-text-muted">
            Switch on what this company uses. Switching off hides it for everyone here; nothing is
            deleted.
          </p>
        </div>
        {companies.length > 1 ? (
          <select
            aria-label="Company"
            value={companyId}
            onChange={(e) => setPicked(e.target.value)}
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
      {companyId ? (
        <>
          <section aria-label="You choose" className="flex flex-col gap-2">
            <h2 className="text-sm font-semibold uppercase tracking-wide text-text-muted">
              You choose
            </h2>
            <ul className="grid items-start gap-3 md:grid-cols-2">
              {optional.map((m) => (
                <ModuleCard key={m.key} m={m} companyId={companyId} canChange={canChange} />
              ))}
            </ul>
          </section>
          <section aria-label="Always on" className="flex flex-col gap-2">
            <h2 className="text-sm font-semibold uppercase tracking-wide text-text-muted">
              Always on
            </h2>
            <p className="text-sm text-text-muted">Everything else is built on these.</p>
            <ul className="grid items-start gap-3 md:grid-cols-2">
              {core.map((m) => (
                <ModuleCard key={m.key} m={m} companyId={companyId} canChange={false} />
              ))}
            </ul>
          </section>
        </>
      ) : null}
    </div>
  );
}

function ModuleCard({
  m,
  companyId,
  canChange,
}: {
  m: CompanyModule;
  companyId: string;
  canChange: boolean;
}) {
  const queryClient = useQueryClient();
  const act = useSubmit();
  const [open, setOpen] = useState(false);
  const [note, setNote] = useState<string | null>(null);
  async function tryIt() {
    const r = await act.run(() =>
      sendJson<{ data: { until: string } }>(
        'POST',
        `companies/${companyId}/modules/${m.key}/trial`,
      ),
    );
    if (r) {
      setNote(
        `${m.name} is yours to try until ${new Date(`${r.data.until}T12:00:00`).toLocaleDateString('en-ZA', { day: 'numeric', month: 'long' })}. Nothing is charged.`,
      );
      void queryClient.invalidateQueries({ queryKey: ['company-modules', companyId] });
      void queryClient.invalidateQueries({ queryKey: ['me'] });
    }
  }
  async function flip() {
    if (
      m.on &&
      !(await confirmAction(
        `Switch off ${m.name} for this company? Nobody here will see it, and its information is kept for when you switch it back on.`,
      ))
    )
      return;
    const r = await act.run(() =>
      sendJson<{ data: { also_on: string[] } }>('PUT', `companies/${companyId}/modules/${m.key}`, {
        on: !m.on,
      }),
    );
    if (r) {
      setNote(
        r.data.also_on.length
          ? `${r.data.also_on.join(' and ')} switched on too: ${m.name} needs it.`
          : null,
      );
      void queryClient.invalidateQueries({ queryKey: ['company-modules', companyId] });
      void queryClient.invalidateQueries({ queryKey: ['me'] });
    }
  }
  return (
    <li
      className={`flex flex-col gap-3 rounded-xl border bg-surface p-4 shadow-sm ${m.on ? 'border-border' : 'border-dashed border-border opacity-80'}`}
    >
      <div className="flex items-start gap-3">
        <span
          className={`grid h-10 w-10 shrink-0 place-items-center rounded-lg ${m.on ? 'bg-brand/10 text-brand' : 'bg-background text-text-muted'}`}
        >
          {createElement(moduleIcon(m.icon), { 'aria-hidden': true, className: 'h-5 w-5' })}
        </span>
        <div className="min-w-0 flex-1">
          <h3 className="font-semibold">{m.name}</h3>
          <p className="text-sm text-text-muted">{m.summary}</p>
          {m.needs.length ? (
            <p className="mt-1 flex items-center gap-1 text-xs text-text-muted">
              <Link2 aria-hidden className="h-3.5 w-3.5" /> Needs{' '}
              {m.needs.map((n) => n.name).join(' and ')}
            </p>
          ) : null}
        </div>
        {m.locked ? (
          <div className="flex shrink-0 flex-col items-end gap-1">
            <span className="inline-flex items-center gap-1 rounded-full bg-amber-100 px-2 py-1 text-xs font-semibold text-amber-900">
              <Lock aria-hidden className="h-3 w-3" />{' '}
              {m.locked.package ? `In ${m.locked.package}` : 'Not in your package'}
            </span>
            {m.locked.can_try && canChange ? (
              <button
                type="button"
                disabled={act.busy}
                onClick={() => void tryIt()}
                className="text-sm font-semibold text-brand"
              >
                Try free for {m.locked.trial_days} days
              </button>
            ) : m.locked.package ? (
              <span className="text-xs text-text-muted">
                Ask us to move you to {m.locked.package}
              </span>
            ) : null}
          </div>
        ) : m.can_switch_off ? (
          <button
            type="button"
            role="switch"
            aria-checked={m.on}
            aria-label={`${m.name} ${m.on ? 'on' : 'off'}`}
            disabled={!canChange || act.busy}
            onClick={() => void flip()}
            className={`relative h-7 w-12 shrink-0 rounded-full transition disabled:cursor-not-allowed disabled:opacity-50 ${m.on ? 'bg-brand' : 'bg-slate-300'}`}
          >
            <span
              className={`absolute top-0.5 h-6 w-6 rounded-full bg-white shadow transition-all ${m.on ? 'left-[1.375rem]' : 'left-0.5'}`}
            />
          </button>
        ) : (
          <span className="inline-flex items-center gap-1 rounded-full bg-background px-2 py-1 text-xs text-text-muted">
            <Lock aria-hidden className="h-3 w-3" /> On
          </span>
        )}
      </div>
      <FormMessage message={act.message} />
      {note ? (
        <p role="status" className="text-sm font-medium text-success">
          {note}
        </p>
      ) : null}
      <button
        type="button"
        aria-expanded={open}
        onClick={() => setOpen(!open)}
        className="inline-flex items-center gap-1 self-start text-sm font-semibold text-brand"
      >
        What it keeps and can do{' '}
        <ChevronDown aria-hidden className={`h-4 w-4 transition ${open ? 'rotate-180' : ''}`} />
      </button>
      {open ? <Details m={m} /> : null}
      {m.on && m.settings.length ? (
        <SettingsForm m={m} companyId={companyId} canChange={canChange} />
      ) : null}
    </li>
  );
}

function Details({ m }: { m: CompanyModule }) {
  return (
    <div className="grid gap-3 rounded-lg bg-background p-3 text-sm sm:grid-cols-2">
      {m.stores.length ? (
        <div>
          <h4 className="mb-1 flex items-center gap-1 font-semibold">
            <ShieldCheck aria-hidden className="h-4 w-4" /> Keeps
          </h4>
          <ul className="flex flex-col gap-0.5">
            {m.stores.map((s) => (
              <li key={s.what}>
                {s.what}
                {s.personal ? (
                  <span className="ml-1 rounded bg-amber-100 px-1 text-xs text-amber-900">
                    personal
                  </span>
                ) : null}
              </li>
            ))}
          </ul>
        </div>
      ) : null}
      {m.uses.length ? (
        <div>
          <h4 className="mb-1 flex items-center gap-1 font-semibold">
            <Eye aria-hidden className="h-4 w-4" /> Looks at
          </h4>
          <p>{m.uses.join(', ')}</p>
        </div>
      ) : null}
      {m.can_do.length ? (
        <div className="sm:col-span-2">
          <h4 className="mb-1 font-semibold">Who can do what (set in Roles)</h4>
          <ul className="flex flex-wrap gap-1.5">
            {m.can_do.map((c) => (
              <li
                key={c.label}
                className="rounded-full border border-border bg-surface px-2 py-0.5 text-xs"
              >
                {c.label}
              </li>
            ))}
          </ul>
        </div>
      ) : null}
      {m.needed_by.length ? (
        <p className="text-xs text-text-muted sm:col-span-2">
          {m.needed_by.join(' and ')} need this.
        </p>
      ) : null}
    </div>
  );
}

/** The form for a module's settings, drawn from what the module declares. */
function SettingsForm({
  m,
  companyId,
  canChange,
}: {
  m: CompanyModule;
  companyId: string;
  canChange: boolean;
}) {
  const queryClient = useQueryClient();
  const act = useSubmit();
  const [values, setValues] = useState(m.values);
  const [saved, setSaved] = useState(false);
  const changed = JSON.stringify(values) !== JSON.stringify(m.values);
  async function save() {
    setSaved(false);
    if (
      await act.run(() =>
        sendJson('PUT', `companies/${companyId}/modules/${m.key}/settings`, { values }),
      )
    ) {
      setSaved(true);
      void queryClient.invalidateQueries({ queryKey: ['company-modules', companyId] });
    }
  }
  return (
    <form
      aria-label={`${m.name} settings`}
      onSubmit={(e) => {
        e.preventDefault();
        void save();
      }}
      className="flex flex-col gap-3 border-t border-border pt-3"
    >
      {m.settings.map((f) => (
        <Field
          key={f.key}
          f={f}
          value={values[f.key] ?? null}
          disabled={!canChange}
          error={act.fieldErrors[`values.${f.key}`]}
          onChange={(v) => setValues({ ...values, [f.key]: v })}
        />
      ))}
      <FormMessage
        message={act.message && !Object.keys(act.fieldErrors).length ? act.message : undefined}
      />
      {canChange ? (
        <div className="flex items-center gap-3">
          <Button type="submit" variant="secondary" disabled={!changed} loading={act.busy}>
            Save
          </Button>
          {saved && !changed ? (
            <span role="status" className="text-sm text-success">
              Saved
            </span>
          ) : null}
        </div>
      ) : null}
    </form>
  );
}

function Field({
  f,
  value,
  disabled,
  error,
  onChange,
}: {
  f: ModuleSetting;
  value: boolean | number | string | null;
  disabled: boolean;
  error?: string;
  onChange: (v: boolean | number | string | null) => void;
}) {
  const input = 'min-h-11 rounded-md border border-border bg-background px-3 text-sm';
  const help = f.help ? (
    <span className="text-xs font-normal text-text-muted">{f.help}</span>
  ) : null;
  const err = error ? (
    <span role="alert" className="text-xs font-semibold text-danger">
      {error}
    </span>
  ) : null;
  if (f.type === 'boolean') {
    return (
      <label className="flex items-start gap-2 text-sm font-medium">
        <input
          type="checkbox"
          checked={value === true}
          disabled={disabled}
          onChange={(e) => onChange(e.target.checked)}
          className="mt-0.5 h-5 w-5"
        />
        <span className="flex flex-col">
          {f.label}
          {help}
          {err}
        </span>
      </label>
    );
  }
  return (
    <label className="flex flex-col gap-1 text-sm font-medium">
      {f.label}
      {f.type === 'choice' ? (
        <select
          value={String(value ?? '')}
          disabled={disabled}
          onChange={(e) => onChange(e.target.value)}
          className={input}
        >
          {f.options.map((o) => (
            <option key={o.value} value={o.value}>
              {o.label}
            </option>
          ))}
        </select>
      ) : f.type === 'number' ? (
        <input
          type="number"
          inputMode="numeric"
          min={f.min ?? undefined}
          max={f.max ?? undefined}
          value={value === null ? '' : String(value)}
          disabled={disabled}
          onChange={(e) => onChange(e.target.value === '' ? null : Number(e.target.value))}
          className={`${input} w-32`}
        />
      ) : (
        <input
          value={String(value ?? '')}
          maxLength={f.max ?? 500}
          disabled={disabled}
          onChange={(e) => onChange(e.target.value)}
          className={input}
        />
      )}
      {help}
      {err}
    </label>
  );
}

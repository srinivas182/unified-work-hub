import { useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { BadgeCheck, CalendarX, Palmtree, Plus, Sun, Trash2 } from 'lucide-react';
import { Button } from '../../components/ui';
import { useMe } from '../../lib/api';
import { useSubmit } from '../../lib/forms';
import {
  dayLabel,
  useLeaveSettings,
  weekdays,
  type LeaveSettings,
  type LeaveType,
} from '../../lib/leave';
import { companiesWhere, memberCompanies } from '../../lib/permissions';
import { sendJson } from '../../lib/quotes';
import { FormMessage } from '../auth/AuthLayout';
import { confirmAction } from '../../lib/confirm';

/** Settings → Leave (Sprint 26A): the working week, leave types (BCEA built in), company days off, public holidays. */
export function LeaveSettingsPage() {
  const me = useMe();
  const ids = companiesWhere(me.data, 'leave.settings.manage');
  const companies = memberCompanies(me.data).filter((c) => ids.includes(c.id));
  const [companyId, setCompanyId] = useState<string>();
  const company = companyId ?? companies[0]?.id;
  const settings = useLeaveSettings(company);
  const s = settings.data;
  return (
    <div className="flex max-w-4xl flex-col gap-4">
      <header className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="flex items-center gap-2 text-2xl font-bold">
            <Palmtree aria-hidden className="h-6 w-6 text-brand" /> Leave
          </h1>
          <p className="text-sm text-text-muted">
            Set up as South African law requires. You can be more generous, never less.
          </p>
        </div>
        {companies.length > 1 ? (
          <select
            aria-label="Company"
            value={company}
            onChange={(e) => setCompanyId(e.target.value)}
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
      {!company ? (
        <p className="text-sm text-text-muted">Only HR, admins and owners set up leave.</p>
      ) : null}
      {s ? (
        <>
          <WorkWeek s={s} />
          <MaxAway key={String(s.max_away)} s={s} />
          <Types s={s} />
          <ClosedDays s={s} />
          <PublicHolidays s={s} />
        </>
      ) : null}
    </div>
  );
}

function useSave(companyId: string) {
  const queryClient = useQueryClient();
  const act = useSubmit();
  async function run(method: 'POST' | 'PUT' | 'DELETE', path: string, body?: unknown) {
    const r = await act.run(() => sendJson<{ data: unknown }>(method, path, body));
    if (r) {
      await queryClient.invalidateQueries({ queryKey: ['leave-settings', companyId] });
      void queryClient.invalidateQueries({ queryKey: ['leave-me'] });
      void queryClient.invalidateQueries({ queryKey: ['leave-team'] });
    }
    return Boolean(r);
  }
  return { ...act, save: run };
}

function WorkWeek({ s }: { s: LeaveSettings }) {
  const act = useSave(s.company_id);
  const toggle = (n: number) => {
    const next = s.work_days.includes(n)
      ? s.work_days.filter((d) => d !== n)
      : [...s.work_days, n].sort();
    void act.save('PUT', 'leave/settings/work-days', { company_id: s.company_id, work_days: next });
  };
  return (
    <section
      aria-label="Working week"
      className="flex flex-col gap-2 rounded-xl border border-border bg-surface p-4 shadow-sm"
    >
      <h2 className="font-semibold">Working week</h2>
      <p className="text-sm text-text-muted">
        Leave counts these days. Set different days for one person on the Leave page.
      </p>
      <div className="flex flex-wrap gap-1.5">
        {weekdays.map((d) => (
          <button
            key={d.n}
            type="button"
            aria-pressed={s.work_days.includes(d.n)}
            aria-label={d.long}
            onClick={() => toggle(d.n)}
            className={`min-h-11 min-w-14 rounded-md border px-3 text-sm font-semibold ${s.work_days.includes(d.n) ? 'border-brand bg-brand text-white' : 'border-border bg-background'}`}
          >
            {d.short}
          </button>
        ))}
      </div>
      <p className="text-xs text-text-muted">
        {s.work_days.length}-day week: {s.work_days.length * 3} days’ annual leave and{' '}
        {s.work_days.length * 6} days’ sick leave every 3 years.
      </p>
      <FormMessage message={act.message ?? Object.values(act.fieldErrors)[0]} />
    </section>
  );
}

/** Most people in one team away at once. Managers see a warning before approving more. */
function MaxAway({ s }: { s: LeaveSettings }) {
  const act = useSave(s.company_id);
  const [value, setValue] = useState(s.max_away ? String(s.max_away) : '');
  const save = () => {
    const n = value.trim() === '' ? null : Number(value);
    if (n === s.max_away) return;
    void act.save('PUT', 'leave/settings/max-away', { company_id: s.company_id, max_away: n });
  };
  return (
    <section
      aria-label="How many can be away at once"
      className="flex flex-col gap-2 rounded-xl border border-border bg-surface p-4 shadow-sm"
    >
      <h2 className="font-semibold">How many can be away at once</h2>
      <p className="text-sm text-text-muted">
        Managers get a warning before approving leave that goes over this. Leave it empty for no
        limit.
      </p>
      <label className="flex items-center gap-2 text-sm font-medium">
        <input
          type="number"
          min={1}
          max={500}
          inputMode="numeric"
          aria-label="Most people away at once"
          value={value}
          onChange={(e) => setValue(e.target.value)}
          onBlur={save}
          placeholder="No limit"
          className="min-h-11 w-28 rounded-md border border-border bg-background px-3"
        />
        people in a team
      </label>
      <FormMessage message={act.message ?? Object.values(act.fieldErrors)[0]} />
    </section>
  );
}

function Types({ s }: { s: LeaveSettings }) {
  const [editing, setEditing] = useState<string | 'new' | null>(null);
  return (
    <section
      aria-label="Kinds of leave"
      className="flex flex-col gap-3 rounded-xl border border-border bg-surface p-4 shadow-sm"
    >
      <div className="flex items-center justify-between gap-2">
        <h2 className="font-semibold">Kinds of leave</h2>
        <Button type="button" variant="secondary" onClick={() => setEditing('new')}>
          <Plus aria-hidden className="h-4 w-4" /> Add a kind
        </Button>
      </div>
      {editing === 'new' ? (
        <TypeForm companyId={s.company_id} onDone={() => setEditing(null)} />
      ) : null}
      <ul className="flex flex-col gap-2">
        {s.types.map((t) => (
          <li
            key={t.id}
            className={`rounded-lg border border-border p-3 ${t.active ? '' : 'opacity-60'}`}
          >
            <div className="flex flex-wrap items-start gap-3">
              <span
                className="mt-1 h-3 w-3 shrink-0 rounded-full"
                style={{ background: t.color }}
              />
              <div className="min-w-0 flex-1">
                <p className="flex flex-wrap items-center gap-2 font-semibold">
                  {t.name}
                  {t.legal ? (
                    <span className="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-medium text-emerald-800">
                      <BadgeCheck aria-hidden className="h-3.5 w-3.5" /> BCEA
                    </span>
                  ) : null}
                  {!t.active ? (
                    <span className="text-xs font-normal text-text-muted">Switched off</span>
                  ) : null}
                </p>
                <p className="text-sm text-text-muted">{t.rule}</p>
              </div>
              <button
                type="button"
                onClick={() => setEditing(editing === t.id ? null : t.id)}
                className="text-sm font-semibold text-brand underline"
              >
                Change
              </button>
            </div>
            {editing === t.id ? (
              <TypeForm companyId={s.company_id} type={t} onDone={() => setEditing(null)} />
            ) : null}
          </li>
        ))}
      </ul>
    </section>
  );
}

function TypeForm({
  companyId,
  type,
  onDone,
}: {
  companyId: string;
  type?: LeaveType;
  onDone: () => void;
}) {
  const act = useSave(companyId);
  const [name, setName] = useState(type?.name ?? '');
  const [amount, setAmount] = useState(String(type?.weeks_per_cycle ?? type?.days_per_cycle ?? ''));
  const [paid, setPaid] = useState(type?.paid ?? true);
  const [active, setActive] = useState(type?.active ?? true);
  const [carry, setCarry] = useState(type?.carry_over ?? false);
  const byWeeks = type?.kind === 'annual' || type?.kind === 'sick';
  const hasAmount = !type || !['parental', 'unpaid'].includes(type.kind);
  async function save() {
    const body: Record<string, unknown> = { name, paid, active };
    if (hasAmount && amount.trim())
      body[byWeeks ? 'weeks_per_cycle' : 'days_per_cycle'] = Number(amount);
    if (type?.kind === 'annual' || !type) body.carry_over = carry;
    const ok = type
      ? await act.save('PUT', `leave/types/${type.id}`, body)
      : await act.save('POST', 'leave/types', { ...body, company_id: companyId });
    if (ok) onDone();
  }
  const input = 'min-h-10 rounded-md border border-border bg-background px-2 text-sm';
  return (
    <div className="mt-3 flex flex-col gap-3 rounded-lg bg-background p-3 text-sm">
      <div className="flex flex-wrap gap-3">
        <label className="flex flex-col gap-1 font-medium">
          Name
          <input
            value={name}
            onChange={(e) => setName(e.target.value)}
            placeholder="e.g. Study leave"
            className={input}
          />
        </label>
        {hasAmount ? (
          <label className="flex flex-col gap-1 font-medium">
            {byWeeks
              ? type?.kind === 'sick'
                ? 'Weeks every 3 years'
                : 'Weeks a year'
              : 'Days a year'}
            <input
              value={amount}
              onChange={(e) => setAmount(e.target.value)}
              inputMode="decimal"
              className={`${input} w-28`}
            />
          </label>
        ) : null}
      </div>
      <div className="flex flex-wrap gap-4">
        <label className="inline-flex items-center gap-2">
          <input
            type="checkbox"
            checked={paid}
            onChange={(e) => setPaid(e.target.checked)}
            className="h-5 w-5"
          />{' '}
          Paid by the company
        </label>
        {type?.kind === 'annual' || !type ? (
          <label className="inline-flex items-center gap-2">
            <input
              type="checkbox"
              checked={carry}
              onChange={(e) => setCarry(e.target.checked)}
              className="h-5 w-5"
            />{' '}
            What’s left carries over
          </label>
        ) : null}
        {type ? (
          <label className="inline-flex items-center gap-2">
            <input
              type="checkbox"
              checked={active}
              onChange={(e) => setActive(e.target.checked)}
              className="h-5 w-5"
            />{' '}
            In use
          </label>
        ) : null}
      </div>
      <FormMessage message={act.message ?? Object.values(act.fieldErrors)[0]} />
      <div className="flex gap-2">
        <Button type="button" onClick={() => void save()} loading={act.busy}>
          Save
        </Button>
        <Button type="button" variant="ghost" onClick={onDone}>
          Cancel
        </Button>
      </div>
    </div>
  );
}

function ClosedDays({ s }: { s: LeaveSettings }) {
  const act = useSave(s.company_id);
  const [date, setDate] = useState('');
  const [name, setName] = useState('');
  async function add() {
    if (await act.save('POST', 'leave/closed-days', { company_id: s.company_id, date, name })) {
      setDate('');
      setName('');
    }
  }
  const input = 'min-h-10 rounded-md border border-border bg-background px-2 text-sm';
  return (
    <section
      aria-label="Company days off"
      className="flex flex-col gap-2 rounded-xl border border-border bg-surface p-4 shadow-sm"
    >
      <h2 className="flex items-center gap-2 font-semibold">
        <CalendarX aria-hidden className="h-5 w-5 text-brand" /> Company days off
      </h2>
      <p className="text-sm text-text-muted">
        Days the whole company is closed (e.g. between Christmas and New Year). Nobody’s leave
        counts them.
      </p>
      <ul className="flex flex-col gap-1 text-sm">
        {s.closed_days.map((c) => (
          <li
            key={c.id}
            className="flex items-center justify-between gap-2 rounded-md bg-background px-3 py-1.5"
          >
            <span>
              {dayLabel(c.date)}: {c.name}
            </span>
            <button
              type="button"
              aria-label={`Remove ${c.name}`}
              onClick={() =>
                void confirmAction(`Remove the day off “${c.name}”?`).then(
                  (ok) => ok && act.save('DELETE', `leave/closed-days/${c.id}`),
                )
              }
              className="text-text-muted"
            >
              <Trash2 aria-hidden className="h-4 w-4" />
            </button>
          </li>
        ))}
      </ul>
      <div className="flex flex-wrap gap-2">
        <input
          type="date"
          aria-label="Date"
          value={date}
          onChange={(e) => setDate(e.target.value)}
          className={input}
        />
        <input
          aria-label="What it is"
          placeholder="e.g. Office closed"
          value={name}
          onChange={(e) => setName(e.target.value)}
          className={`${input} flex-1`}
        />
        <Button
          type="button"
          variant="secondary"
          onClick={() => void add()}
          disabled={!date || name.trim().length < 2}
          loading={act.busy}
        >
          Add
        </Button>
      </div>
      <FormMessage message={act.message ?? Object.values(act.fieldErrors)[0]} />
    </section>
  );
}

function PublicHolidays({ s }: { s: LeaveSettings }) {
  const [today] = useState(() => new Date().toISOString().slice(0, 10));
  const year = Number(today.slice(0, 4));
  const shown = s.holidays.filter((h) => h.date >= today).slice(0, 14);
  return (
    <section
      aria-label="Public holidays"
      className="flex flex-col gap-2 rounded-xl border border-border bg-surface p-4 shadow-sm"
    >
      <h2 className="flex items-center gap-2 font-semibold">
        <Sun aria-hidden className="h-5 w-5 text-amber-500" /> Public holidays
      </h2>
      <p className="text-sm text-text-muted">
        Kept up to date for you, including a Sunday holiday moving to the Monday ({year}–{year + 1}
        ).
      </p>
      <ul className="grid gap-1 text-sm sm:grid-cols-2">
        {shown.map((h) => (
          <li
            key={h.date}
            className="flex justify-between gap-2 rounded-md bg-background px-3 py-1.5"
          >
            <span>{h.name}</span>
            <span className="text-text-muted">{dayLabel(h.date)}</span>
          </li>
        ))}
      </ul>
    </section>
  );
}

import { useState, type FormEvent } from 'react';
import { ModuleKpis } from '../../components/ModuleKpis';
import { Link, useNavigate } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import { HandCoins, Paperclip, Plus } from 'lucide-react';
import { Button, EmptyState, Field } from '../../components/ui';
import { useMe } from '../../lib/api';
import { rand } from '../../lib/bookings';
import { useSubmit } from '../../lib/forms';
import { moduleOn } from '../../lib/modules';
import { companiesWhere, memberCompanies } from '../../lib/permissions';
import { sendJson } from '../../lib/quotes';
import { toMinor } from '../../lib/stock';
import {
  claimWhat,
  shortDate,
  statusWords,
  useClaims,
  useExpenseSettings,
  type ClaimRow,
} from '../../lib/expenses';
import { FormMessage } from '../auth/AuthLayout';
import { Dialog } from '../../components/ui/Dialog';
import { ClaimDialog } from './ClaimDialog';

type Tab = 'mine' | 'team' | 'settings';

/** Expense claims (Sprint 43C): mine, the team's to approve and pay, and the company's settings. */
export function ExpensesPage() {
  const me = useMe();
  const navigate = useNavigate();
  const companies = memberCompanies(me.data).filter((c) => moduleOn(me.data, 'expenses', c.id));
  const [companyId, setCompanyId] = useState('');
  const company = companyId || companies[0]?.id || '';
  const seesAll = companiesWhere(me.data, 'expenses.claim.view_all')
    .concat(companiesWhere(me.data, 'expenses.claim.pay'))
    .includes(company);
  const managesSettings = companiesWhere(me.data, 'expenses.settings.manage').includes(company);
  const [tab, setTab] = useState<Tab>('mine');
  const mine = useClaims(company, 'mine');
  const team = useClaims(seesAll ? company : '', 'all');
  const [claiming, setClaiming] = useState(false);
  const [today] = useState(() =>
    new Date().toLocaleDateString('en-CA', { timeZone: 'Africa/Johannesburg' }),
  );
  if (me.data && companies.length === 0)
    return (
      <EmptyState
        icon={HandCoins}
        title="Expenses are off"
        message="An owner can switch them on in Settings → Modules."
      />
    );
  const tabs: { key: Tab; label: string }[] = [
    { key: 'mine', label: 'My claims' },
    ...(seesAll ? [{ key: 'team' as const, label: 'Team' }] : []),
    ...(managesSettings ? [{ key: 'settings' as const, label: 'Settings' }] : []),
  ];

  return (
    <div className="flex flex-col gap-4">
      <header className="flex flex-wrap items-center gap-3">
        <h1 className="flex-1 text-2xl font-semibold">Expenses</h1>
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
        <Button onClick={() => setClaiming(true)}>
          <Plus aria-hidden className="h-4 w-4" /> Claim an expense
        </Button>
      </header>
      {company ? (
        <ModuleKpis module="expenses" companyId={company} title="Trends" tiles={false} />
      ) : null}

      {tabs.length > 1 ? (
        <div
          role="tablist"
          className="flex self-start rounded-full border border-border bg-surface p-0.5"
        >
          {tabs.map((t) => (
            <button
              key={t.key}
              type="button"
              role="tab"
              aria-selected={tab === t.key}
              onClick={() => setTab(t.key)}
              className={`min-h-9 rounded-full px-4 text-sm ${tab === t.key ? 'bg-brand font-semibold text-brand-contrast' : ''}`}
            >
              {t.label}
              {t.key === 'team' && (team.data?.summary.to_pay_count ?? 0) > 0 ? (
                <span className="ml-1.5 rounded-full bg-amber-400 px-1.5 text-xs font-semibold text-black">
                  {team.data?.summary.to_pay_count}
                </span>
              ) : null}
            </button>
          ))}
        </div>
      ) : null}

      {tab === 'mine' ? (
        <>
          {mine.data ? (
            <div className="grid grid-cols-3 gap-2 sm:gap-3">
              <Tile
                label="Waiting for approval"
                value={rand(mine.data.summary.waiting_minor) || 'R 0'}
                note={`${mine.data.summary.waiting_count} claim${mine.data.summary.waiting_count === 1 ? '' : 's'}`}
              />
              <Tile
                label="Approved, to be paid back"
                value={rand(mine.data.summary.to_pay_minor) || 'R 0'}
                note={`${mine.data.summary.to_pay_count} claim${mine.data.summary.to_pay_count === 1 ? '' : 's'}`}
              />
              <Tile
                label="Paid back this month"
                value={rand(mine.data.summary.paid_month_minor) || 'R 0'}
              />
            </div>
          ) : null}
          {mine.data && mine.data.claims.length === 0 ? (
            <section className="flex flex-col items-center gap-3 rounded-lg border border-dashed border-border p-8 text-center">
              <HandCoins aria-hidden className="h-10 w-10 text-brand" />
              <h2 className="text-lg font-semibold">Paid for something for work?</h2>
              <p className="max-w-md text-sm text-text-muted">
                Take a photo of the slip. We read it, fill in the claim, and send it to your
                manager. Kilometres in your own car work too.
              </p>
              <Button onClick={() => setClaiming(true)}>
                <Plus aria-hidden className="h-4 w-4" /> Claim an expense
              </Button>
            </section>
          ) : (
            <ClaimList rows={mine.data?.claims ?? []} />
          )}
        </>
      ) : tab === 'team' ? (
        <TeamTab company={company} today={today} />
      ) : (
        <SettingsTab company={company} />
      )}

      {claiming ? (
        <ClaimDialog
          companyId={company}
          today={today}
          onClose={() => setClaiming(false)}
          onSaved={(c) => {
            setClaiming(false);
            void navigate(`/expenses/${c.id}`);
          }}
        />
      ) : null}
    </div>
  );
}

function ClaimList({
  rows,
  showWho,
  picked,
  onPick,
}: {
  rows: ClaimRow[];
  showWho?: boolean;
  picked?: Set<string>;
  onPick?: (id: string) => void;
}) {
  if (rows.length === 0)
    return (
      <p className="rounded-lg border border-dashed border-border p-6 text-center text-sm text-text-muted">
        Nothing here.
      </p>
    );
  return (
    <ul className="divide-y divide-border rounded-lg border border-border bg-surface">
      {rows.map((c) => (
        <li key={c.id} className="flex items-center gap-2 pl-3">
          {onPick && c.status === 'approved' ? (
            <input
              type="checkbox"
              aria-label={`Pay ${c.claimant.name}: ${claimWhat(c)}`}
              checked={picked?.has(c.id) ?? false}
              onChange={() => onPick(c.id)}
              className="h-5 w-5 accent-brand"
            />
          ) : onPick ? (
            <span className="w-5" />
          ) : null}
          <Link
            to={`/expenses/${c.id}`}
            className="flex min-w-0 flex-1 flex-wrap items-center gap-x-4 gap-y-1 py-3 pr-3 text-sm hover:bg-surface-muted"
          >
            <span className="w-full shrink-0 text-xs text-text-muted tabular-nums sm:w-24 sm:text-sm">
              {shortDate(c.spent_on)}
            </span>
            <span className="min-w-[12rem] flex-1">
              <span className="font-semibold">{claimWhat(c)}</span>
              {c.has_receipt ? (
                <Paperclip
                  aria-label="Slip attached"
                  className="ml-1 inline h-3.5 w-3.5 text-text-muted"
                />
              ) : null}
              <span className="block text-xs text-text-muted">
                {[
                  showWho ? c.claimant.name : null,
                  c.job ? `${c.job.reference}` : null,
                  c.description,
                ]
                  .filter(Boolean)
                  .join(' · ')}
              </span>
            </span>
            <span className="ml-auto text-right font-semibold tabular-nums sm:w-28">
              {rand(c.amount_minor)}
            </span>
            <span
              className={`w-40 rounded-full px-2.5 py-1 text-center text-xs font-semibold ring-1 ${statusWords[c.status].tone}`}
            >
              {statusWords[c.status].label}
            </span>
          </Link>
        </li>
      ))}
    </ul>
  );
}

function TeamTab({ company, today }: { company: string; today: string }) {
  const team = useClaims(company, 'all');
  const [picked, setPicked] = useState<Set<string>>(new Set());
  const [paying, setPaying] = useState(false);
  const [filter, setFilter] = useState<'to_pay' | 'waiting' | 'all'>('to_pay');
  const rows = (team.data?.claims ?? []).filter((c) =>
    filter === 'to_pay'
      ? c.status === 'approved'
      : filter === 'waiting'
        ? c.status === 'submitted'
        : true,
  );
  const chosen = rows.filter((c) => picked.has(c.id));
  const s = team.data?.summary;
  const toggle = (id: string) =>
    setPicked((p) => {
      const n = new Set(p);
      if (n.has(id)) n.delete(id);
      else n.add(id);
      return n;
    });

  return (
    <>
      {s ? (
        <div className="grid grid-cols-3 gap-2 sm:gap-3">
          <Tile
            label="To pay back"
            value={rand(s.to_pay_minor) || 'R 0'}
            note={`${s.to_pay_count} approved`}
            warn={s.to_pay_count > 0}
          />
          <Tile
            label="Waiting for approval"
            value={rand(s.waiting_minor) || 'R 0'}
            note={`${s.waiting_count} claim${s.waiting_count === 1 ? '' : 's'}`}
          />
          <Tile label="Paid back this month" value={rand(s.paid_month_minor) || 'R 0'} />
        </div>
      ) : null}
      <div className="flex flex-wrap items-center gap-2">
        {(
          [
            ['to_pay', 'To pay back'],
            ['waiting', 'Waiting for approval'],
            ['all', 'All'],
          ] as const
        ).map(([k, label]) => (
          <button
            key={k}
            type="button"
            aria-pressed={filter === k}
            onClick={() => setFilter(k)}
            className={`min-h-9 rounded-full border px-3 text-sm ${filter === k ? 'border-brand bg-brand font-semibold text-brand-contrast' : 'border-border bg-surface'}`}
          >
            {label}
          </button>
        ))}
        <span className="flex-1" />
        {team.data?.can_pay && filter === 'to_pay' && rows.length > 0 ? (
          <>
            <Button
              variant="secondary"
              onClick={() =>
                setPicked(
                  chosen.length === rows.length ? new Set() : new Set(rows.map((c) => c.id)),
                )
              }
            >
              {chosen.length === rows.length ? 'Clear' : 'Choose all'}
            </Button>
            <Button disabled={chosen.length === 0} onClick={() => setPaying(true)}>
              <HandCoins aria-hidden className="h-4 w-4" /> Mark paid
              {chosen.length > 0
                ? ` (${rand(chosen.reduce((t, c) => t + c.amount_minor, 0))})`
                : ''}
            </Button>
          </>
        ) : null}
      </div>
      <ClaimList
        rows={rows}
        showWho
        picked={picked}
        onPick={team.data?.can_pay ? toggle : undefined}
      />
      {paying ? (
        <PayDialog
          company={company}
          today={today}
          claims={chosen}
          onClose={() => setPaying(false)}
          onDone={() => {
            setPaying(false);
            setPicked(new Set());
          }}
        />
      ) : null}
    </>
  );
}

function PayDialog({
  company,
  today,
  claims,
  onClose,
  onDone,
}: {
  company: string;
  today: string;
  claims: ClaimRow[];
  onClose: () => void;
  onDone: () => void;
}) {
  const submit = useSubmit();
  const queryClient = useQueryClient();
  const people = new Map<string, number>();
  for (const c of claims)
    people.set(c.claimant.name, (people.get(c.claimant.name) ?? 0) + c.amount_minor);

  async function pay(ev: FormEvent<HTMLFormElement>) {
    ev.preventDefault();
    const f = new FormData(ev.currentTarget);
    const r = await submit.run(() =>
      sendJson('POST', 'expenses/pay', {
        company_id: company,
        ids: claims.map((c) => c.id),
        paid_on: String(f.get('paid_on')),
        reference: String(f.get('reference') ?? '').trim() || null,
      }),
    );
    if (r) {
      void queryClient.invalidateQueries({ queryKey: ['expenses', company] });
      onDone();
    }
  }

  return (
    <Dialog
      title="Mark as paid back"
      subtitle="Each person is told, and the books are updated."
      onClose={onClose}
    >
      <ul className="divide-y divide-border rounded-md border border-border text-sm">
        {[...people.entries()].map(([name, total]) => (
          <li key={name} className="flex justify-between px-3 py-2">
            <span>{name}</span>
            <span className="font-semibold tabular-nums">{rand(total)}</span>
          </li>
        ))}
      </ul>
      <form onSubmit={pay} className="flex flex-col gap-3">
        <Field
          label="Paid on"
          name="paid_on"
          type="date"
          defaultValue={today}
          max={today}
          error={submit.fieldErrors.paid_on}
        />
        <Field label="Reference (optional)" name="reference" placeholder="EFT 24 Dec" />
        <FormMessage message={submit.message} />
        <div className="flex justify-end gap-2">
          <Button type="button" variant="secondary" onClick={onClose}>
            Cancel
          </Button>
          <Button type="submit" disabled={submit.busy}>
            Mark {claims.length} paid
          </Button>
        </div>
      </form>
    </Dialog>
  );
}

function SettingsTab({ company }: { company: string }) {
  const settings = useExpenseSettings(company);
  const submit = useSubmit();
  const queryClient = useQueryClient();
  const [saved, setSaved] = useState(false);
  const s = settings.data;
  if (!s) return null;
  const sars = rand(s.sars_km_rate_minor);

  async function save(ev: FormEvent<HTMLFormElement>) {
    ev.preventDefault();
    const f = new FormData(ev.currentTarget);
    const r = await submit.run(() =>
      sendJson('PUT', 'expenses/settings', {
        company_id: company,
        km_rate_minor: toMinor(String(f.get('km_rate'))) ?? 0,
        receipt_over_minor: toMinor(String(f.get('receipt_over') || '0')) ?? 0,
      }),
    );
    if (r) {
      setSaved(true);
      void queryClient.invalidateQueries({ queryKey: ['expenses', 'settings', company] });
    }
  }

  return (
    <form
      onSubmit={save}
      className="flex max-w-xl flex-col gap-4 rounded-lg border border-border bg-surface p-4"
    >
      <Field
        label="Rate per kilometre (R)"
        name="km_rate"
        inputMode="decimal"
        defaultValue={(s.km_rate_minor / 100).toFixed(2)}
        hint={`SARS’s rate from 1 March 2026 is ${sars}. Paying more than that makes the extra taxable for the person.`}
        error={submit.fieldErrors.km_rate_minor}
      />
      <Field
        label="Slip needed for amounts over (R)"
        name="receipt_over"
        inputMode="decimal"
        defaultValue={(s.receipt_over_minor / 100).toFixed(2).replace(/\.00$/, '')}
        hint="0 means a slip (or a reason there isn’t one) for every claim."
        error={submit.fieldErrors.receipt_over_minor}
      />
      <p className="text-sm text-text-muted">
        Who approves follows your approval rules for expenses. With no rule, the person’s manager
        decides, then the owner.
      </p>
      <FormMessage
        message={saved ? 'Saved.' : submit.message}
        tone={saved ? 'success' : 'danger'}
      />
      <div>
        <Button type="submit" disabled={submit.busy}>
          Save
        </Button>
      </div>
    </form>
  );
}

function Tile({
  label,
  value,
  note,
  warn,
}: {
  label: string;
  value: string;
  note?: string;
  warn?: boolean;
}) {
  return (
    <div
      className={`flex flex-col gap-1 rounded-lg border p-2.5 sm:p-3 ${warn ? 'border-amber-300 bg-amber-50' : 'border-border bg-surface'}`}
    >
      <span className="text-[11px] leading-tight text-text-muted sm:text-xs">{label}</span>
      <span className="text-base font-semibold tabular-nums sm:text-2xl">{value}</span>
      {note ? <span className="text-xs text-text-muted">{note}</span> : null}
    </div>
  );
}

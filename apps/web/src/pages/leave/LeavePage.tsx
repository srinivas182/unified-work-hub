import { useEffect, useState } from 'react';
import { Link } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import { CalendarDays, Palmtree, Settings2, Sun, Users } from 'lucide-react';
import { Button, EmptyState } from '../../components/ui';
import { useMe } from '../../lib/api';
import { useSubmit } from '../../lib/forms';
import {
  balanceHint,
  dayLabel,
  daysText,
  num,
  useMyLeave,
  useTeamLeave,
  weekdays,
  type Balance,
  type LeaveCount,
  type LeavePerson,
  type LeaveType,
} from '../../lib/leave';
import { sendJson } from '../../lib/quotes';
import { FormMessage } from '../auth/AuthLayout';

/** Leave (Sprint 26A): what I have left, how many days some dates would take, and my team's balances. */
export function LeavePage() {
  const mine = useMyLeave();
  const me = useMe();
  const data = mine.data;
  const companyId = data?.record?.company_id ?? me.data?.workspace?.companies?.[0]?.id;
  const team = useTeamLeave(companyId);
  const [tab, setTab] = useState<'mine' | 'team'>('mine');
  const others = (team.data?.people ?? []).filter((p) => !p.is_me);
  const showTeam = others.length > 0;
  const view = showTeam ? tab : 'mine';

  return (
    <div className="flex flex-col gap-4">
      <header className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="flex items-center gap-2 text-2xl font-bold">
            <Palmtree aria-hidden className="h-6 w-6 text-brand" /> Leave
          </h1>
          <p className="text-sm text-text-muted">
            What you have left, worked out by South African law from your start date.
          </p>
        </div>
        {data?.can_manage ? (
          <Link
            to="/settings/leave"
            className="inline-flex min-h-10 items-center gap-1.5 rounded-md border border-border bg-surface px-3 text-sm font-semibold"
          >
            <Settings2 aria-hidden className="h-4 w-4" /> Set up leave
          </Link>
        ) : null}
      </header>
      {showTeam ? (
        <div
          role="tablist"
          aria-label="Show"
          className="flex gap-1 self-start rounded-lg bg-background p-1"
        >
          {(
            [
              ['mine', 'My leave'],
              ['team', team.data?.can_manage ? 'Everyone' : 'My team'],
            ] as const
          ).map(([k, label]) => (
            <button
              key={k}
              role="tab"
              type="button"
              aria-selected={view === k}
              onClick={() => setTab(k)}
              className={`min-h-9 rounded-md px-3 text-sm font-semibold ${view === k ? 'bg-surface shadow-sm' : 'text-text-muted'}`}
            >
              {label}
            </button>
          ))}
        </div>
      ) : null}

      {view === 'team' && team.data ? (
        <Team people={team.data.people} types={team.data.types} canManage={team.data.can_manage} />
      ) : mine.isLoading ? (
        <p className="text-sm text-text-muted">Loading…</p>
      ) : !data?.record ? (
        <EmptyState
          title="No staff record yet"
          message={
            data?.can_manage
              ? 'Add yourself on the Staff page with your start date, and your leave is worked out from it.'
              : 'Ask HR or the owner to add you on the Staff page with your start date. Your leave is worked out from it.'
          }
          icon={Palmtree}
        />
      ) : (
        <>
          <ul aria-label="My balances" className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            {data.balances.map((b) => (
              <BalanceCard key={b.type_id} b={b} />
            ))}
          </ul>
          <div className="grid gap-4 lg:grid-cols-[1fr_20rem]">
            <Planner types={data.types} recordId={null} />
            <Holidays items={data.holidays} />
          </div>
        </>
      )}
    </div>
  );
}

function BalanceCard({ b }: { b: Balance }) {
  const hint = balanceHint(b);
  return (
    <li
      className="flex flex-col gap-1 overflow-hidden rounded-xl border border-border bg-surface p-4 shadow-sm"
      style={{ borderTop: `4px solid ${b.color}` }}
    >
      <p className="text-sm font-semibold">{b.name}</p>
      {b.tracked ? (
        <p className="text-3xl font-bold tabular-nums">
          {num(b.available)}{' '}
          <span className="text-base font-medium text-text-muted">
            {num(b.available) === '1' ? 'day' : 'days'} left
          </span>
        </p>
      ) : (
        <p className="text-base font-medium text-text-muted">
          {b.taken ? `${daysText(b.taken)} taken` : 'When you need it'}
        </p>
      )}
      {hint ? <p className="text-xs text-text-muted">{hint}</p> : null}
      {b.tracked && b.entitlement ? (
        <p className="mt-auto pt-1 text-xs text-text-muted">
          {daysText(b.entitlement)} a {b.kind === 'sick' ? '3-year cycle' : 'year'}
        </p>
      ) : null}
    </li>
  );
}

/** "Work out how many days": live count, holidays left out, what's left after. */
export function Planner({ types, recordId }: { types: LeaveType[]; recordId: string | null }) {
  const usable = types.filter((t) => t.active);
  const [typeId, setTypeId] = useState(usable[0]?.id ?? '');
  const [from, setFrom] = useState('');
  const [to, setTo] = useState('');
  const [startHalf, setStartHalf] = useState(false);
  const [endHalf, setEndHalf] = useState(false);
  const [result, setResult] = useState<LeaveCount | null>(null);
  const act = useSubmit();
  const end = to || from;

  const valid = Boolean(typeId && from && end && end >= from);
  useEffect(() => {
    if (!valid) return;
    const t = setTimeout(() => {
      void act
        .run(() =>
          sendJson<{ data: LeaveCount }>('POST', 'leave/count', {
            staff_record_id: recordId,
            type_id: typeId,
            from,
            to: end,
            start_half: startHalf,
            end_half: endHalf,
          }),
        )
        .then((r) => setResult(r?.data ?? null));
    }, 250);
    return () => clearTimeout(t);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [typeId, from, end, startHalf, endHalf, recordId]);

  const input = 'min-h-11 rounded-md border border-border bg-background px-3 text-sm';
  return (
    <section
      aria-label="Work out how many days"
      className="flex flex-col gap-3 rounded-xl border border-border bg-surface p-4 shadow-sm"
    >
      <h2 className="flex items-center gap-2 font-semibold">
        <CalendarDays aria-hidden className="h-5 w-5 text-brand" /> How many days would it take?
      </h2>
      <div className="grid gap-3 sm:grid-cols-3">
        <label className="flex flex-col gap-1 text-sm font-medium">
          Kind of leave
          <select value={typeId} onChange={(e) => setTypeId(e.target.value)} className={input}>
            {usable.map((t) => (
              <option key={t.id} value={t.id}>
                {t.name}
              </option>
            ))}
          </select>
        </label>
        <label className="flex flex-col gap-1 text-sm font-medium">
          First day
          <input
            type="date"
            value={from}
            onChange={(e) => setFrom(e.target.value)}
            className={input}
          />
        </label>
        <label className="flex flex-col gap-1 text-sm font-medium">
          Last day
          <input
            type="date"
            value={to}
            min={from || undefined}
            onChange={(e) => setTo(e.target.value)}
            className={input}
          />
        </label>
      </div>
      <div className="flex flex-wrap gap-4 text-sm">
        <label className="inline-flex items-center gap-2">
          <input
            type="checkbox"
            checked={startHalf}
            onChange={(e) => setStartHalf(e.target.checked)}
            className="h-5 w-5"
          />{' '}
          Half of the first day
        </label>
        <label className="inline-flex items-center gap-2">
          <input
            type="checkbox"
            checked={endHalf}
            onChange={(e) => setEndHalf(e.target.checked)}
            className="h-5 w-5"
          />{' '}
          Half of the last day
        </label>
      </div>
      {valid && result ? (
        <div
          role="status"
          className={`rounded-lg px-3 py-2 text-sm ${result.enough ? 'bg-emerald-50 text-emerald-950' : 'bg-amber-50 text-amber-950'}`}
        >
          <p className="font-semibold">{result.summary}</p>
          {result.excluded.length ? (
            <ul className="mt-1 list-disc pl-5 text-xs">
              {result.excluded.map((x) => (
                <li key={x.date}>
                  {dayLabel(x.date)}: {x.reason}
                </li>
              ))}
            </ul>
          ) : null}
          {result.note_needed ? (
            <p className="mt-1 text-xs">Longer than 2 days: keep a sick note (a photo is fine).</p>
          ) : null}
        </div>
      ) : (
        <p className="text-sm text-text-muted">
          Pick the dates. Weekends, public holidays and company days off aren’t counted.
        </p>
      )}
      <FormMessage message={act.message} />
    </section>
  );
}

function Holidays({ items }: { items: { date: string; name: string; company: boolean }[] }) {
  return (
    <section
      aria-label="Coming up"
      className="flex flex-col gap-2 rounded-xl border border-border bg-surface p-4 shadow-sm"
    >
      <h2 className="flex items-center gap-2 font-semibold">
        <Sun aria-hidden className="h-5 w-5 text-amber-500" /> Days off coming up
      </h2>
      <ul className="flex flex-col gap-1.5 text-sm">
        {items.map((h) => (
          <li key={h.date} className="flex justify-between gap-2">
            <span>{h.name}</span>
            <span className="shrink-0 text-text-muted">{dayLabel(h.date)}</span>
          </li>
        ))}
      </ul>
    </section>
  );
}

function Team({
  people,
  types,
  canManage,
}: {
  people: LeavePerson[];
  types: LeaveType[];
  canManage: boolean;
}) {
  const shown = types.filter(
    (t) =>
      ['annual', 'sick', 'family'].includes(t.kind) ||
      (t.kind === 'custom' && (t.days_per_cycle ?? 0) > 0),
  );
  const [open, setOpen] = useState<string | null>(null);
  if (people.length === 0)
    return (
      <EmptyState
        title="Nobody here yet"
        message="Add people on the Staff page and their leave shows here."
        icon={Users}
      />
    );
  return (
    <div className="overflow-x-auto rounded-xl border border-border bg-surface shadow-sm">
      <table className="w-full text-sm">
        <thead>
          <tr className="border-b border-border text-left text-xs text-text-muted">
            <th className="px-4 py-2 font-medium">Person</th>
            {shown.map((t) => (
              <th key={t.id} className="px-3 py-2 font-medium">
                <span
                  className="mr-1.5 inline-block h-2 w-2 rounded-full"
                  style={{ background: t.color }}
                />
                {t.name.replace(' leave', '')}
              </th>
            ))}
            {canManage ? <th className="px-3 py-2" /> : null}
          </tr>
        </thead>
        <tbody>
          {people.map((p) => {
            const byType = new Map((p.balances ?? []).map((b) => [b.type_id, b]));
            return (
              <tr key={p.id} className="border-b border-border last:border-0 align-top">
                <td className="px-4 py-3">
                  <p className="font-semibold">{p.name}</p>
                  <p className="text-xs text-text-muted">
                    {p.job_title} · works{' '}
                    {p.work_days.map((d) => weekdays[d - 1]!.short).join(', ')}
                  </p>
                  {open === p.id ? (
                    <Correct person={p} types={types} onDone={() => setOpen(null)} />
                  ) : null}
                </td>
                {shown.map((t) => {
                  const b = byType.get(t.id);
                  return (
                    <td
                      key={t.id}
                      className="px-3 py-3 tabular-nums"
                      title={b ? (balanceHint(b) ?? '') : ''}
                    >
                      {b?.tracked ? (
                        <span className={b.available! < 0 ? 'font-semibold text-danger' : ''}>
                          {num(b.available)}
                        </span>
                      ) : (
                        '–'
                      )}
                      {b?.booked ? (
                        <span className="ml-1 text-xs text-text-muted">
                          ({num(b.booked)} waiting)
                        </span>
                      ) : null}
                    </td>
                  );
                })}
                {canManage ? (
                  <td className="px-3 py-3 text-right">
                    <button
                      type="button"
                      onClick={() => setOpen(open === p.id ? null : p.id)}
                      className="text-sm font-semibold text-brand underline"
                    >
                      Correct
                    </button>
                  </td>
                ) : null}
              </tr>
            );
          })}
        </tbody>
      </table>
    </div>
  );
}

/** HR: correct a balance (opening balances, agreed days) and set someone's working days. */
function Correct({
  person,
  types,
  onDone,
}: {
  person: LeavePerson;
  types: LeaveType[];
  onDone: () => void;
}) {
  const queryClient = useQueryClient();
  const act = useSubmit();
  const tracked = types.filter((t) => t.kind !== 'parental' && t.kind !== 'unpaid');
  const [typeId, setTypeId] = useState(tracked[0]?.id ?? '');
  const [days, setDays] = useState('');
  const [reason, setReason] = useState('');
  const [work, setWork] = useState<number[]>(person.work_days);
  const changedDays = work.join() !== person.work_days.join();
  async function save() {
    if (days.trim()) {
      const ok = await act.run(() =>
        sendJson('POST', `leave/people/${person.id}/adjustments`, {
          type_id: typeId,
          days: Number(days),
          reason,
        }),
      );
      if (!ok) return;
    }
    if (changedDays) {
      const ok = await act.run(() =>
        sendJson('PUT', `leave/people/${person.id}/work-days`, { work_days: work }),
      );
      if (!ok) return;
    }
    await queryClient.invalidateQueries({ queryKey: ['leave-team'] });
    onDone();
  }
  const input = 'min-h-10 rounded-md border border-border bg-background px-2 text-sm';
  return (
    <div className="mt-3 flex max-w-xl flex-col gap-2 rounded-lg bg-background p-3">
      <p className="text-xs font-semibold text-text-muted">
        Add or take away days (e.g. days brought from a last job)
      </p>
      <div className="flex flex-wrap gap-2">
        <select
          aria-label="Leave type"
          value={typeId}
          onChange={(e) => setTypeId(e.target.value)}
          className={input}
        >
          {tracked.map((t) => (
            <option key={t.id} value={t.id}>
              {t.name}
            </option>
          ))}
        </select>
        <input
          aria-label="Days"
          inputMode="decimal"
          placeholder="e.g. 2 or -1"
          value={days}
          onChange={(e) => setDays(e.target.value)}
          className={`${input} w-28`}
        />
        <input
          aria-label="Why"
          placeholder="Why"
          value={reason}
          onChange={(e) => setReason(e.target.value)}
          className={`${input} flex-1`}
        />
      </div>
      <p className="text-xs font-semibold text-text-muted">Works on</p>
      <div className="flex flex-wrap gap-1">
        {weekdays.map((d) => (
          <button
            key={d.n}
            type="button"
            aria-pressed={work.includes(d.n)}
            onClick={() =>
              setWork(work.includes(d.n) ? work.filter((x) => x !== d.n) : [...work, d.n].sort())
            }
            className={`min-h-9 rounded-md border px-2.5 text-xs font-semibold ${work.includes(d.n) ? 'border-brand bg-brand text-white' : 'border-border'}`}
          >
            {d.short}
          </button>
        ))}
      </div>
      <FormMessage message={act.message ?? Object.values(act.fieldErrors)[0]} />
      <div className="flex gap-2">
        <Button
          type="button"
          onClick={() => void save()}
          loading={act.busy}
          disabled={!days.trim() && !changedDays}
        >
          Save
        </Button>
        <Button type="button" variant="ghost" onClick={onDone}>
          Cancel
        </Button>
      </div>
    </div>
  );
}

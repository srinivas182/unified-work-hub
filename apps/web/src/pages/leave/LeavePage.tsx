import { memberCompanies } from '../../lib/permissions';
import { useEffect, useState } from 'react';
import { ModuleKpis } from '../../components/ModuleKpis';
import { Link } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import {
  AlertTriangle,
  CalendarDays,
  Check,
  ChevronLeft,
  ChevronRight,
  Palmtree,
  Paperclip,
  Send,
  Settings2,
  Sun,
  Users,
  X,
} from 'lucide-react';
import { Button, EmptyState } from '../../components/ui';
import { useMe } from '../../lib/api';
import { useSubmit } from '../../lib/forms';
import {
  balanceHint,
  dayLabel,
  daysText,
  num,
  rangeLabel,
  statusWords,
  useLeaveMonth,
  useLeaveRequests,
  useMyLeave,
  useTeamLeave,
  weekdays,
  type Balance,
  type LeaveCount,
  type LeavePerson,
  type LeaveRequest,
  type LeaveType,
} from '../../lib/leave';
import { sendForm, sendJson } from '../../lib/quotes';
import { useAssignable } from '../../lib/jobs';
import { FormMessage } from '../auth/AuthLayout';
import { useMyCover } from '../../lib/approvals';
import { longDate } from '../quotes/paperUtils';
import { confirmAction } from '../../lib/confirm';

/** Leave (Sprint 26A): what I have left, how many days some dates would take, and my team's balances. */
export function LeavePage() {
  const mine = useMyLeave();
  const me = useMe();
  const data = mine.data;
  const companyId = data?.record?.company_id ?? memberCompanies(me.data)[0]?.id;
  const team = useTeamLeave(companyId);
  const [tab, setTab] = useState<'mine' | 'team'>('mine');
  const others = (team.data?.people ?? []).filter((p) => !p.is_me);
  const showTeam = others.length > 0;
  const view = showTeam ? tab : 'mine';
  const waiting = (
    useLeaveRequests(showTeam ? companyId : undefined, 'team').data?.requests ?? []
  ).filter((r) => r.status === 'pending' && !r.is_me).length;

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
      <ModuleKpis module="leave" />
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
              {k === 'team' && waiting > 0 ? (
                <span className="ml-1.5 rounded-full bg-amber-500 px-1.5 text-xs text-white">
                  {waiting} waiting
                </span>
              ) : null}
            </button>
          ))}
        </div>
      ) : null}

      {view === 'team' && team.data && companyId ? (
        <>
          <Waiting companyId={companyId} />
          <WhosAway companyId={companyId} />
          <Team
            people={team.data.people}
            types={team.data.types}
            canManage={team.data.can_manage}
          />
        </>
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
            <Planner types={data.types} recordId={null} companyId={data.record.company_id} />
            <Holidays items={data.holidays} />
          </div>
          <MyRequests companyId={data.record.company_id} />
          {!showTeam ? <WhosAway companyId={data.record.company_id} /> : null}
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
export function Planner({
  types,
  recordId,
  companyId,
}: {
  types: LeaveType[];
  recordId: string | null;
  companyId?: string;
}) {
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
      {valid && result && result.days > 0 && companyId && !recordId ? (
        <Ask
          companyId={companyId}
          type={usable.find((t) => t.id === typeId)}
          body={{ type_id: typeId, from, to: end, start_half: startHalf, end_half: endHalf }}
          enough={result.enough}
          onDone={() => {
            setFrom('');
            setTo('');
            setStartHalf(false);
            setEndHalf(false);
          }}
        />
      ) : null}
    </section>
  );
}

/** Ask for the leave just worked out: who covers, why (optional), a note for sick leave. */
function Ask({
  companyId,
  type,
  body,
  enough,
  onDone,
}: {
  companyId: string;
  type?: LeaveType;
  body: Record<string, unknown>;
  enough: boolean;
  onDone: () => void;
}) {
  const queryClient = useQueryClient();
  const act = useSubmit();
  const people = useAssignable(companyId);
  const [cover, setCover] = useState('');
  const [handOver, setHandOver] = useState(true);
  const [reason, setReason] = useState('');
  const [note, setNote] = useState<File | null>(null);
  const [sent, setSent] = useState<string | null>(null);
  async function ask() {
    const fields = {
      ...body,
      cover_user_id: cover || null,
      hand_over: Boolean(cover) && handOver,
      reason: reason.trim() || null,
    };
    const r = await act.run(async () => {
      if (!note) return sendJson<{ data: LeaveRequest }>('POST', 'leave/requests', fields);
      const form = new FormData();
      for (const [k, v] of Object.entries(fields))
        if (v !== null && v !== undefined)
          form.append(k, typeof v === 'boolean' ? (v ? '1' : '0') : String(v));
      form.append('note', note);
      return sendForm<{ data: LeaveRequest }>('leave/requests', form);
    });
    if (r) {
      setSent(
        r.data.status === 'approved'
          ? 'Recorded.'
          : 'Sent. Your manager can approve it with one tap; you’ll hear back.',
      );
      void queryClient.invalidateQueries({ queryKey: ['leave-me'] });
      void queryClient.invalidateQueries({ queryKey: ['leave-requests'] });
      void queryClient.invalidateQueries({ queryKey: ['leave-month'] });
      onDone();
    }
  }
  const input = 'min-h-11 rounded-md border border-border bg-background px-3 text-sm';
  return (
    <div className="flex flex-col gap-3 border-t border-border pt-3">
      <div className="grid gap-3 sm:grid-cols-2">
        <label className="flex flex-col gap-1 text-sm font-medium">
          Who covers (optional)
          <select value={cover} onChange={(e) => setCover(e.target.value)} className={input}>
            <option value="">Nobody</option>
            {(people.data ?? [])
              .filter((p) => !('away' in p))
              .map((p) => (
                <option key={p.id} value={p.id}>
                  {p.name}
                </option>
              ))}
          </select>
        </label>
        <label className="flex flex-col gap-1 text-sm font-medium">
          Note for your manager (optional)
          <input
            value={reason}
            onChange={(e) => setReason(e.target.value)}
            maxLength={500}
            placeholder="e.g. Family wedding in Durban"
            className={input}
          />
        </label>
      </div>
      {cover ? (
        <label className="inline-flex items-center gap-2 text-sm">
          <input
            type="checkbox"
            checked={handOver}
            onChange={(e) => setHandOver(e.target.checked)}
            className="h-5 w-5"
          />{' '}
          Give them my tasks due while I’m away
        </label>
      ) : null}
      {type?.kind === 'sick' ? (
        <label className="inline-flex cursor-pointer items-center gap-2 text-sm font-medium">
          <Paperclip aria-hidden className="h-4 w-4" />
          {note ? note.name : 'Add a sick note (photo or PDF)'}
          <input
            type="file"
            accept="image/*,application/pdf"
            aria-label="Sick note"
            className="sr-only"
            onChange={(e) => setNote(e.target.files?.[0] ?? null)}
          />
        </label>
      ) : null}
      <FormMessage message={act.message ?? Object.values(act.fieldErrors)[0]} />
      {sent ? (
        <p role="status" className="text-sm font-semibold text-success">
          {sent}
        </p>
      ) : null}
      <Button
        type="button"
        onClick={() => void ask()}
        loading={act.busy}
        disabled={!enough}
        className="self-start"
      >
        <Send aria-hidden className="h-4 w-4" /> Ask for this leave
      </Button>
    </div>
  );
}

/** My leave: waiting, coming up and recent, with cancel and a sick note. */
function MyRequests({ companyId }: { companyId: string }) {
  const list = useLeaveRequests(companyId, 'mine');
  const rows = list.data?.requests ?? [];
  if (rows.length === 0) return null;
  return (
    <section
      aria-label="My leave requests"
      className="flex flex-col gap-2 rounded-xl border border-border bg-surface p-4 shadow-sm"
    >
      <h2 className="font-semibold">My leave</h2>
      <CoverHint rows={rows} />
      <ul className="flex flex-col divide-y divide-border">
        {rows.map((r) => (
          <RequestRow key={r.id} r={r} />
        ))}
      </ul>
    </section>
  );
}

/**
 * For people who approve for others (ADR-0171): upcoming approved or waiting leave with no one
 * set to decide their approvals gets a one-tap link to set it, with the dates filled in.
 */
function CoverHint({ rows }: { rows: LeaveRequest[] }) {
  const cover = useMyCover();
  const [today] = useState(() =>
    new Date().toLocaleDateString('en-CA', { timeZone: 'Africa/Johannesburg' }),
  );
  if (!cover.data?.is_approver) return null;
  const next = rows
    .filter((r) => (r.status === 'approved' || r.status === 'pending') && r.to >= today)
    .sort((a, b) => a.from.localeCompare(b.from))
    .find((r) => !cover.data.covers.some((c) => c.starts_on <= r.from && c.ends_on >= r.to));
  if (!next) return null;
  const query = new URLSearchParams({
    cover: '1',
    from: next.from < today ? today : next.from,
    to: next.to,
    ...(next.cover ? { to_user: next.cover.id } : {}),
  });
  return (
    <p className="rounded-lg bg-sky-50 p-3 text-sm text-sky-950">
      You approve requests for others. Choose who decides for you while you’re away (
      {longDate(next.from)} to {longDate(next.to)}), so nothing waits.{' '}
      <Link to={`/approvals?${query.toString()}`} className="font-semibold underline">
        Choose who decides for me
      </Link>
    </p>
  );
}

function RequestRow({ r }: { r: LeaveRequest }) {
  const queryClient = useQueryClient();
  const act = useSubmit();
  const s = statusWords[r.status];
  const [lastDay, setLastDay] = useState<string | null>(null);
  const [changed, setChanged] = useState<string | null>(null);
  async function changeLastDay() {
    if (!lastDay) return;
    const res = await act.run(() =>
      sendJson<{ data: LeaveRequest }>('POST', `leave/requests/${r.id}/last-day`, { to: lastDay }),
    );
    if (res) {
      setChanged(
        res.data.id === r.id
          ? 'Changed. The days you didn’t use are back in your balance.'
          : 'The extra days are waiting for approval.',
      );
      setLastDay(null);
      void queryClient.invalidateQueries({ queryKey: ['leave-requests'] });
      void queryClient.invalidateQueries({ queryKey: ['leave-me'] });
      void queryClient.invalidateQueries({ queryKey: ['leave-month'] });
    }
  }
  async function cancel() {
    if (!(await confirmAction('Cancel this leave?'))) return;
    if (await act.run(() => sendJson('POST', `leave/requests/${r.id}/cancel`))) {
      void queryClient.invalidateQueries({ queryKey: ['leave-requests'] });
      void queryClient.invalidateQueries({ queryKey: ['leave-me'] });
      void queryClient.invalidateQueries({ queryKey: ['leave-month'] });
    }
  }
  async function addNote(file: File) {
    const form = new FormData();
    form.append('note', file);
    if (await act.run(() => sendForm(`leave/requests/${r.id}/note`, form)))
      void queryClient.invalidateQueries({ queryKey: ['leave-requests'] });
  }
  return (
    <li className="flex flex-wrap items-center gap-3 py-2.5 text-sm">
      <span className="h-3 w-3 shrink-0 rounded-full" style={{ background: r.type?.color }} />
      <span className="min-w-0 flex-1">
        <span className="block font-medium">
          {r.type?.name}: {rangeLabel(r.from, r.to)}
        </span>
        <span className="block text-xs text-text-muted">
          {daysText(r.days)}
          {r.cover?.name ? ` · ${r.cover.name} covers` : ''}
          {r.has_note ? ' · note added' : ''}
        </span>
      </span>
      <span className={`rounded-full px-2.5 py-1 text-xs font-semibold ${s.tone}`}>{s.label}</span>
      {r.note_needed && r.status !== 'cancelled' ? (
        <label className="cursor-pointer text-xs font-semibold text-brand underline">
          Add sick note
          <input
            type="file"
            accept="image/*,application/pdf"
            aria-label={`Sick note for ${rangeLabel(r.from, r.to)}`}
            className="sr-only"
            onChange={(e) => e.target.files?.[0] && void addNote(e.target.files[0])}
          />
        </label>
      ) : null}
      {r.can_change_last_day && lastDay === null ? (
        <button
          type="button"
          onClick={() => setLastDay(r.to)}
          className="text-xs font-semibold text-text-muted underline"
        >
          Change the last day
        </button>
      ) : null}
      {r.can_cancel ? (
        <button
          type="button"
          onClick={() => void cancel()}
          className="text-xs font-semibold text-text-muted underline"
        >
          Cancel
        </button>
      ) : null}
      {lastDay !== null ? (
        <span className="flex w-full flex-wrap items-center gap-2">
          <label className="flex items-center gap-2 text-xs font-semibold">
            New last day
            <input
              type="date"
              value={lastDay}
              min={r.from}
              onChange={(e) => setLastDay(e.target.value)}
              className="min-h-9 rounded-md border border-border bg-surface px-2 text-sm font-normal"
            />
          </label>
          <Button type="button" loading={act.busy} onClick={() => void changeLastDay()}>
            Save
          </Button>
          <button
            type="button"
            onClick={() => setLastDay(null)}
            className="text-xs font-semibold text-text-muted underline"
          >
            Keep it
          </button>
          <span className="w-full text-xs text-text-muted">
            Coming back early gives the unused days back. Staying longer asks for the extra days.
          </span>
        </span>
      ) : null}
      {changed ? <span className="w-full text-xs text-emerald-700">{changed}</span> : null}
      <FormMessage message={act.message} />
    </li>
  );
}

/** Managers: leave waiting for them, with clashes shown before deciding. */
function Waiting({ companyId }: { companyId: string }) {
  const list = useLeaveRequests(companyId, 'team');
  const rows = (list.data?.requests ?? []).filter((r) => r.status === 'pending' && !r.is_me);
  if (rows.length === 0) return null;
  return (
    <section
      aria-label="Waiting for a decision"
      className="flex flex-col gap-2 rounded-xl border border-amber-200 bg-amber-50 p-4"
    >
      <h2 className="font-semibold text-amber-950">Waiting for a decision ({rows.length})</h2>
      <ul className="flex flex-col gap-2">
        {rows.map((r) => (
          <Decide key={r.id} r={r} />
        ))}
      </ul>
    </section>
  );
}

function Decide({ r }: { r: LeaveRequest }) {
  const queryClient = useQueryClient();
  const act = useSubmit();
  const [declining, setDeclining] = useState(false);
  const [comment, setComment] = useState('');
  async function decide(approve: boolean) {
    if (!r.approval_id) return;
    const ok = await act.run(() =>
      sendJson('POST', `approvals/${r.approval_id}/decide`, {
        decision: approve ? 'approve' : 'reject',
        comment: approve ? null : comment,
      }),
    );
    if (ok) {
      void queryClient.invalidateQueries({ queryKey: ['leave-requests'] });
      void queryClient.invalidateQueries({ queryKey: ['leave-month'] });
      void queryClient.invalidateQueries({ queryKey: ['leave-team'] });
    }
  }
  const c = r.clashes;
  return (
    <li className="flex flex-col gap-2 rounded-lg bg-white p-3 text-sm shadow-sm">
      <div className="flex flex-wrap items-center gap-2">
        <span className="min-w-0 flex-1">
          <span className="block font-semibold">
            {r.person}: {r.type?.name}, {rangeLabel(r.from, r.to)}
          </span>
          <span className="block text-xs text-text-muted">
            {daysText(r.days)}
            {r.cover?.name ? ` · ${r.cover.name} covers` : ''}
            {r.reason ? ` · “${r.reason}”` : ''}
          </span>
        </span>
        <Button type="button" onClick={() => void decide(true)} loading={act.busy}>
          <Check aria-hidden className="h-4 w-4" /> Approve
        </Button>
        <Button type="button" variant="ghost" onClick={() => setDeclining(!declining)}>
          <X aria-hidden className="h-4 w-4" /> Not approved
        </Button>
      </div>
      {c && c.people.length ? (
        <p
          className={`flex items-start gap-1.5 text-xs ${c.over_limit ? 'font-semibold text-danger' : 'text-amber-900'}`}
        >
          <AlertTriangle aria-hidden className="mt-0.5 h-3.5 w-3.5 shrink-0" />
          Also away: {c.people.map((p) => `${p.name} (${rangeLabel(p.from, p.to)})`).join('; ')}.
          {c.over_limit ? ` More than the ${c.limit} allowed away at once.` : ''}
        </p>
      ) : (
        <p className="text-xs text-success">Nobody else in the team is away then.</p>
      )}
      {declining ? (
        <div className="flex flex-wrap gap-2">
          <input
            aria-label="Why not"
            value={comment}
            onChange={(e) => setComment(e.target.value)}
            placeholder="Why not (they’ll see this)"
            className="min-h-10 flex-1 rounded-md border border-border px-2"
          />
          <Button
            type="button"
            variant="secondary"
            onClick={() => void decide(false)}
            disabled={!comment.trim()}
          >
            Send
          </Button>
        </div>
      ) : null}
      <FormMessage message={act.message ?? Object.values(act.fieldErrors)[0]} />
    </li>
  );
}

/** Who's away this month: one row per person, coloured days, weekends and holidays shaded. */
function WhosAway({ companyId }: { companyId: string }) {
  const [month, setMonth] = useState(() => new Date().toISOString().slice(0, 7));
  const data = useLeaveMonth(companyId, month).data;
  const [y, m] = month.split('-').map(Number) as [number, number];
  const daysIn = new Date(y, m, 0).getDate();
  const days = Array.from(
    { length: daysIn },
    (_, i) => `${month}-${String(i + 1).padStart(2, '0')}`,
  );
  const off = new Map((data?.days_off ?? []).map((d) => [d.date, d.name]));
  const shift = (n: number) => {
    const d = new Date(y, m - 1 + n, 1);
    setMonth(`${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`);
  };
  const title = new Date(y, m - 1, 1).toLocaleDateString('en-ZA', {
    month: 'long',
    year: 'numeric',
  });
  return (
    <section
      aria-label="Who’s away"
      className="flex flex-col gap-2 rounded-xl border border-border bg-surface p-4 shadow-sm"
    >
      <div className="flex items-center justify-between gap-2">
        <h2 className="font-semibold">Who’s away: {title}</h2>
        <div className="flex gap-1">
          <button
            type="button"
            aria-label="Previous month"
            onClick={() => shift(-1)}
            className="rounded-md border border-border p-2"
          >
            <ChevronLeft aria-hidden className="h-4 w-4" />
          </button>
          <button
            type="button"
            aria-label="Next month"
            onClick={() => shift(1)}
            className="rounded-md border border-border p-2"
          >
            <ChevronRight aria-hidden className="h-4 w-4" />
          </button>
        </div>
      </div>
      <div className="overflow-x-auto">
        <table className="w-full border-separate border-spacing-0 text-xs">
          <thead>
            <tr>
              <th className="sticky left-0 bg-surface px-2 py-1 text-left font-medium text-text-muted">
                Person
              </th>
              {days.map((d) => {
                const wd = new Date(`${d}T12:00:00`).getDay() || 7;
                return (
                  <th
                    key={d}
                    title={off.get(d)}
                    className={`w-7 px-0 py-1 text-center font-medium ${off.has(d) ? 'text-amber-700' : wd > 5 ? 'text-text-muted/60' : 'text-text-muted'}`}
                  >
                    {Number(d.slice(8))}
                  </th>
                );
              })}
            </tr>
          </thead>
          <tbody>
            {(data?.people ?? []).map((p) => (
              <tr key={p.id}>
                <td className="sticky left-0 whitespace-nowrap bg-surface px-2 py-1 font-medium">
                  {p.name}
                </td>
                {days.map((d) => {
                  const e = data?.entries.find(
                    (x) => x.staff_record_id === p.id && x.from <= d && x.to >= d,
                  );
                  const wd = new Date(`${d}T12:00:00`).getDay() || 7;
                  const shaded = off.has(d) || !(data?.work_days ?? [1, 2, 3, 4, 5]).includes(wd);
                  return (
                    <td
                      key={d}
                      className={`h-7 border-b border-border/50 p-0.5 ${shaded ? 'bg-background' : ''}`}
                    >
                      {e ? (
                        <span
                          title={`${e.type}${e.status === 'pending' ? ' (waiting)' : ''}`}
                          className="block h-5 rounded-sm"
                          style={{
                            background:
                              e.status === 'pending'
                                ? `repeating-linear-gradient(45deg, ${e.color}55, ${e.color}55 3px, transparent 3px, transparent 6px)`
                                : e.color,
                          }}
                        />
                      ) : null}
                    </td>
                  );
                })}
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      <p className="text-xs text-text-muted">
        Solid: approved. Striped: waiting. Shaded: weekends, public holidays and company days off.
      </p>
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

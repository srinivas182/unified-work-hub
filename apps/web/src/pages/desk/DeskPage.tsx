import { useEffect, useState, type DragEvent } from 'react';
import { ModuleKpis } from '../../components/ModuleKpis';
import { Link } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import { BookOpen, Headset, Link as LinkIcon, Plus, Timer } from 'lucide-react';
import { Button, EmptyState } from '../../components/ui';
import { hoursText } from '../../lib/approvals';
import { useMe } from '../../lib/api';
import {
  boardKey,
  channelWords,
  clockText,
  clocksAfterMove,
  toneClass,
  useDeskBoard,
  type DeskBoard,
  type TicketCard,
} from '../../lib/desk';
import { dragCleanCopy } from '../../lib/dragImage';
import { useSubmit } from '../../lib/forms';
import { companiesWhere, memberCompanies } from '../../lib/permissions';
import { sendJson } from '../../lib/quotes';
import { FormMessage } from '../auth/AuthLayout';

const priorityDot: Record<TicketCard['priority'], string> = {
  urgent: 'bg-red-600',
  high: 'bg-orange-500',
  normal: 'bg-sky-500',
  low: 'bg-slate-400',
};

/**
 * The service desk (Sprint 25A): tickets by status with live reply and fix
 * countdowns, most urgent first. Drag a card (or use its menu) to move it.
 */
export function DeskPage() {
  const me = useMe();
  const ids = [
    ...new Set([
      ...companiesWhere(me.data, 'work.job.view'),
      ...companiesWhere(me.data, 'work.job.view-own'),
    ]),
  ];
  const companies = memberCompanies(me.data).filter((c) => ids.includes(c.id));
  const [companyId, setCompanyId] = useState<string>();
  const company = companyId ?? companies[0]?.id;
  const [filter, setFilter] = useState<'all' | 'mine' | 'unassigned'>('all');
  const board = useDeskBoard(company, filter);
  const queryClient = useQueryClient();
  const act = useSubmit();
  const [adding, setAdding] = useState(false);
  const [now, setNow] = useState(() => Date.now());
  const [dragging, setDragging] = useState<string | null>(null);
  useEffect(() => {
    const t = setInterval(() => setNow(Date.now()), 30_000);
    return () => clearInterval(t);
  }, []);
  const b = board.data;

  async function move(card: TicketCard, status: string) {
    if (status === card.status) return;
    const key = boardKey(company, filter);
    const before = queryClient.getQueryData<DeskBoard>(key);
    if (before) {
      const target = before.columns.find((c) => c.key === status);
      const moved = { ...card, status, clocks: clocksAfterMove(card.clocks, target) };
      queryClient.setQueryData<DeskBoard>(key, {
        ...before,
        columns: before.columns.map((c) => ({
          ...c,
          tickets:
            c.key === status
              ? [...c.tickets.filter((t) => t.id !== card.id), moved]
              : c.tickets.filter((t) => t.id !== card.id),
        })),
      });
    }
    const ok = await act.run(() => sendJson('PATCH', `jobs/${card.id}`, { status }));
    if (!ok && before) queryClient.setQueryData(key, before);
    void queryClient.invalidateQueries({ queryKey: ['desk-board', company] });
  }

  async function setup() {
    const r = await act.run(() =>
      sendJson<{ data: DeskBoard }>('POST', 'desk/setup', { company_id: company }),
    );
    if (r) queryClient.setQueryData(boardKey(company, filter), r.data);
  }

  return (
    <div className="flex flex-col gap-4">
      <header className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="flex items-center gap-2 text-2xl font-bold">
            <Headset aria-hidden className="h-6 w-6 text-brand" /> Service desk
          </h1>
          <p className="text-sm text-text-muted">
            Client problems with reply and fix time targets. The clock pauses while you wait on the
            client or a job.
          </p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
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
          {b?.enabled ? (
            <Link
              to="/desk/articles"
              className="inline-flex min-h-10 items-center gap-1.5 rounded-md border border-border bg-surface px-3 text-sm font-semibold"
            >
              <BookOpen aria-hidden className="h-4 w-4" /> Help articles
            </Link>
          ) : null}
          {b?.enabled && b.can_create ? (
            <Button type="button" onClick={() => setAdding((a) => !a)}>
              <Plus aria-hidden className="h-4 w-4" /> Log a ticket
            </Button>
          ) : null}
        </div>
      </header>
      <FormMessage message={act.message} />
      {b?.enabled ? <ModuleKpis module="desk" companyId={company} /> : null}

      {board.isLoading || !b ? (
        <p className="text-sm text-text-muted">Loading…</p>
      ) : !b.enabled ? (
        <SetupCard board={b} onSetup={() => void setup()} busy={act.busy} />
      ) : (
        <>
          <div className="flex flex-wrap items-center gap-3">
            <div
              role="group"
              aria-label="Show"
              className="flex rounded-lg border border-border bg-surface p-1"
            >
              {(['all', 'mine', 'unassigned'] as const).map((f) => (
                <button
                  key={f}
                  type="button"
                  aria-pressed={filter === f}
                  onClick={() => setFilter(f)}
                  className={`min-h-8 rounded-md px-3 text-sm ${filter === f ? 'bg-brand font-semibold text-white' : ''}`}
                >
                  {f === 'all' ? 'All' : f === 'mine' ? 'Mine' : 'Nobody’s'}
                </button>
              ))}
            </div>
            <p className="text-sm text-text-muted" aria-live="polite">
              {b.counts.open} open
              {b.counts.late ? (
                <strong className="text-red-700"> · {b.counts.late} past their time target</strong>
              ) : null}
              {b.counts.at_risk ? (
                <span className="text-amber-800"> · {b.counts.at_risk} close</span>
              ) : null}
              {b.counts.unassigned ? ` · ${b.counts.unassigned} not given to anyone` : ''}
            </p>
            {b.ratings && b.ratings.happy_percent !== null ? (
              <span
                className="rounded-full bg-emerald-50 px-3 py-1 text-sm text-emerald-900"
                title={`${b.ratings.good} good, ${b.ratings.okay} okay, ${b.ratings.bad} not good`}
              >
                🙂 {b.ratings.happy_percent}% happy · {b.ratings.count}{' '}
                {b.ratings.count === 1 ? 'rating' : 'ratings'} in 30 days
              </span>
            ) : null}
            <HelpLink companyId={b.company_id} />
          </div>
          {adding ? (
            <LogTicket
              companyId={b.company_id}
              onDone={() => (
                setAdding(false),
                void queryClient.invalidateQueries({ queryKey: ['desk-board', company] })
              )}
            />
          ) : null}
          <div className="grid gap-3 lg:grid-cols-5">
            {b.columns.map((col) => (
              <section
                key={col.key}
                aria-label={col.name}
                onDragOver={(e) => e.preventDefault()}
                onDrop={(e: DragEvent) => {
                  e.preventDefault();
                  const card = b.columns.flatMap((c) => c.tickets).find((t) => t.id === dragging);
                  setDragging(null);
                  if (card) void move(card, col.key);
                }}
                className={`flex min-h-40 flex-col gap-2 rounded-xl p-2 ${dragging ? 'bg-brand/5 ring-1 ring-brand/20' : 'bg-background'}`}
              >
                <h2 className="flex items-center justify-between px-1 text-sm font-semibold">
                  <span>
                    {col.name}
                    {col.paused ? (
                      <span
                        className="ml-1.5 rounded bg-slate-200 px-1 text-[10px] font-medium whitespace-nowrap text-slate-600"
                        title="The time target doesn't run while tickets are here"
                      >
                        clock paused
                      </span>
                    ) : null}
                  </span>
                  <span className="rounded-full bg-surface px-2 text-xs text-text-muted">
                    {col.tickets.length}
                  </span>
                </h2>
                {col.tickets.map((t) => (
                  <Card
                    key={t.id}
                    ticket={t}
                    now={now}
                    columns={b.columns}
                    onMove={(s) => void move(t, s)}
                    onDrag={() => setDragging(t.id)}
                  />
                ))}
                {col.tickets.length === 0 ? (
                  <p className="px-1 py-4 text-center text-xs text-text-muted">
                    {col.category === 'done'
                      ? 'Fixed tickets show here for a week.'
                      : 'Nothing here.'}
                  </p>
                ) : null}
              </section>
            ))}
          </div>
        </>
      )}
    </div>
  );
}

function Card({
  ticket: t,
  now,
  columns,
  onMove,
  onDrag,
}: {
  ticket: TicketCard;
  now: number;
  columns: DeskBoard['columns'];
  onMove: (status: string) => void;
  onDrag: () => void;
}) {
  const border =
    t.stage === 'over'
      ? 'border-red-300'
      : t.stage === 'warning'
        ? 'border-amber-300'
        : 'border-border';
  return (
    <article
      draggable
      onDragStart={(e) => {
        dragCleanCopy(e);
        onDrag();
      }}
      className={`flex cursor-grab flex-col gap-1.5 rounded-lg border bg-surface p-3 shadow-sm ${border}`}
      aria-label={`${t.reference} ${t.title}`}
    >
      <div className="flex items-center gap-2 text-xs text-text-muted">
        <span
          className={`h-2 w-2 rounded-full ${priorityDot[t.priority]}`}
          title={`${t.priority} priority`}
          aria-label={`${t.priority} priority`}
        />
        <span className="font-mono">{t.reference}</span>
        <span className="truncate">· {channelWords[t.channel]}</span>
      </div>
      <Link to={`/jobs/${t.id}`} className="text-sm leading-snug font-semibold hover:underline">
        {t.title}
      </Link>
      {t.client || t.requester ? (
        <p className="truncate text-xs text-text-muted">
          {[t.client, t.requester].filter(Boolean).join(' · ')}
        </p>
      ) : null}
      <div className="flex flex-wrap gap-1">
        {t.clocks
          .filter((c) => !(c.kind === 'respond' && c.stopped_at))
          .map((c) => {
            const x = clockText(c, now);
            return (
              <span
                key={c.kind}
                className={`inline-flex items-center gap-1 rounded-md border px-1.5 py-0.5 text-[11px] font-semibold ${toneClass[x.tone]}`}
              >
                <Timer aria-hidden className="h-3 w-3" /> {x.text}
              </span>
            );
          })}
      </div>
      <div className="flex items-center justify-between gap-2">
        <span className="truncate text-xs text-text-muted">
          {t.owner ? t.owner.name : 'Nobody yet'}
        </span>
        <select
          aria-label={`Move ${t.reference}`}
          value={t.status}
          onChange={(e) => onMove(e.target.value)}
          className="max-w-28 rounded border border-border bg-background px-1 py-0.5 text-xs"
        >
          {columns.map((c) => (
            <option key={c.key} value={c.key}>
              {c.name}
            </option>
          ))}
        </select>
      </div>
    </article>
  );
}

/** The public help page to put on the website or in email signatures. */
function HelpLink({ companyId }: { companyId: string }) {
  const [copied, setCopied] = useState(false);
  const url = `${globalThis.location?.origin ?? ''}/help/${companyId}`;
  return (
    <button
      type="button"
      onClick={() => void navigator.clipboard?.writeText(url).then(() => setCopied(true))}
      className="ml-auto inline-flex min-h-9 items-center gap-1.5 rounded-md border border-border bg-surface px-3 text-sm"
      title={url}
    >
      <LinkIcon aria-hidden className="h-4 w-4" />{' '}
      {copied ? 'Help page link copied' : 'Copy the help page link'}
    </button>
  );
}

function SetupCard({
  board,
  onSetup,
  busy,
}: {
  board: DeskBoard;
  onSetup: () => void;
  busy: boolean;
}) {
  return (
    <div className="flex max-w-2xl flex-col gap-3">
      <EmptyState
        title="Turn on the service desk"
        message="Log client problems, see what's late at a glance, and turn a ticket into a job when someone has to go out."
        icon={Headset}
      />
      <div className="rounded-xl border border-border bg-surface p-4 shadow-sm">
        <h2 className="mb-2 text-sm font-semibold">
          Time targets you start with (working hours; change them any time)
        </h2>
        <table className="w-full text-sm">
          <thead>
            <tr className="text-left text-xs text-text-muted">
              <th className="py-1 font-medium">Priority</th>
              <th className="py-1 font-medium">Reply within</th>
              <th className="py-1 font-medium">Fix within</th>
            </tr>
          </thead>
          <tbody>
            {Object.entries(board.defaults).map(([p, [r, f]]) => (
              <tr key={p} className="border-t border-border/60">
                <td className="py-1.5 capitalize">{p}</td>
                <td className="py-1.5">{hoursText(r)}</td>
                <td className="py-1.5">{hoursText(f)}</td>
              </tr>
            ))}
          </tbody>
        </table>
        <div className="mt-3">
          {board.can_setup ? (
            <Button type="button" onClick={onSetup} loading={busy}>
              Turn on the service desk
            </Button>
          ) : (
            <p className="text-sm text-text-muted">Ask a company owner or admin to turn it on.</p>
          )}
        </div>
      </div>
    </div>
  );
}

function LogTicket({ companyId, onDone }: { companyId: string; onDone: () => void }) {
  const save = useSubmit();
  const [f, setF] = useState({
    title: '',
    requester_name: '',
    requester_email: '',
    requester_phone: '',
    priority: 'normal',
    channel: 'phone',
    description: '',
  });
  const set = (k: keyof typeof f) => (e: { target: { value: string } }) =>
    setF({ ...f, [k]: e.target.value });
  async function submit() {
    const body = Object.fromEntries(
      Object.entries(f).map(([k, v]) => [k, v.trim() === '' ? null : v]),
    );
    if (await save.run(() => sendJson('POST', 'desk/tickets', { company_id: companyId, ...body })))
      onDone();
  }
  const input = 'min-h-11 rounded-md border border-border bg-background px-3';
  return (
    <section
      aria-label="Log a ticket"
      className="grid gap-3 rounded-xl border-2 border-brand/40 bg-surface p-4 shadow-sm sm:grid-cols-4"
    >
      <label className="flex flex-col gap-1 text-sm font-medium sm:col-span-2">
        What’s wrong
        <input
          value={f.title}
          onChange={set('title')}
          className={input}
          maxLength={200}
          placeholder="e.g. Printer in reception keeps jamming"
        />
      </label>
      <label className="flex flex-col gap-1 text-sm font-medium">
        How it came in
        <select value={f.channel} onChange={set('channel')} className={input}>
          <option value="phone">Phone call</option>
          <option value="email">Email</option>
          <option value="whatsapp">WhatsApp</option>
          <option value="staff">Walk-in or other</option>
        </select>
      </label>
      <label className="flex flex-col gap-1 text-sm font-medium">
        How urgent
        <select value={f.priority} onChange={set('priority')} className={input}>
          <option value="urgent">Urgent: work has stopped</option>
          <option value="high">High</option>
          <option value="normal">Normal</option>
          <option value="low">Low</option>
        </select>
      </label>
      <label className="flex flex-col gap-1 text-sm font-medium">
        Who asked
        <input
          value={f.requester_name}
          onChange={set('requester_name')}
          className={input}
          maxLength={120}
        />
      </label>
      <label className="flex flex-col gap-1 text-sm font-medium">
        Their email
        <input
          type="email"
          value={f.requester_email}
          onChange={set('requester_email')}
          className={input}
        />
      </label>
      <label className="flex flex-col gap-1 text-sm font-medium">
        Their phone
        <input
          value={f.requester_phone}
          onChange={set('requester_phone')}
          className={input}
          inputMode="tel"
        />
      </label>
      <p className="self-end pb-3 text-xs text-text-muted">
        We link the ticket to the client when their email or phone is known.
      </p>
      <label className="flex flex-col gap-1 text-sm font-medium sm:col-span-4">
        Details (optional)
        <textarea
          value={f.description}
          onChange={set('description')}
          rows={2}
          className="rounded-md border border-border bg-background px-3 py-2"
        />
      </label>
      <div className="flex gap-2 sm:col-span-4">
        <Button
          type="button"
          onClick={() => void submit()}
          loading={save.busy}
          disabled={f.title.trim().length < 2}
        >
          Log the ticket
        </Button>
        <Button type="button" variant="ghost" onClick={onDone}>
          Cancel
        </Button>
      </div>
      <div className="sm:col-span-4">
        <FormMessage message={save.message ?? Object.values(save.fieldErrors)[0]} />
      </div>
    </section>
  );
}

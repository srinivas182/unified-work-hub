import { useState, type DragEvent, type FormEvent } from 'react';
import { dragCleanCopy } from '../../lib/dragImage';
import { ModuleKpis } from '../../components/ModuleKpis';
import { Link } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import {
  AlarmClock,
  Flame,
  Plus,
  Settings2,
  ThumbsDown,
  Trophy,
  TrendingUp,
  X,
} from 'lucide-react';
import { Avatar, Button, EmptyState } from '../../components/ui';
import { api, unwrap, useMe } from '../../lib/api';
import { toMinor } from '../../lib/approvals';
import { useSubmit } from '../../lib/forms';
import { companiesWhere, memberCompanies } from '../../lib/permissions';
import {
  moveLocally,
  rands,
  useBoard,
  type Board,
  type Deal,
  type StageColumn,
} from '../../lib/sales';
import { FormMessage } from '../auth/AuthLayout';
import { SalesNumbers } from './SalesNumbers';
import { StartQuote } from '../quotes/StartQuote';
import { useKeepTyping } from '../../lib/useKeepTyping';

/**
 * The sales board (Sprint 21C, ADR-0045): drag deals between stages, see the
 * value of each stage and the forecast, and spot deals that have gone quiet.
 * Stage rules are written as sentences.
 */
export function SalesPage() {
  const me = useMe();
  const companies = memberCompanies(me.data).filter((c) =>
    companiesWhere(me.data, 'sales.deal.view').includes(c.id),
  );
  const [companyId, setCompanyId] = useState<string>();
  const company = companyId ?? companies[0]?.id;
  const [mine, setMine] = useState(false);
  const board = useBoard(company, mine ? me.data?.user.id : undefined);
  const queryClient = useQueryClient();
  const [open, setOpen] = useState<Deal>();
  const [editingStages, setEditingStages] = useState(false);
  const [view, setView] = useState<'board' | 'numbers'>(() =>
    new URLSearchParams(window.location.search).get('view') === 'numbers' ? 'numbers' : 'board',
  );
  const key = ['sales-board', company, mine ? (me.data?.user.id ?? null) : null];
  const refresh = () => queryClient.invalidateQueries({ queryKey: ['sales-board'] });

  async function move(deal: Deal, stageId: string) {
    if (deal.stage_id === stageId || !board.data) return;
    const target = board.data.stages.find((s) => s.id === stageId);
    let reason: string | null = null;
    if (target?.kind === 'lost') {
      reason = window.prompt(`Why was “${deal.title}” lost? (optional)`) ?? null;
    }
    queryClient.setQueryData<Board>(key, (b) => (b ? moveLocally(b, deal.id, stageId) : b));
    if (target?.kind === 'lost') {
      await api.POST('/sales/deals/{deal}/lost', {
        params: { path: { deal: deal.id } },
        body: { reason } as never,
      });
    } else {
      await api.PATCH('/sales/deals/{deal}', {
        params: { path: { deal: deal.id } },
        body: { stage_id: stageId } as never,
      });
    }
    await refresh();
  }

  if (companies.length === 0) {
    return (
      <EmptyState
        title="No sales board for you yet"
        message="Ask an admin to give you access to deals."
        icon={TrendingUp}
      />
    );
  }
  const b = board.data;
  const openStages = b?.stages.filter((s) => s.kind === 'open') ?? [];
  const closing = b?.stages.filter((s) => s.kind !== 'open') ?? [];

  return (
    <div className="flex flex-col gap-4">
      <header className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="flex items-center gap-2 text-2xl font-bold">
            <TrendingUp aria-hidden className="h-6 w-6 text-brand" /> Sales
          </h1>
          <p className="text-sm text-text-muted">
            Drag a deal to move it on. Deals that go quiet glow, so none slip away.
          </p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <div
            role="tablist"
            aria-label="View"
            className="flex rounded-full border border-border bg-surface p-0.5"
          >
            {(['board', 'numbers'] as const).map((v) => (
              <button
                key={v}
                type="button"
                role="tab"
                aria-selected={view === v}
                onClick={() => setView(v)}
                className={`min-h-9 rounded-full px-3 text-sm ${view === v ? 'bg-brand font-semibold text-brand-contrast' : ''}`}
              >
                {v === 'board' ? 'Board' : 'Numbers'}
              </button>
            ))}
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
          <button
            type="button"
            aria-pressed={mine}
            onClick={() => setMine((m) => !m)}
            className={`min-h-10 rounded-full border px-3 text-sm ${mine ? 'border-brand bg-brand text-brand-contrast' : 'border-border bg-surface'}`}
          >
            Only my deals
          </button>
          {b?.can_change_stages ? (
            <Button type="button" variant="secondary" onClick={() => setEditingStages(true)}>
              <Settings2 aria-hidden className="h-4 w-4" /> Stages and follow-ups
            </Button>
          ) : null}
        </div>
      </header>
      {company ? (
        <ModuleKpis module="sales" companyId={company} title="Trends" tiles={false} />
      ) : null}

      {view === 'numbers' && company ? <SalesNumbers companyId={company} /> : null}
      {view === 'board' && b ? (
        <section aria-label="At a glance" className="grid gap-3 sm:grid-cols-4">
          <Tile
            label="Open deals"
            value={rands(b.summary.open_minor)}
            hint={`${b.summary.open_count} deals`}
          />
          <Tile
            label="Likely to close"
            value={rands(b.summary.forecast_minor)}
            hint="Each stage’s value × its chance"
          />
          <Tile
            label="Gone quiet"
            value={String(b.summary.stuck_count)}
            hint={b.summary.stuck_count ? 'Glowing on the board' : 'Nothing stuck'}
            warn={b.summary.stuck_count > 0}
          />
          <Tile label="Won (30 days)" value={rands(b.summary.won_minor_30d)} />
        </section>
      ) : null}

      {board.isLoading ? <p className="text-sm text-text-muted">Loading…</p> : null}
      {view === 'board' && b ? (
        <div
          className="flex gap-3 overflow-x-auto pb-3"
          role="list"
          aria-label="Stages"
          tabIndex={0}
        >
          {openStages.map((stage, i) => (
            <Column
              key={stage.id}
              stage={stage}
              stages={b.stages}
              first={i === 0}
              canManage={b.can_manage}
              companyId={b.company_id}
              onMove={move}
              onOpen={setOpen}
              onAdded={refresh}
            />
          ))}
          <div className="flex w-44 shrink-0 flex-col gap-3 pr-2">
            {closing.map((stage) => (
              <DropZone
                key={stage.id}
                stage={stage}
                onDrop={(dealId) => {
                  const d = b.stages.flatMap((s) => s.deals).find((x) => x.id === dealId);
                  if (d) void move(d, stage.id);
                }}
              />
            ))}
          </div>
        </div>
      ) : null}

      {open && b ? (
        <DealDrawer
          deal={open}
          board={b}
          onClose={() => setOpen(undefined)}
          onChanged={refresh}
          onMove={move}
        />
      ) : null}
      {editingStages && b ? (
        <StageEditor board={b} onClose={() => setEditingStages(false)} onSaved={refresh} />
      ) : null}
    </div>
  );
}

function Tile({
  label,
  value,
  hint,
  warn,
}: {
  label: string;
  value: string;
  hint?: string;
  warn?: boolean;
}) {
  return (
    <div
      className={`rounded-lg border bg-surface p-4 shadow-sm ${warn ? 'border-warning' : 'border-border'}`}
    >
      <p className="text-xs font-semibold uppercase tracking-wide text-text-muted">{label}</p>
      <p className={`text-2xl font-bold ${warn ? 'text-warning' : ''}`}>{value}</p>
      {hint ? <p className="text-xs text-text-muted">{hint}</p> : null}
    </div>
  );
}

function Column({
  stage,
  stages,
  first,
  canManage,
  companyId,
  onMove,
  onOpen,
  onAdded,
}: {
  stage: StageColumn;
  stages: StageColumn[];
  first: boolean;
  canManage: boolean;
  companyId: string;
  onMove: (deal: Deal, stageId: string) => Promise<void>;
  onOpen: (deal: Deal) => void;
  onAdded: () => Promise<unknown>;
}) {
  const [over, setOver] = useState(false);
  const [adding, setAdding] = useState(false);
  return (
    <section
      role="listitem"
      aria-label={`${stage.name}: ${stage.count} deals, ${rands(stage.total_minor)}`}
      onDragOver={(e: DragEvent) => {
        e.preventDefault();
        setOver(true);
      }}
      onDragLeave={() => setOver(false)}
      onDrop={(e: DragEvent) => {
        setOver(false);
        const deal = stages
          .flatMap((s) => s.deals)
          .find((d) => d.id === e.dataTransfer.getData('text/plain'));
        if (deal) void onMove(deal, stage.id);
      }}
      className={`flex w-72 shrink-0 flex-col gap-2 rounded-lg p-2 transition ${over ? 'bg-brand/10 ring-2 ring-brand' : 'bg-background'}`}
    >
      <header className="px-1">
        <div className="flex items-center justify-between">
          <h2 className="font-semibold">{stage.name}</h2>
          <span
            className="rounded-full bg-surface px-2 text-xs font-semibold"
            title="Chance of winning"
          >
            {stage.probability}%
          </span>
        </div>
        <p className="text-sm">
          <span className="font-semibold">{rands(stage.total_minor)}</span>
          <span className="text-text-muted">
            {' '}
            · {stage.count} {stage.count === 1 ? 'deal' : 'deals'}
          </span>
        </p>
        <div className="mt-1 h-1.5 overflow-hidden rounded-full bg-surface" aria-hidden>
          <div className="h-full bg-brand" style={{ width: `${stage.probability}%` }} />
        </div>
      </header>
      {first && canManage ? (
        adding ? (
          <QuickAdd
            companyId={companyId}
            stageId={stage.id}
            onDone={() => setAdding(false)}
            onAdded={onAdded}
          />
        ) : (
          <button
            type="button"
            onClick={() => setAdding(true)}
            className="flex min-h-10 items-center justify-center gap-1 rounded-md border border-dashed border-border text-sm text-text-muted hover:border-brand hover:text-brand"
          >
            <Plus aria-hidden className="h-4 w-4" /> Add a deal
          </button>
        )
      ) : null}
      {stage.deals.map((deal) => (
        <DealCard
          key={deal.id}
          deal={deal}
          stage={stage}
          stages={stages}
          canManage={canManage}
          onMove={onMove}
          onOpen={onOpen}
        />
      ))}
      {stage.deals.length === 0 && !(first && adding) ? (
        <p className="rounded-md border border-dashed border-border p-3 text-center text-xs text-text-muted">
          Drop a deal here
        </p>
      ) : null}
    </section>
  );
}

function DealCard({
  deal,
  stage,
  stages,
  canManage,
  onMove,
  onOpen,
}: {
  deal: Deal;
  stage: StageColumn;
  stages: StageColumn[];
  canManage: boolean;
  onMove: (deal: Deal, stageId: string) => Promise<void>;
  onOpen: (deal: Deal) => void;
}) {
  return (
    <article
      draggable={canManage}
      onDragStart={(e) => {
        dragCleanCopy(e);
        e.dataTransfer.setData('text/plain', deal.id);
        e.dataTransfer.effectAllowed = 'move';
      }}
      className={`flex flex-col gap-2 rounded-md border bg-surface p-3 text-sm shadow-sm ${deal.stuck ? 'border-warning ring-2 ring-amber-300/60' : 'border-border'} ${canManage ? 'cursor-grab' : ''}`}
    >
      <button
        type="button"
        onClick={() => onOpen(deal)}
        className="text-left font-semibold hover:underline"
      >
        {deal.title}
      </button>
      {deal.client ? (
        <Link to={`/clients/${deal.client.id}`} className="text-xs text-text-muted hover:underline">
          {deal.client.name}
        </Link>
      ) : null}
      <div className="flex items-center justify-between">
        <span className="text-base font-bold">{rands(deal.value_minor)}</span>
        {deal.owner ? <Avatar name={deal.owner.name} size="sm" /> : null}
      </div>
      <div className="flex flex-wrap items-center gap-2 text-xs">
        {deal.stuck ? (
          <span className="inline-flex items-center gap-1 rounded-full bg-amber-100 px-2 py-0.5 font-semibold text-warning">
            <Flame aria-hidden className="h-3 w-3" /> Quiet {deal.days_quiet} days
          </span>
        ) : (
          <span className="text-text-muted">
            {deal.days_in_stage === 0
              ? 'Moved today'
              : deal.days_in_stage === 1
                ? '1 day here'
                : `${deal.days_in_stage} days here`}
          </span>
        )}
        {deal.expected_close_on ? (
          <span className="text-text-muted">
            Closes {new Date(deal.expected_close_on).toLocaleDateString()}
          </span>
        ) : null}
      </div>
      {canManage ? (
        <label className="sr-only" htmlFor={`move-${deal.id}`}>
          Move {deal.title} to
        </label>
      ) : null}
      {canManage ? (
        <select
          id={`move-${deal.id}`}
          value={stage.id}
          onChange={(e) => void onMove(deal, e.target.value)}
          className="sr-only focus:not-sr-only focus:min-h-9 focus:rounded-md focus:border focus:border-border focus:px-2"
        >
          {stages.map((s) => (
            <option key={s.id} value={s.id}>
              {s.name}
            </option>
          ))}
        </select>
      ) : null}
    </article>
  );
}

function DropZone({ stage, onDrop }: { stage: StageColumn; onDrop: (dealId: string) => void }) {
  const [over, setOver] = useState(false);
  const won = stage.kind === 'won';
  return (
    <div
      onDragOver={(e) => {
        e.preventDefault();
        setOver(true);
      }}
      onDragLeave={() => setOver(false)}
      onDrop={(e) => {
        setOver(false);
        onDrop(e.dataTransfer.getData('text/plain'));
      }}
      className={`flex min-h-32 flex-col items-center justify-center gap-1 rounded-lg border-2 border-dashed p-3 text-center text-sm ${won ? 'border-success text-success' : 'border-danger text-danger'} ${over ? (won ? 'bg-green-50' : 'bg-red-50') : 'bg-surface'}`}
    >
      {won ? (
        <Trophy aria-hidden className="h-6 w-6" />
      ) : (
        <ThumbsDown aria-hidden className="h-6 w-6" />
      )}
      <span className="font-semibold">{stage.name}</span>
      <span className="text-xs">{stage.count} in 30 days</span>
      <span className="text-xs font-semibold">{rands(stage.total_minor)}</span>
      <span className="text-xs text-text-muted">Drop here</span>
    </div>
  );
}

function QuickAdd({
  companyId,
  stageId,
  onDone,
  onAdded,
}: {
  companyId: string;
  stageId: string;
  onDone: () => void;
  onAdded: () => Promise<unknown>;
}) {
  const form = useSubmit();
  async function submit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const data = new FormData(e.currentTarget);
    const ok = await form.run(async () =>
      unwrap(
        await api.POST('/sales/deals', {
          body: {
            company_id: companyId,
            stage_id: stageId,
            title: String(data.get('title') ?? ''),
            value_minor: toMinor(String(data.get('value') ?? '')) ?? 0,
          } as never,
        }),
      ),
    );
    if (ok) {
      onDone();
      await onAdded();
    }
  }
  return (
    <form
      onSubmit={(e) => void submit(e)}
      className="flex flex-col gap-2 rounded-md border border-brand bg-surface p-2 text-sm"
    >
      <input
        name="title"
        aria-label="What is the deal?"
        placeholder="What is the deal?"
        required
        autoFocus
        className="min-h-10 rounded-md border border-border px-2"
      />
      <input
        name="value"
        aria-label="Value (rand)"
        placeholder="Value, e.g. 45 000"
        inputMode="decimal"
        className="min-h-10 rounded-md border border-border px-2"
      />
      <FormMessage message={form.message ?? form.fieldErrors.title} />
      <div className="flex gap-2">
        <Button type="submit" loading={form.busy}>
          Add
        </Button>
        <Button type="button" variant="ghost" onClick={onDone}>
          Cancel
        </Button>
      </div>
    </form>
  );
}

function DealDrawer({
  deal,
  board,
  onClose,
  onChanged,
  onMove,
}: {
  deal: Deal;
  board: Board;
  onClose: () => void;
  onChanged: () => Promise<unknown>;
  onMove: (deal: Deal, stageId: string) => Promise<void>;
}) {
  const keep = useKeepTyping(onClose); // a stray tap outside doesn't lose typing
  const form = useSubmit();
  const won = board.stages.find((s) => s.kind === 'won');
  const lost = board.stages.find((s) => s.kind === 'lost');

  async function save(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const data = new FormData(e.currentTarget);
    const close = String(data.get('expected_close_on') ?? '');
    const ok = await form.run(async () =>
      unwrap(
        await api.PATCH('/sales/deals/{deal}', {
          params: { path: { deal: deal.id } },
          body: {
            title: String(data.get('title') ?? ''),
            value_minor: toMinor(String(data.get('value') ?? '')) ?? 0,
            expected_close_on: close === '' ? null : close,
          } as never,
        }),
      ),
    );
    if (ok) {
      await onChanged();
      onClose();
    }
  }

  return (
    <div
      className="fixed inset-0 z-40 flex justify-end bg-black/30"
      onClick={keep.closeUnlessTyped}
    >
      <aside
        role="dialog"
        {...keep.watch}
        aria-modal="true"
        aria-label={deal.title}
        className="flex h-full w-full max-w-md flex-col gap-4 overflow-y-auto bg-background p-4 shadow-xl"
        onClick={(e) => e.stopPropagation()}
      >
        <header className="flex items-start gap-2">
          <h2 className="flex-1 text-lg font-semibold">{deal.title}</h2>
          <button
            type="button"
            onClick={onClose}
            aria-label="Close"
            className="rounded p-1 hover:bg-surface"
          >
            <X aria-hidden className="h-5 w-5" />
          </button>
        </header>
        {deal.stuck ? (
          <p className="flex items-center gap-2 rounded-md bg-amber-50 p-2 text-sm text-warning">
            <AlarmClock aria-hidden className="h-4 w-4" /> Nothing has happened for{' '}
            {deal.days_quiet} days. A quick call keeps it moving.
          </p>
        ) : null}
        <form onSubmit={(e) => void save(e)} className="flex flex-col gap-3 text-sm">
          <label className="flex flex-col gap-1">
            <span className="font-semibold">What is the deal?</span>
            <input
              name="title"
              defaultValue={deal.title}
              className="min-h-10 rounded-md border border-border px-2"
            />
          </label>
          <label className="flex flex-col gap-1">
            <span className="font-semibold">Value (rand)</span>
            <input
              name="value"
              defaultValue={(deal.value_minor / 100).toString()}
              inputMode="decimal"
              className="min-h-10 rounded-md border border-border px-2"
            />
          </label>
          <label className="flex flex-col gap-1">
            <span className="font-semibold">Expected to close</span>
            <input
              type="date"
              name="expected_close_on"
              defaultValue={deal.expected_close_on ?? ''}
              className="min-h-10 rounded-md border border-border px-2"
            />
          </label>
          <FormMessage message={form.message} />
          <Button type="submit" loading={form.busy} disabled={!board.can_manage}>
            Save
          </Button>
        </form>
        {board.can_manage && deal.status === 'open' ? (
          <div className="flex gap-2">
            {won ? (
              <Button
                type="button"
                variant="secondary"
                className="flex-1"
                onClick={() => void onMove(deal, won.id).then(onClose)}
              >
                <Trophy aria-hidden className="h-4 w-4 text-success" /> Won
              </Button>
            ) : null}
            {lost ? (
              <Button
                type="button"
                variant="secondary"
                className="flex-1"
                onClick={() => void onMove(deal, lost.id).then(onClose)}
              >
                <ThumbsDown aria-hidden className="h-4 w-4 text-danger" /> Lost
              </Button>
            ) : null}
          </div>
        ) : null}
        {deal.status !== 'lost' ? (
          <div className="flex items-center gap-2">
            <StartQuote companyId={deal.company_id} dealId={deal.id} />
          </div>
        ) : null}
        {deal.lost_reason ? (
          <p className="text-sm text-text-muted">Lost because: {deal.lost_reason}</p>
        ) : null}
        {deal.client ? (
          <Link to={`/clients/${deal.client.id}`} className="text-sm text-brand underline">
            Open {deal.client.name}
          </Link>
        ) : null}
      </aside>
    </div>
  );
}

const blank =
  'mx-1 inline-flex w-16 min-h-9 rounded-md border border-dashed border-brand bg-brand/5 px-2 text-center font-semibold text-brand';

function StageEditor({
  board,
  onClose,
  onSaved,
}: {
  board: Board;
  onClose: () => void;
  onSaved: () => Promise<unknown>;
}) {
  const keep = useKeepTyping(onClose); // a stray tap outside doesn't lose typing
  const [stages, setStages] = useState(
    board.stages
      .filter((s) => s.kind === 'open')
      .map((s) => ({
        id: s.id as string | null,
        name: s.name,
        probability: s.probability,
        stuck_after_days: s.stuck_after_days,
        remind_after_days: s.remind_after_days,
      })),
  );
  const form = useSubmit();
  const set = (i: number, patch: Partial<(typeof stages)[number]>) =>
    setStages((list) => list.map((s, j) => (j === i ? { ...s, ...patch } : s)));
  const num = (v: string) => (v.trim() === '' ? null : Math.max(1, Number(v)));

  async function save() {
    const ok = await form.run(async () =>
      unwrap(
        await api.PUT('/sales/stages', { body: { company_id: board.company_id, stages } as never }),
      ),
    );
    if (ok) {
      await onSaved();
      onClose();
    }
  }

  return (
    <div
      className="fixed inset-0 z-40 flex items-start justify-center overflow-y-auto bg-black/30 p-4"
      onClick={keep.closeUnlessTyped}
    >
      <div
        role="dialog"
        {...keep.watch}
        aria-modal="true"
        aria-label="Stages and follow-ups"
        className="w-full max-w-3xl rounded-lg bg-background p-5 shadow-xl"
        onClick={(e) => e.stopPropagation()}
      >
        <h2 className="text-lg font-semibold">Stages and follow-ups</h2>
        <p className="text-sm text-text-muted">
          Each stage reads as a sentence. Change the words in the boxes. Won and Lost always come
          last.
        </p>
        <ol className="mt-4 flex flex-col gap-3">
          {stages.map((s, i) => (
            <li
              key={s.id ?? `new-${i}`}
              className="rounded-lg border border-border bg-surface p-3 text-sm leading-10"
            >
              <span className="mr-2 inline-flex h-6 w-6 items-center justify-center rounded-full bg-brand text-xs font-bold text-brand-contrast">
                {i + 1}
              </span>
              <input
                aria-label={`Stage ${i + 1} name`}
                value={s.name}
                onChange={(e) => set(i, { name: e.target.value })}
                className="mr-1 min-h-9 rounded-md border border-border px-2 font-semibold"
              />
              wins
              <input
                aria-label={`Chance for ${s.name}`}
                value={s.probability}
                onChange={(e) =>
                  set(i, { probability: Math.min(100, Math.max(0, Number(e.target.value) || 0)) })
                }
                className={blank}
                inputMode="numeric"
              />
              % of the time. It counts as stuck after
              <input
                aria-label={`Stuck after for ${s.name}`}
                value={s.stuck_after_days ?? ''}
                placeholder="never"
                onChange={(e) => set(i, { stuck_after_days: num(e.target.value) })}
                className={blank}
                inputMode="numeric"
              />
              quiet days, and the owner is reminded after
              <input
                aria-label={`Remind after for ${s.name}`}
                value={s.remind_after_days ?? ''}
                placeholder="never"
                onChange={(e) => set(i, { remind_after_days: num(e.target.value) })}
                className={blank}
                inputMode="numeric"
              />
              days.
              <span className="float-right flex gap-1">
                <button
                  type="button"
                  aria-label={`Move ${s.name} up`}
                  disabled={i === 0}
                  onClick={() =>
                    setStages((l) => {
                      const c = [...l];
                      [c[i - 1], c[i]] = [c[i]!, c[i - 1]!];
                      return c;
                    })
                  }
                  className="rounded px-2 hover:bg-background disabled:opacity-30"
                >
                  ↑
                </button>
                <button
                  type="button"
                  aria-label={`Move ${s.name} down`}
                  disabled={i === stages.length - 1}
                  onClick={() =>
                    setStages((l) => {
                      const c = [...l];
                      [c[i + 1], c[i]] = [c[i]!, c[i + 1]!];
                      return c;
                    })
                  }
                  className="rounded px-2 hover:bg-background disabled:opacity-30"
                >
                  ↓
                </button>
                <button
                  type="button"
                  aria-label={`Remove ${s.name}`}
                  disabled={stages.length === 1}
                  onClick={() => setStages((l) => l.filter((_, j) => j !== i))}
                  className="rounded px-2 hover:bg-background disabled:opacity-30"
                >
                  ✕
                </button>
              </span>
            </li>
          ))}
        </ol>
        <Button
          type="button"
          variant="ghost"
          className="mt-2"
          onClick={() =>
            setStages((l) => [
              ...l,
              {
                id: null,
                name: 'New stage',
                probability: 50,
                stuck_after_days: 7,
                remind_after_days: null,
              },
            ])
          }
        >
          <Plus aria-hidden className="h-4 w-4" /> Add a stage
        </Button>
        <FormMessage message={form.message} />
        <div className="mt-4 flex justify-end gap-2">
          <Button type="button" variant="ghost" onClick={onClose}>
            Cancel
          </Button>
          <Button type="button" onClick={() => void save()} loading={form.busy}>
            Save stages
          </Button>
        </div>
      </div>
    </div>
  );
}

import { useState } from 'react';
import { dragCleanCopy } from '../../lib/dragImage';
import {
  Award,
  Bug,
  CalendarCheck,
  CheckCircle2,
  ChevronUp,
  Gift,
  CircleSlash,
  Hammer,
  Lightbulb as LightbulbIcon,
  MessageSquareReply,
  Plus,
  Sparkles,
  type LucideIcon,
} from 'lucide-react';
import { useLocation, useSearchParams } from 'react-router';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Avatar, Button, Card, EmptyState } from '../../components/ui';
import { api, unwrap } from '../../lib/api';
import { useSubmit } from '../../lib/forms';
import { getJson } from '../../lib/jobs';
import { FormMessage } from '../auth/AuthLayout';
import {
  statusName,
  type Contributions,
  type FeedbackItem,
  type SimilarItem,
} from '../../lib/feedback';
import { useDebounced } from '../../lib/useDebounced';
import { rand } from '../../lib/plan';
import { Loading } from '../../components/PageState';

const columns: { status: FeedbackItem['status']; tone: string; icon: LucideIcon }[] = [
  { status: 'new', tone: 'bg-sky-500', icon: Sparkles },
  { status: 'planned', tone: 'bg-violet-500', icon: CalendarCheck },
  { status: 'working', tone: 'bg-amber-500', icon: Hammer },
  { status: 'done', tone: 'bg-emerald-500', icon: CheckCircle2 },
  { status: 'declined', tone: 'bg-slate-400', icon: CircleSlash },
];

/**
 * The group's ideas as a board people vote on (Sprint 20E), and issues (yours,
 * or all for group admins). Group admins drag a card to change its status.
 */
export function IdeasPage() {
  // "?new=issue" opens the form straight away (Sprint 27C: from Home's first steps).
  const [params] = useSearchParams();
  const asked = params.get('new');
  const [kind, setKind] = useState<'idea' | 'issue'>(asked === 'issue' ? 'issue' : 'idea');
  const [suggesting, setSuggesting] = useState(asked === 'issue' || asked === 'idea');
  const [dragging, setDragging] = useState<string>();
  const [over, setOver] = useState<string>();
  const queryClient = useQueryClient();
  const list = useQuery({
    queryKey: ['feedback', kind],
    queryFn: () => getJson<{ data: FeedbackItem[]; can_manage: boolean }>(`feedback?kind=${kind}`),
  });
  const reload = () => void queryClient.invalidateQueries({ queryKey: ['feedback'] });
  const items = list.data?.data ?? [];
  const canManage = Boolean(list.data?.can_manage);
  const shown = columns.filter(
    (c) => c.status !== 'declined' || items.some((i) => i.status === 'declined'),
  );

  async function move(id: string, status: FeedbackItem['status']) {
    queryClient.setQueryData<{ data: FeedbackItem[]; can_manage: boolean }>(
      ['feedback', kind],
      (old) =>
        old ? { ...old, data: old.data.map((i) => (i.id === id ? { ...i, status } : i)) } : old,
    );
    await api.PUT('/feedback/{item}', {
      params: { path: { item: id } },
      body: { status } as never,
    });
    reload();
  }

  return (
    <div className="mx-auto flex max-w-7xl flex-col gap-4">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h1 className="text-2xl font-bold">Ideas and issues</h1>
          <p className="max-w-2xl text-sm text-text-muted">
            Everyone in the group can suggest ideas and vote. Issues you report are seen by you and
            the group admins. The Unified Work Hub team reads every one, and gives money off your
            package for ideas we take on and bugs we confirm.
          </p>
        </div>
        <Button onClick={() => setSuggesting((v) => !v)}>
          <Plus aria-hidden className="h-4 w-4" />{' '}
          {kind === 'idea' ? 'Suggest an idea' : 'Report an issue'}
        </Button>
      </div>
      <div role="tablist" className="flex gap-2">
        {(['idea', 'issue'] as const).map((k) => (
          <button
            key={k}
            role="tab"
            aria-selected={kind === k}
            onClick={() => setKind(k)}
            className={`flex items-center gap-2 rounded-md px-3 py-1.5 text-sm font-semibold ${kind === k ? 'bg-brand text-brand-contrast' : 'border border-border'}`}
          >
            {k === 'idea' ? (
              <LightbulbIcon aria-hidden className="h-4 w-4" />
            ) : (
              <Bug aria-hidden className="h-4 w-4" />
            )}
            {k === 'idea' ? 'Ideas' : canManage ? 'Issues' : 'My issues'}
          </button>
        ))}
      </div>
      <YourContributions />
      {suggesting ? (
        <div className="max-w-2xl">
          <FeedbackForm kind={kind} onDone={reload} />
        </div>
      ) : null}
      {list.isLoading ? <Loading /> : null}
      {list.data && items.length === 0 ? (
        <EmptyState
          icon={LightbulbIcon}
          title="Nothing yet"
          message={kind === 'idea' ? 'Be the first to suggest something.' : 'No issues reported.'}
        />
      ) : (
        <div className="grid gap-3 overflow-x-auto pb-2 md:grid-flow-col md:auto-cols-[minmax(15rem,1fr)]">
          {shown.map((col) => {
            const cards = items
              .filter((i) => i.status === col.status)
              .sort((a, b) => b.votes - a.votes);
            return (
              <section
                key={col.status}
                aria-label={statusName[col.status]}
                onDragOver={(e) => {
                  if (!canManage || !dragging) return;
                  e.preventDefault();
                  setOver(col.status);
                }}
                onDragLeave={() => setOver(undefined)}
                onDrop={(e) => {
                  e.preventDefault();
                  setOver(undefined);
                  if (dragging) void move(dragging, col.status);
                  setDragging(undefined);
                }}
                className={`flex min-h-40 flex-col gap-2 rounded-lg p-2 ${over === col.status ? 'bg-brand/10 ring-2 ring-brand' : 'bg-slate-100/70 dark:bg-slate-800/50'}`}
              >
                <h2 className="flex items-center gap-2 px-1 py-1 text-sm font-semibold">
                  <span className={`h-2.5 w-2.5 rounded-full ${col.tone}`} />
                  {statusName[col.status]}
                  <span className="ml-auto rounded-full bg-surface px-2 text-xs text-text-muted">
                    {cards.length}
                  </span>
                </h2>
                <ul className="flex flex-col gap-2">
                  {cards.map((i) => (
                    <Item
                      key={i.id}
                      item={i}
                      canManage={canManage}
                      onChanged={reload}
                      onDragStart={() => setDragging(i.id)}
                      onDragEnd={() => setDragging(undefined)}
                    />
                  ))}
                </ul>
              </section>
            );
          })}
        </div>
      )}
    </div>
  );
}

function Item({
  item,
  canManage,
  onChanged,
  onDragStart,
  onDragEnd,
}: {
  item: FeedbackItem;
  canManage: boolean;
  onChanged: () => void;
  onDragStart: () => void;
  onDragEnd: () => void;
}) {
  const form = useSubmit();
  async function vote() {
    if (
      await form.run(async () =>
        unwrap(await api.POST('/feedback/{item}/vote', { params: { path: { item: item.id } } })),
      )
    )
      onChanged();
  }
  async function answer(status: FeedbackItem['status']) {
    if (
      await form.run(async () =>
        unwrap(
          await api.PUT('/feedback/{item}', {
            params: { path: { item: item.id } },
            body: { status } as never,
          }),
        ),
      )
    )
      onChanged();
  }
  return (
    <li
      draggable={canManage}
      onDragStart={(e) => {
        dragCleanCopy(e);
        onDragStart?.();
      }}
      onDragEnd={onDragEnd}
      className={`flex gap-3 rounded-lg border border-border bg-surface p-3 text-sm shadow-sm ${canManage ? 'cursor-grab active:cursor-grabbing' : ''}`}
    >
      {item.kind === 'idea' ? (
        <button
          type="button"
          aria-pressed={item.voted}
          aria-label={`${item.voted ? 'Take back your vote for' : 'Vote for'} ${item.title}`}
          onClick={() => void vote()}
          className={`flex h-14 w-11 shrink-0 flex-col items-center justify-center rounded-md border font-semibold transition ${item.voted ? 'border-brand bg-brand text-brand-contrast' : 'border-border hover:border-brand'}`}
        >
          <ChevronUp aria-hidden className="h-4 w-4" />
          {item.votes}
        </button>
      ) : null}
      <div className="flex min-w-0 flex-1 flex-col gap-1">
        <span className="font-semibold">{item.title}</span>
        {item.details ? (
          <p className="line-clamp-3 whitespace-pre-wrap text-text-muted">{item.details}</p>
        ) : null}
        <span className="flex items-center gap-1.5 text-xs text-text-muted">
          <Avatar name={item.by ?? ''} size="sm" />
          {item.by ?? 'Someone'}
          {item.created_at
            ? ` · ${new Date(item.created_at).toLocaleDateString('en-ZA', { day: 'numeric', month: 'short' })}`
            : ''}
        </span>
        {item.reward ? (
          <p
            title="Comes off your next invoice on its own"
            className="flex items-center gap-1.5 self-start rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold whitespace-nowrap text-amber-800"
          >
            <Gift aria-hidden className="h-3.5 w-3.5" />
            {rand(item.reward)} reward
          </p>
        ) : null}
        {item.reply ? (
          <p className="flex gap-1.5 rounded-md bg-brand/5 p-2 text-xs">
            <MessageSquareReply aria-hidden className="h-3.5 w-3.5 shrink-0 text-brand" />
            <span>Reply: {item.reply}</span>
          </p>
        ) : null}
        {canManage ? (
          <label className="flex items-center gap-2 text-xs whitespace-nowrap text-text-muted">
            Move to
            <select
              aria-label={`Status of ${item.title}`}
              className="min-h-8 min-w-0 flex-1 rounded-md border border-border bg-surface px-1 text-text"
              value={item.status}
              onChange={(e) => void answer(e.target.value as FeedbackItem['status'])}
            >
              {Object.entries(statusName).map(([k, v]) => (
                <option key={k} value={k}>
                  {v}
                </option>
              ))}
            </select>
          </label>
        ) : null}
        <FormMessage message={form.message} />
      </div>
    </li>
  );
}

/** "Suggest an idea" / "Report an issue": also opened from the guide on any page. */
export function FeedbackForm({
  kind,
  onDone,
  page,
}: {
  kind: 'idea' | 'issue';
  onDone: () => void;
  page?: string;
}) {
  const location = useLocation();
  const form = useSubmit();
  const [title, setTitle] = useState('');
  const [details, setDetails] = useState('');
  const [sent, setSent] = useState(false);
  // Sprint 46B: thank me by name in What's new when it ships. Off unless they tick it.
  const [creditMe, setCreditMe] = useState(false);
  const [voted, setVoted] = useState<string>();
  // Ideas like this one, while you type (Sprint 30C): vote instead of asking twice.
  const query = useDebounced(title.trim(), 350);
  const alike = useQuery({
    queryKey: ['feedback-similar', kind, query],
    queryFn: () =>
      getJson<{ data: SimilarItem[] }>(
        `feedback/similar?kind=${kind}&q=${encodeURIComponent(query)}`,
      ),
    enabled: query.length >= 4,
    staleTime: 30_000,
  });
  const fromServer = (form.problem as { similar?: SimilarItem[] } | undefined)?.similar;
  const similar = fromServer ?? (query.length >= 4 ? (alike.data?.data ?? []) : []);
  const blocked = form.code === 'similar';

  async function send(different = false) {
    const ok = await form.run(async () =>
      unwrap(
        await api.POST('/feedback', {
          body: {
            kind,
            title,
            details: details || null,
            page: page ?? location.pathname,
            different,
            credit_me: creditMe,
          } as never,
        }),
      ),
    );
    if (ok) {
      setTitle('');
      setDetails('');
      setSent(true);
      onDone();
    }
  }

  async function voteFor(item: SimilarItem) {
    const ok = await form.run(async () =>
      unwrap(await api.POST('/feedback/{item}/vote', { params: { path: { item: item.id } } })),
    );
    if (ok) {
      setVoted(item.title);
      setTitle('');
      setDetails('');
      onDone();
    }
  }

  return (
    <Card title={kind === 'idea' ? 'Suggest an idea' : 'Report an issue'}>
      <div className="flex flex-col gap-2 text-sm">
        <input
          aria-label={kind === 'idea' ? 'Your idea' : 'What went wrong?'}
          className="min-h-10 rounded-md border border-border bg-surface px-2"
          value={title}
          onChange={(e) => {
            setTitle(e.target.value);
            setSent(false);
            setVoted(undefined);
          }}
          placeholder={
            kind === 'idea'
              ? 'For example: let me attach a voice note to a job'
              : 'For example: the board doesn’t load on my phone'
          }
        />
        <textarea
          aria-label="More detail (optional)"
          rows={2}
          className="rounded-md border border-border bg-surface p-2"
          value={details}
          onChange={(e) => setDetails(e.target.value)}
          placeholder={
            kind === 'idea' ? 'What would it help you do?' : 'What did you do, and what happened?'
          }
        />
        {similar.length > 0 ? (
          <div
            role="region"
            aria-label="Already asked"
            className="flex flex-col gap-1.5 rounded-md border border-amber-300 bg-amber-50 p-2 dark:border-amber-700 dark:bg-amber-950/40"
          >
            <p className="font-semibold">
              {blocked ? 'Someone asked for this already.' : 'Is it one of these?'}{' '}
              <span className="font-normal text-text-muted">
                {kind === 'idea'
                  ? 'Vote for it and you’ll hear when it ships.'
                  : 'Add your voice to it and you’ll hear when it’s fixed.'}
              </span>
            </p>
            <ul className="flex flex-col gap-1">
              {similar.map((s) => (
                <li key={s.id} className="flex items-center gap-2">
                  <span className="min-w-0 flex-1 truncate">
                    {s.title}{' '}
                    <span className="text-xs text-text-muted">
                      · {statusName[s.status]} · {s.votes} {s.votes === 1 ? 'vote' : 'votes'}
                    </span>
                  </span>
                  <Button variant="secondary" onClick={() => void voteFor(s)}>
                    <ChevronUp aria-hidden className="h-4 w-4" /> That’s mine
                  </Button>
                </li>
              ))}
            </ul>
          </div>
        ) : null}
        <label className="flex items-start gap-2 text-text-muted">
          <input
            type="checkbox"
            className="mt-0.5 h-4 w-4"
            checked={creditMe}
            onChange={(e) => setCreditMe(e.target.checked)}
          />
          <span>
            Thank me by name in What’s new when it ships.{' '}
            <span className="text-xs">
              Only your first name and your workspace’s name are shown.
            </span>
          </span>
        </label>
        {sent ? (
          <p role="status" className="text-success">
            Thank you. {kind === 'idea' ? 'Your idea is on the board.' : 'We’ll look at it.'} You’ll
            hear from us when it moves.
          </p>
        ) : null}
        {voted ? (
          <p role="status" className="text-success">
            Your vote is on “{voted}”. You’ll hear when it moves.
          </p>
        ) : null}
        {blocked ? null : <FormMessage message={form.message ?? form.fieldErrors.title} />}
        <Button
          className="self-start"
          variant={similar.length > 0 ? 'secondary' : 'primary'}
          disabled={title.trim().length < 4}
          loading={form.busy}
          onClick={() => void send(similar.length > 0)}
        >
          {similar.length > 0
            ? 'Mine is different, send it'
            : kind === 'idea'
              ? 'Suggest it'
              : 'Report it'}
        </Button>
      </div>
    </Card>
  );
}

/**
 * What you've given and got back (Sprint 46B): counts, the money off you
 * earned, and badges. Earned ones are bright; the rest say how to earn them.
 */
function YourContributions() {
  const mine = useQuery({
    queryKey: ['feedback', 'mine'],
    queryFn: () => getJson<{ data: Contributions }>('feedback/mine'),
  });
  const c = mine.data?.data;
  if (!c || c.counts.shared === 0) return null;
  const earned = c.badges.filter((b) => b.earned).length;
  return (
    <section
      aria-label="Your contributions"
      className="flex flex-col gap-3 rounded-lg border border-border bg-surface p-3 text-sm md:flex-row md:items-center"
    >
      <dl className="grid shrink-0 grid-cols-4 gap-3 text-center md:w-96">
        {[
          ['Shared', c.counts.shared],
          ['Taken on', c.counts.taken_on],
          ['Shipped', c.counts.shipped],
          ['Earned', rand(c.rewards_minor)],
        ].map(([label, value]) => (
          <div key={label} className="flex flex-col">
            <dt className="text-xs text-text-muted">{label}</dt>
            <dd className="text-lg font-bold">{value}</dd>
          </div>
        ))}
      </dl>
      <div className="min-w-0 flex-1">
        <p className="mb-1.5 text-xs text-text-muted">
          Your badges · {earned} of {c.badges.length}
          {c.credited > 0
            ? ` · thanked by name in What’s new ${c.credited === 1 ? 'once' : `${c.credited} times`}`
            : ''}
        </p>
        <ul className="flex flex-wrap gap-1.5">
          {c.badges.map((b) => (
            <li
              key={b.key}
              title={b.why}
              className={`flex items-center gap-1 rounded-full px-2.5 py-1 text-xs font-semibold ${b.earned ? 'bg-amber-100 text-amber-900 dark:bg-amber-900/50 dark:text-amber-100' : 'border border-dashed border-border text-text-muted'}`}
            >
              <Award aria-hidden className="h-3.5 w-3.5" />
              {b.name}
              <span className="sr-only">{b.earned ? ', earned' : `, not yet: ${b.why}`}</span>
            </li>
          ))}
        </ul>
      </div>
    </section>
  );
}

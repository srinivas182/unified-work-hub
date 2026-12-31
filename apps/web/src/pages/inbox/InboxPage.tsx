import { Fragment, useEffect, useState } from 'react';
import { ModuleKpis } from '../../components/ModuleKpis';
import {
  BriefcaseBusiness,
  CheckCheck,
  Inbox as InboxIcon,
  Mail,
  MessageCircle,
  UserCheck,
  Keyboard,
  PenSquare,
  X,
} from 'lucide-react';
import { Link, useNavigate, useParams } from 'react-router';
import { useInfiniteQuery, useQueryClient } from '@tanstack/react-query';
import { Avatar, Button, EmptyState } from '../../components/ui';
import { api } from '../../lib/api';
import { getJson } from '../../lib/jobs';
import {
  inboxQuery,
  statusLabel,
  useMailboxes,
  when,
  who,
  type ConversationSummary,
  type InboxFilters,
} from '../../lib/inbox';
import { companiesWhere, useCan } from '../../lib/permissions';
import { useMe } from '../../lib/api';
import { useLiveChannel } from '../../lib/realtime';
import { ConversationView } from './ConversationView';
import { NewEmail } from './NewEmail';

const selectClass = 'min-h-10 rounded-md border border-border bg-surface px-2 text-sm';
const views: { key: InboxFilters['view']; label: string }[] = [
  { key: 'all', label: 'All' },
  { key: 'mine', label: 'Mine' },
  { key: 'unassigned', label: 'Nobody yet' },
];

/** The shared inbox: list on the left, the open email on the right. */
export function InboxPage() {
  const { conversationId } = useParams();
  const [filters, setFilters] = useState<InboxFilters>({ view: 'all', status: 'open' });
  const [composing, setComposing] = useState(false);
  const canReply = useCan('inbox.conversation.reply');
  const mailboxes = useMailboxes();
  const canManage = useCan('inbox.mailbox.manage');
  const list = useInfiniteQuery({
    queryKey: ['inbox', filters],
    queryFn: ({ pageParam }) =>
      getJson<{ data: ConversationSummary[]; next_cursor: string | null }>(
        `inbox/conversations?${inboxQuery(filters)}${pageParam ? `&cursor=${encodeURIComponent(pageParam)}` : ''}`,
      ),
    initialPageParam: '',
    getNextPageParam: (last) => last.next_cursor ?? undefined,
    refetchInterval: 30_000,
  });
  const items = list.data?.pages.flatMap((p) => p.data) ?? [];
  const me = useMe();
  const queryClient = useQueryClient();
  const companies = companiesWhere(me.data, 'inbox.conversation.view');
  const groupWide = Boolean(
    me.data?.permissions?.owner || me.data?.permissions?.group.includes('inbox.conversation.view'),
  );
  const noMailboxes = mailboxes.data?.data.length === 0;

  const refresh = (payload: Record<string, string>) => {
    void queryClient.invalidateQueries({ queryKey: ['inbox'] });
    if (payload.conversation_id)
      void queryClient.invalidateQueries({ queryKey: ['conversation', payload.conversation_id] });
  };

  /** One-click actions on a row (Sprint 20B): take it, make a job, close it. */
  async function quick(c: ConversationSummary, action: 'mine' | 'job' | 'close') {
    if (action === 'job') {
      await api.POST('/inbox/conversations/{conversation}/job', {
        params: { path: { conversation: c.id } },
        body: {} as never,
      });
    } else {
      await api.PATCH('/inbox/conversations/{conversation}', {
        params: { path: { conversation: c.id } },
        body: (action === 'mine'
          ? { assignee_id: me.data?.user.id }
          : { status: 'closed' }) as never,
      });
    }
    await queryClient.invalidateQueries({ queryKey: ['inbox'] });
  }

  const navigate = useNavigate();
  const [help, setHelp] = useState(false);
  const current = items.find((c) => c.id === conversationId);

  // Keyboard shortcuts, like an email app: j/k next and previous, e done,
  // a give to me, r reply, ? help. Ignored while typing.
  useEffect(() => {
    function onKey(event: globalThis.KeyboardEvent) {
      const t = event.target as HTMLElement | null;
      if (event.ctrlKey || event.metaKey || event.altKey) return;
      if (t && (t.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(t.tagName))) return;
      const index = items.findIndex((c) => c.id === conversationId);
      const go = (i: number) => {
        const target = items[Math.max(0, Math.min(items.length - 1, i))];
        if (target) navigate(`/inbox/${target.id}`);
      };
      if (event.key === 'j') go(index + 1);
      else if (event.key === 'k') go(index - 1);
      else if (event.key === 'e' && current) void quick(current, 'close');
      else if (event.key === 'a' && current && !current.assignee) void quick(current, 'mine');
      else if (event.key === 'r') document.getElementById('reply')?.focus();
      else if (event.key === '?') setHelp((h) => !h);
      else return;
      event.preventDefault();
    }
    window.addEventListener('keydown', onKey);
    return () => {
      window.removeEventListener('keydown', onKey);
    };
  });

  return (
    <div
      data-fill=""
      className="grid min-h-0 flex-1 content-start gap-4 lg:grid-cols-[24rem_1fr] lg:grid-rows-[auto_minmax(0,1fr)]"
    >
      <div className="lg:col-span-2">
        <ModuleKpis module="inbox" title="Inbox at a glance" compact />
      </div>
      {help ? (
        <div
          role="dialog"
          aria-label="Keyboard shortcuts"
          className="fixed right-6 bottom-24 z-40 w-72 rounded-lg border border-border bg-surface p-4 text-sm shadow-xl"
        >
          <div className="mb-2 flex items-center justify-between">
            <span className="font-semibold">Keyboard shortcuts</span>
            <button type="button" aria-label="Close" onClick={() => setHelp(false)}>
              <X aria-hidden className="h-4 w-4" />
            </button>
          </div>
          <dl className="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1.5">
            {[
              ['j / k', 'Next / previous'],
              ['r', 'Reply'],
              ['/', 'Saved reply (in the reply box)'],
              ['Ctrl+Enter', 'Send'],
              ['a', 'Give to me'],
              ['e', 'Mark as done'],
              ['?', 'Show or hide this'],
            ].map(([k, v]) => (
              <Fragment key={k}>
                <dt>
                  <kbd className="rounded border border-border bg-background px-1.5 font-mono text-xs">
                    {k}
                  </kbd>
                </dt>
                <dd className="text-text-muted">{v}</dd>
              </Fragment>
            ))}
          </dl>
        </div>
      ) : null}
      {companies.map((id) => (
        <LiveInbox key={id} channel={`inbox.${id}`} onChange={refresh} />
      ))}
      {groupWide ? <LiveInbox channel="inbox.group" onChange={refresh} /> : null}
      <section
        aria-label="Emails"
        className={`flex flex-col gap-3 ${conversationId ? 'hidden lg:flex' : ''}`}
      >
        <div className="flex items-center justify-between">
          <h1 className="text-2xl font-bold">Inbox</h1>
          <button
            type="button"
            onClick={() => setHelp((h) => !h)}
            className="ml-auto mr-3 flex items-center gap-1 text-xs text-text-muted hover:text-text"
            title="Keyboard shortcuts"
          >
            <Keyboard aria-hidden className="h-4 w-4" /> Shortcuts
          </button>
          {canManage ? (
            <Link to="/settings/inbox" className="mr-3 text-sm underline">
              Mailboxes
            </Link>
          ) : null}
          {canReply ? (
            <Button type="button" onClick={() => setComposing(true)}>
              <PenSquare aria-hidden className="h-4 w-4" /> New email
            </Button>
          ) : null}
        </div>
        {composing ? (
          <NewEmail mailboxes={mailboxes.data?.data ?? []} onClose={() => setComposing(false)} />
        ) : null}
        <div role="tablist" aria-label="Whose emails" className="flex gap-1">
          {views.map((v) => (
            <button
              key={v.key}
              role="tab"
              aria-selected={filters.view === v.key}
              className={`min-h-10 rounded-md px-3 text-sm ${filters.view === v.key ? 'bg-brand text-brand-contrast' : 'border border-border'}`}
              onClick={() => setFilters({ ...filters, view: v.key })}
            >
              {v.label}
            </button>
          ))}
        </div>
        <div className="flex flex-wrap gap-2">
          <select
            aria-label="Status"
            className={selectClass}
            value={filters.status}
            onChange={(e) =>
              setFilters({ ...filters, status: e.currentTarget.value as InboxFilters['status'] })
            }
          >
            <option value="open">Open</option>
            <option value="waiting">Waiting for them</option>
            <option value="closed">Done</option>
            <option value="any">Everything</option>
            <option value="spam">Possible spam</option>
          </select>
          {(mailboxes.data?.data.length ?? 0) > 1 ? (
            <select
              aria-label="Mailbox"
              className={selectClass}
              value={filters.mailbox_id ?? ''}
              onChange={(e) => {
                const { mailbox_id: _drop, ...rest } = filters;
                setFilters(
                  e.currentTarget.value ? { ...rest, mailbox_id: e.currentTarget.value } : rest,
                );
              }}
            >
              <option value="">All mailboxes</option>
              {mailboxes.data?.data.map((m) => (
                <option key={m.id} value={m.id}>
                  {m.name}
                </option>
              ))}
            </select>
          ) : null}
          <input
            type="search"
            aria-label="Search emails"
            placeholder="Search subject or sender"
            className="min-h-10 flex-1 rounded-md border border-border bg-surface px-2 text-sm"
            onChange={(e) => {
              const q = e.currentTarget.value.trim();
              const { q: _drop, ...rest } = filters;
              setFilters(q ? { ...rest, q } : rest);
            }}
          />
        </div>

        {noMailboxes ? (
          <EmptyState
            icon={InboxIcon}
            title="No mailboxes yet"
            message="Add a forwarding address or connect Microsoft 365 or Google, and customer emails land here for the whole team."
            action={
              canManage ? (
                <Link to="/settings/inbox">
                  <Button>Add a mailbox</Button>
                </Link>
              ) : undefined
            }
          />
        ) : items.length === 0 && !list.isLoading ? (
          <EmptyState
            icon={InboxIcon}
            title="All caught up"
            message="No emails match. New ones show up here by themselves."
          />
        ) : (
          <ul className="flex flex-col divide-y divide-border rounded-lg border border-border bg-surface">
            {items.map((c) => (
              <li key={c.id} className="group relative">
                <Link
                  to={`/inbox/${c.id}`}
                  aria-current={c.id === conversationId ? 'page' : undefined}
                  className={`flex gap-3 px-3 py-2.5 ${c.id === conversationId ? 'bg-brand/5' : 'hover:bg-surface-muted'}`}
                >
                  <span className="relative">
                    <Avatar name={who(c.contact)} />
                    <span
                      aria-label={c.channel === 'whatsapp' ? 'WhatsApp' : 'Email'}
                      className={`absolute -right-1 -bottom-1 flex h-4 w-4 items-center justify-center rounded-full ring-2 ring-surface ${c.channel === 'whatsapp' ? 'bg-green-500' : 'bg-sky-500'}`}
                    >
                      {c.channel === 'whatsapp' ? (
                        <MessageCircle aria-hidden className="h-2.5 w-2.5 text-white" />
                      ) : (
                        <Mail aria-hidden className="h-2.5 w-2.5 text-white" />
                      )}
                    </span>
                  </span>
                  <span className="flex min-w-0 flex-1 flex-col gap-0.5">
                    <span className="flex justify-between gap-2 text-sm">
                      <span
                        className={`truncate ${c.status === 'open' ? 'font-bold' : 'font-medium'}`}
                      >
                        {who(c.contact)}
                      </span>
                      <span className="shrink-0 text-xs text-text-muted">
                        {when(c.last_message_at)}
                      </span>
                    </span>
                    <span className="truncate text-sm">{c.subject}</span>
                    {c.snippet ? (
                      <span className="truncate text-xs text-text-muted">
                        {c.last_from_us ? 'You: ' : ''}
                        {c.snippet}
                      </span>
                    ) : null}
                    <span className="mt-0.5 flex flex-wrap items-center gap-1.5 text-[11px]">
                      <span className="rounded-full bg-background px-1.5 py-0.5 text-text-muted">
                        {statusLabel[c.status]}
                      </span>
                      {c.assignee ? (
                        <span className="flex items-center gap-1 text-text-muted">
                          <Avatar name={c.assignee.name ?? ''} size="sm" />
                        </span>
                      ) : (
                        <span className="rounded-full bg-amber-50 px-1.5 py-0.5 font-semibold text-amber-800">
                          Nobody yet
                        </span>
                      )}
                      {c.job_id ? (
                        <span className="rounded-full bg-brand/10 px-1.5 py-0.5 text-brand">
                          Job
                        </span>
                      ) : null}
                      {c.message_count > 1 ? (
                        <span className="text-text-muted">{c.message_count} messages</span>
                      ) : null}
                    </span>
                  </span>
                </Link>
                <span className="absolute top-2 right-2 hidden gap-1 rounded-md border border-border bg-surface p-0.5 shadow-sm group-focus-within:flex group-hover:flex">
                  {!c.assignee ? (
                    <button
                      type="button"
                      aria-label={`Give “${c.subject}” to me`}
                      title="Give to me"
                      onClick={() => void quick(c, 'mine')}
                      className="flex h-7 w-7 items-center justify-center rounded hover:bg-background"
                    >
                      <UserCheck aria-hidden className="h-4 w-4" />
                    </button>
                  ) : null}
                  {!c.job_id ? (
                    <button
                      type="button"
                      aria-label={`Make a job from “${c.subject}”`}
                      title="Make a job"
                      onClick={() => void quick(c, 'job')}
                      className="flex h-7 w-7 items-center justify-center rounded hover:bg-background"
                    >
                      <BriefcaseBusiness aria-hidden className="h-4 w-4" />
                    </button>
                  ) : null}
                  {c.status !== 'closed' ? (
                    <button
                      type="button"
                      aria-label={`Close “${c.subject}”`}
                      title="Close"
                      onClick={() => void quick(c, 'close')}
                      className="flex h-7 w-7 items-center justify-center rounded hover:bg-background"
                    >
                      <CheckCheck aria-hidden className="h-4 w-4" />
                    </button>
                  ) : null}
                </span>
              </li>
            ))}
          </ul>
        )}
        {list.hasNextPage ? (
          <Button
            variant="secondary"
            onClick={() => void list.fetchNextPage()}
            disabled={list.isFetchingNextPage}
          >
            Show more
          </Button>
        ) : null}
      </section>

      <section
        aria-label="Email"
        className={conversationId ? '' : 'hidden lg:flex lg:flex-col lg:*:flex-1'}
      >
        {conversationId ? (
          <ConversationView id={conversationId} />
        ) : (
          <EmptyState
            icon={InboxIcon}
            title="Pick an email"
            message="Choose an email on the left to read it, reply or turn it into a job."
          />
        )}
      </section>
    </div>
  );
}

/** Subscribes to one inbox's live updates (renders nothing). */
function LiveInbox({
  channel,
  onChange,
}: {
  channel: string;
  onChange: (p: Record<string, string>) => void;
}) {
  useLiveChannel(channel, 'conversation.changed', onChange);
  return null;
}

import { useState } from 'react';
import { Inbox as InboxIcon } from 'lucide-react';
import { Link, useParams } from 'react-router';
import { useInfiniteQuery, useQueryClient } from '@tanstack/react-query';
import { Button, EmptyState } from '../../components/ui';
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

  return (
    <div className="grid h-full gap-4 lg:grid-cols-[22rem_1fr]">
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
          {canManage ? (
            <Link to="/settings/inbox" className="text-sm underline">
              Mailboxes
            </Link>
          ) : null}
        </div>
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
              <li key={c.id}>
                <Link
                  to={`/inbox/${c.id}`}
                  aria-current={c.id === conversationId ? 'page' : undefined}
                  className={`flex flex-col gap-0.5 px-3 py-2 ${c.id === conversationId ? 'bg-background' : 'hover:bg-surface-muted'}`}
                >
                  <span className="flex justify-between gap-2 text-sm">
                    <span className="truncate font-semibold">{who(c.contact)}</span>
                    <span className="shrink-0 text-xs text-text-muted">
                      {when(c.last_message_at)}
                    </span>
                  </span>
                  <span className="truncate text-sm">{c.subject}</span>
                  <span className="flex gap-2 text-xs text-text-muted">
                    <span>{statusLabel[c.status]}</span>
                    <span>· {c.assignee ? c.assignee.name : 'Nobody yet'}</span>
                    {c.job_id ? <span>· Job</span> : null}
                    {c.message_count > 1 ? <span>· {c.message_count}</span> : null}
                  </span>
                </Link>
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

      <section aria-label="Email" className={conversationId ? '' : 'hidden lg:block'}>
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

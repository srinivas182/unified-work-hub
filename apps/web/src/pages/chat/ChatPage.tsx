import { useEffect, useRef, useState, type FormEvent } from 'react';
import { MessageCircle as MessageCircleIcon } from 'lucide-react';
import { Link, useNavigate, useParams } from 'react-router';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Button, EmptyState } from '../../components/ui';
import { api, unwrap, useMe } from '../../lib/api';
import type { ChatMessage, ChatRoom } from '../../lib/chat';
import { useSubmit } from '../../lib/forms';
import { getJson, splitMentions } from '../../lib/jobs';
import { useLiveChannel } from '../../lib/realtime';
import { FormMessage } from '../auth/AuthLayout';

/** Team chat: your chats on the left, the open chat on the right. */
export function ChatPage() {
  const { roomId } = useParams();
  const me = useMe();
  const queryClient = useQueryClient();
  const navigate = useNavigate();
  const [starting, setStarting] = useState(false);
  const rooms = useQuery({
    queryKey: ['chat-rooms'],
    queryFn: async () => (await getJson<{ data: ChatRoom[] }>('chat/rooms')).data,
    refetchInterval: 30_000,
  });
  const live = useLiveChannel(me.data ? `user.${me.data.user.id}` : null, 'chat.message', (p) => {
    void queryClient.invalidateQueries({ queryKey: ['chat-rooms'] });
    if (p.room_id) void queryClient.invalidateQueries({ queryKey: ['chat-messages', p.room_id] });
  });

  return (
    <div className="grid h-full gap-4 lg:grid-cols-[18rem_1fr]">
      <section
        aria-label="Chats"
        className={`flex flex-col gap-3 ${roomId ? 'hidden lg:flex' : ''}`}
      >
        <div className="flex items-center justify-between">
          <h1 className="text-2xl font-bold">Chat</h1>
          <Button variant="secondary" onClick={() => setStarting(!starting)}>
            New chat
          </Button>
        </div>
        {starting ? (
          <NewChat
            onStarted={(id) => {
              setStarting(false);
              void queryClient.invalidateQueries({ queryKey: ['chat-rooms'] });
              void navigate(`/chat/${id}`);
            }}
          />
        ) : null}
        {rooms.data?.length === 0 ? (
          <EmptyState
            icon={MessageCircleIcon}
            title="No chats yet"
            message="Start a chat with someone on your team, or a group chat for a project or a site visit."
          />
        ) : (
          <ul className="flex flex-col divide-y divide-border rounded-lg border border-border bg-surface">
            {rooms.data?.map((r) => (
              <li key={r.id}>
                <Link
                  to={`/chat/${r.id}`}
                  aria-current={r.id === roomId ? 'page' : undefined}
                  className={`flex items-center justify-between gap-2 px-3 py-2 text-sm ${r.id === roomId ? 'bg-background' : ''}`}
                >
                  <span className="truncate">
                    {r.kind === 'group' ? '# ' : ''}
                    {r.name}
                    {r.muted ? <span className="text-text-muted"> · muted</span> : null}
                  </span>
                  {r.unread > 0 ? (
                    <span
                      aria-label={`${r.unread} unread`}
                      className="rounded-full bg-brand px-2 text-xs font-bold text-brand-contrast"
                    >
                      {r.unread}
                    </span>
                  ) : null}
                </Link>
              </li>
            ))}
          </ul>
        )}
      </section>
      <section aria-label="Messages" className={roomId ? '' : 'hidden lg:block'}>
        {roomId ? (
          <Room id={roomId} room={rooms.data?.find((r) => r.id === roomId)} live={live} />
        ) : (
          <EmptyState
            icon={MessageCircleIcon}
            title="Pick a chat"
            message="Choose a chat on the left, or start a new one."
          />
        )}
      </section>
    </div>
  );
}

function NewChat({ onStarted }: { onStarted: (id: string) => void }) {
  const form = useSubmit();
  const [picked, setPicked] = useState<string[]>([]);
  const [name, setName] = useState('');
  const people = useQuery({
    queryKey: ['chat-people'],
    queryFn: async () =>
      (await getJson<{ data: { id: string; name: string }[] }>('chat/people')).data,
  });

  async function start(e: FormEvent) {
    e.preventDefault();
    const body =
      picked.length === 1 && name.trim() === ''
        ? { kind: 'direct', user_id: picked[0] }
        : { kind: 'group', name: name.trim() || 'Group chat', member_ids: picked };
    const result = await form.run(async () =>
      unwrap(await api.POST('/chat/rooms', { body: body as never })),
    );
    const id = (result as { data?: { id: string } } | undefined)?.data?.id;
    if (id) onStarted(id);
  }

  return (
    <form
      onSubmit={(e) => void start(e)}
      className="flex flex-col gap-2 rounded-lg border border-border bg-surface p-3"
    >
      <fieldset className="flex max-h-48 flex-col gap-1 overflow-y-auto">
        <legend className="mb-1 text-sm font-semibold">Who?</legend>
        {people.data?.map((p) => (
          <label key={p.id} className="flex items-center gap-2 text-sm">
            <input
              type="checkbox"
              checked={picked.includes(p.id)}
              onChange={(e) =>
                setPicked(
                  e.currentTarget.checked ? [...picked, p.id] : picked.filter((x) => x !== p.id),
                )
              }
            />
            {p.name}
          </label>
        ))}
      </fieldset>
      {picked.length > 1 ? (
        <input
          aria-label="Group name"
          placeholder="Name the group, e.g. Site visit Soweto"
          value={name}
          onChange={(e) => setName(e.currentTarget.value)}
          className="min-h-10 rounded-md border border-border bg-surface px-2 text-sm"
        />
      ) : null}
      <FormMessage message={form.message} />
      <Button type="submit" disabled={picked.length === 0} loading={form.busy}>
        {picked.length > 1 ? 'Start group chat' : 'Start chat'}
      </Button>
    </form>
  );
}

function Room({ id, room, live }: { id: string; room: ChatRoom | undefined; live: boolean }) {
  const queryClient = useQueryClient();
  const form = useSubmit();
  const [text, setText] = useState('');
  const end = useRef<HTMLDivElement>(null);
  const messages = useQuery({
    queryKey: ['chat-messages', id],
    queryFn: async () => (await getJson<{ data: ChatMessage[] }>(`chat/rooms/${id}/messages`)).data,
    refetchInterval: live ? false : 15_000,
  });
  const names = Object.fromEntries(
    (room?.members ?? []).map((m) => [m.id, m.name ?? 'Former colleague']),
  );

  useEffect(() => {
    if (!messages.data) return;
    end.current?.scrollIntoView?.({ block: 'end' });
    void api
      .POST('/chat/rooms/{room}/read', { params: { path: { room: id } } })
      .then(() => queryClient.invalidateQueries({ queryKey: ['chat-rooms'] }));
  }, [messages.data, id, queryClient]);

  async function send(e: FormEvent) {
    e.preventDefault();
    const body = text.trim();
    if (!body) return;
    const ok = await form.run(async () =>
      unwrap(
        await api.POST('/chat/rooms/{room}/messages', {
          params: { path: { room: id } },
          body: { body } as never,
        }),
      ),
    );
    if (ok) {
      setText('');
      await queryClient.invalidateQueries({ queryKey: ['chat-messages', id] });
    }
  }

  async function mute() {
    await api.PATCH('/chat/rooms/{room}', {
      params: { path: { room: id } },
      body: { muted: !room?.muted } as never,
    });
    await queryClient.invalidateQueries({ queryKey: ['chat-rooms'] });
  }

  return (
    <div className="flex h-full flex-col gap-3">
      <div className="flex items-center justify-between">
        <div>
          <Link to="/chat" className="text-sm underline lg:hidden">
            All chats
          </Link>
          <h2 className="text-xl font-bold">{room?.name ?? 'Chat'}</h2>
          {room?.kind === 'group' ? (
            <p className="text-xs text-text-muted">{room.members.map((m) => m.name).join(', ')}</p>
          ) : null}
        </div>
        {room ? (
          <Button variant="ghost" onClick={() => void mute()}>
            {room.muted ? 'Unmute' : 'Mute'}
          </Button>
        ) : null}
      </div>
      <ol className="flex flex-1 flex-col gap-2 overflow-y-auto rounded-lg border border-border bg-surface p-3">
        {messages.data?.map((m) => (
          <li key={m.id} className={`flex flex-col ${m.mine ? 'items-end' : 'items-start'}`}>
            <span className="text-xs text-text-muted">
              {m.mine ? 'You' : names[m.author_id]} ·{' '}
              {m.created_at
                ? new Date(m.created_at).toLocaleTimeString('en-ZA', {
                    hour: '2-digit',
                    minute: '2-digit',
                  })
                : ''}
              {m.edited ? ' · edited' : ''}
            </span>
            <p
              className={`max-w-prose whitespace-pre-wrap rounded-lg px-3 py-2 text-sm ${m.mine ? 'bg-brand text-brand-contrast' : 'bg-background'}`}
            >
              {m.deleted
                ? 'Message removed'
                : splitMentions(m.body ?? '').map((part, i) =>
                    part.mention ? (
                      <strong key={i}>{part.text}</strong>
                    ) : (
                      <span key={i}>{part.text}</span>
                    ),
                  )}
            </p>
          </li>
        ))}
        <div ref={end} />
      </ol>
      <form onSubmit={(e) => void send(e)} className="flex gap-2">
        <input
          aria-label="Message"
          placeholder="Write a message"
          value={text}
          onChange={(e) => setText(e.currentTarget.value)}
          className="min-h-11 flex-1 rounded-md border border-border bg-surface px-3 text-sm"
        />
        <Button type="submit" loading={form.busy} disabled={!text.trim()}>
          Send
        </Button>
      </form>
      <FormMessage message={form.message} />
    </div>
  );
}

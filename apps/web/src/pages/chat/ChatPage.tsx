import { Fragment, useEffect, useRef, useState, type FormEvent, type KeyboardEvent } from 'react';
import {
  ArrowLeft,
  Bell,
  BellOff,
  Check,
  CheckCheck,
  MessageCircle as MessageCircleIcon,
  Pencil,
  Reply,
  SendHorizontal,
  SmilePlus,
  Trash2,
  Users,
  X,
} from 'lucide-react';
import { Link, useNavigate, useParams } from 'react-router';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Avatar, AvatarStack, Button, EmptyState } from '../../components/ui';
import { api, unwrap, useMe } from '../../lib/api';
import {
  dayLabel,
  listTime,
  QUICK_REACTIONS,
  type ChatMessage,
  type ChatRoom,
} from '../../lib/chat';
import { useSubmit } from '../../lib/forms';
import { getJson, splitMentions } from '../../lib/jobs';
import { useLiveChannel } from '../../lib/realtime';
import { FormMessage } from '../auth/AuthLayout';
import { confirmAction } from '../../lib/confirm';
import { Loading } from '../../components/PageState';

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
    <div data-fill="" className="grid min-h-0 flex-1 gap-4 lg:grid-cols-[18rem_1fr]">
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
        {rooms.isLoading ? <Loading /> : null}
        {rooms.data?.length === 0 ? (
          <EmptyState
            icon={MessageCircleIcon}
            title="No chats yet"
            message="Start a chat with someone on your team, or a group chat for a project or a site visit."
          />
        ) : (
          <ul className="flex flex-col overflow-hidden rounded-lg border border-border bg-surface">
            {rooms.data?.map((r) => (
              <li key={r.id} className="border-b border-border last:border-b-0">
                <Link
                  to={`/chat/${r.id}`}
                  aria-current={r.id === roomId ? 'page' : undefined}
                  className={`flex items-center gap-3 px-3 py-2.5 text-sm hover:bg-background ${r.id === roomId ? 'bg-brand/5' : ''}`}
                >
                  {r.kind === 'group' ? (
                    <span className="grid h-10 w-10 shrink-0 place-items-center rounded-full bg-slate-200 text-slate-600">
                      <Users aria-hidden className="h-5 w-5" />
                    </span>
                  ) : (
                    <Avatar name={r.name ?? ''} />
                  )}
                  <span className="min-w-0 flex-1">
                    <span className="flex items-baseline justify-between gap-2">
                      <span className={`truncate ${r.unread > 0 ? 'font-bold' : 'font-semibold'}`}>
                        {r.name}
                      </span>
                      <span
                        className={`shrink-0 text-xs ${r.unread > 0 ? 'font-semibold text-brand' : 'text-text-muted'}`}
                      >
                        {listTime(r.last_message?.at ?? r.last_message_at)}
                      </span>
                    </span>
                    <span className="flex items-center justify-between gap-2">
                      <span className="truncate text-xs text-text-muted">
                        {r.last_message
                          ? `${r.last_message.mine ? 'You: ' : r.kind === 'group' && r.last_message.author ? `${r.last_message.author.split(' ')[0]}: ` : ''}${r.last_message.body}`
                          : 'No messages yet'}
                      </span>
                      <span className="flex shrink-0 items-center gap-1">
                        {r.muted ? (
                          <BellOff aria-label="Muted" className="h-3.5 w-3.5 text-text-muted" />
                        ) : null}
                        {r.unread > 0 ? (
                          <span
                            aria-label={`${r.unread} unread`}
                            className="grid h-5 min-w-5 place-items-center rounded-full bg-brand px-1.5 text-[11px] font-bold text-brand-contrast"
                          >
                            {r.unread}
                          </span>
                        ) : null}
                      </span>
                    </span>
                  </span>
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
  const [replyTo, setReplyTo] = useState<ChatMessage>();
  const [editing, setEditing] = useState<ChatMessage>();
  const [picker, setPicker] = useState<string>();
  const end = useRef<HTMLDivElement>(null);
  const box = useRef<HTMLTextAreaElement>(null);
  const messages = useQuery({
    queryKey: ['chat-messages', id],
    queryFn: async () =>
      getJson<{ data: ChatMessage[]; reads?: { user_id: string; last_read_at: string }[] }>(
        `chat/rooms/${id}/messages`,
      ),
    refetchInterval: live ? false : 15_000,
  });
  const list = messages.data?.data;
  const reads = messages.data?.reads ?? [];
  const names = Object.fromEntries(
    (room?.members ?? []).map((m) => [m.id, m.name ?? 'Former colleague']),
  );
  const others = Math.max(1, (room?.members.length ?? 2) - 1);

  useEffect(() => {
    if (!list) return;
    end.current?.scrollIntoView?.({ block: 'end' });
    void api
      .POST('/chat/rooms/{room}/read', { params: { path: { room: id } } })
      .then(() => queryClient.invalidateQueries({ queryKey: ['chat-rooms'] }));
  }, [list, id, queryClient]);

  const refresh = () => queryClient.invalidateQueries({ queryKey: ['chat-messages', id] });

  async function send(e?: FormEvent) {
    e?.preventDefault();
    const body = text.trim();
    if (!body) return;
    const ok = await form.run(async () =>
      editing
        ? unwrap(
            await api.PATCH('/chat/messages/{message}', {
              params: { path: { message: editing.id } },
              body: { body } as never,
            }),
          )
        : unwrap(
            await api.POST('/chat/rooms/{room}/messages', {
              params: { path: { room: id } },
              body: { body, ...(replyTo ? { reply_to_id: replyTo.id } : {}) } as never,
            }),
          ),
    );
    if (ok) {
      setText('');
      setReplyTo(undefined);
      setEditing(undefined);
      await refresh();
    }
  }

  function onKey(event: KeyboardEvent<HTMLTextAreaElement>) {
    if (event.key === 'Enter' && !event.shiftKey) {
      event.preventDefault();
      void send();
    } else if (event.key === 'Escape') {
      setReplyTo(undefined);
      setEditing(undefined);
    }
  }

  async function react(m: ChatMessage, emoji: string) {
    setPicker(undefined);
    await form.run(async () =>
      unwrap(
        await api.POST('/chat/messages/{message}/reactions', {
          params: { path: { message: m.id } },
          body: { emoji } as never,
        }),
      ),
    );
    await refresh();
  }

  async function remove(m: ChatMessage) {
    if (!(await confirmAction('Remove this message for everyone?'))) return;
    await form.run(async () =>
      unwrap(await api.DELETE('/chat/messages/{message}', { params: { path: { message: m.id } } })),
    );
    await refresh();
  }

  async function mute() {
    await api.PATCH('/chat/rooms/{room}', {
      params: { path: { room: id } },
      body: { muted: !room?.muted } as never,
    });
    await queryClient.invalidateQueries({ queryKey: ['chat-rooms'] });
  }

  /** Seen by everyone else (two blue ticks), or just sent (one tick). */
  function seen(m: ChatMessage): boolean {
    if (!m.created_at) return false;
    const at = new Date(m.created_at).getTime();
    return reads.filter((r) => new Date(r.last_read_at).getTime() >= at).length >= others;
  }

  const editable = (m: ChatMessage) =>
    m.mine &&
    !m.deleted &&
    m.created_at !== null &&
    messages.dataUpdatedAt - new Date(m.created_at).getTime() < 15 * 60_000;

  return (
    <div className="flex h-[calc(100vh-8rem)] min-h-[28rem] flex-col overflow-hidden rounded-lg border border-border bg-surface">
      <div className="flex items-center gap-3 border-b border-border px-3 py-2">
        <Link to="/chat" aria-label="All chats" className="lg:hidden">
          <ArrowLeft aria-hidden className="h-5 w-5" />
        </Link>
        {room?.kind === 'group' ? (
          <AvatarStack names={room.members.map((m) => m.name ?? '?')} />
        ) : (
          <Avatar name={room?.name ?? ''} />
        )}
        <div className="min-w-0 flex-1">
          <h2 className="truncate text-base font-bold">{room?.name ?? 'Chat'}</h2>
          <p className="truncate text-xs text-text-muted">
            {room?.kind === 'group'
              ? `${room.members.length} people · ${room.members.map((m) => m.name).join(', ')}`
              : 'Direct chat'}
          </p>
        </div>
        {room ? (
          <Button
            variant="ghost"
            onClick={() => void mute()}
            aria-label={room.muted ? 'Unmute' : 'Mute'}
            title={room.muted ? 'Unmute' : 'Mute'}
          >
            {room.muted ? (
              <BellOff aria-hidden className="h-4 w-4" />
            ) : (
              <Bell aria-hidden className="h-4 w-4" />
            )}
          </Button>
        ) : null}
      </div>

      <ol className="flex flex-1 flex-col gap-1 overflow-y-auto bg-[#EFEAE2] px-3 py-3 dark:bg-slate-900">
        {list?.length === 0 ? (
          <li className="m-auto rounded-lg bg-white/80 px-3 py-2 text-sm text-text-muted">
            Say hello. Messages are only seen by the people in this chat.
          </li>
        ) : null}
        {list?.map((m, i) => {
          const prev = list[i - 1];
          const newDay =
            m.created_at &&
            (!prev?.created_at || dayLabel(prev.created_at) !== dayLabel(m.created_at));
          const firstOfRun = newDay || prev?.author_id !== m.author_id;
          return (
            <Fragment key={m.id}>
              {newDay && m.created_at ? (
                <li className="my-2 self-center rounded-md bg-white/90 px-3 py-1 text-xs font-semibold text-slate-600 shadow-sm">
                  {dayLabel(m.created_at)}
                </li>
              ) : null}
              <li
                className={`group flex flex-col ${m.mine ? 'items-end' : 'items-start'} ${firstOfRun ? 'mt-2' : ''}`}
              >
                <div
                  className={`flex max-w-[85%] items-end gap-1 ${m.mine ? 'flex-row-reverse' : ''}`}
                >
                  <div
                    className={`relative rounded-lg px-3 py-1.5 text-sm shadow-sm ${
                      m.mine
                        ? 'keep-light bg-[#D9FDD3] text-slate-900'
                        : 'bg-white text-slate-900 ring-1 ring-black/5'
                    } ${firstOfRun ? (m.mine ? 'rounded-tr-none' : 'rounded-tl-none') : ''}`}
                  >
                    {!m.mine && room?.kind === 'group' && firstOfRun ? (
                      <span className="block text-xs font-semibold text-brand">
                        {names[m.author_id]}
                      </span>
                    ) : null}
                    {m.reply_to ? (
                      <span className="mb-1 block rounded border-l-4 border-brand bg-black/5 px-2 py-1 text-xs">
                        <span className="block font-semibold text-brand">
                          {names[m.reply_to.author_id] ?? 'Message'}
                        </span>
                        <span className="line-clamp-2 text-slate-600">
                          {m.reply_to.body ?? 'Message removed'}
                        </span>
                      </span>
                    ) : null}
                    <span
                      className={`whitespace-pre-wrap ${m.deleted ? 'italic text-slate-500' : ''}`}
                    >
                      {m.deleted
                        ? 'Message removed'
                        : splitMentions(m.body ?? '').map((part, j) =>
                            part.mention ? (
                              <strong key={j} className="text-brand">
                                {part.text}
                              </strong>
                            ) : (
                              <span key={j}>{part.text}</span>
                            ),
                          )}
                    </span>
                    <span className="float-right ml-3 mt-1 flex translate-y-1 items-center gap-1 text-[10px] text-slate-500">
                      {m.edited ? 'edited ·' : ''}
                      {m.created_at
                        ? new Date(m.created_at).toLocaleTimeString('en-ZA', {
                            hour: '2-digit',
                            minute: '2-digit',
                          })
                        : ''}
                      {m.mine && !m.deleted ? (
                        seen(m) ? (
                          <CheckCheck aria-label="Seen" className="h-3.5 w-3.5 text-sky-500" />
                        ) : (
                          <Check aria-label="Sent" className="h-3.5 w-3.5" />
                        )
                      ) : null}
                    </span>
                  </div>
                  {!m.deleted ? (
                    <span className="flex opacity-0 transition group-hover:opacity-100 group-focus-within:opacity-100">
                      <button
                        type="button"
                        aria-label="Reply"
                        title="Reply"
                        onClick={() => {
                          setReplyTo(m);
                          setEditing(undefined);
                          box.current?.focus();
                        }}
                        className="grid h-7 w-7 place-items-center rounded-full text-slate-500 hover:bg-white"
                      >
                        <Reply aria-hidden className="h-4 w-4" />
                      </button>
                      <button
                        type="button"
                        aria-label="React"
                        title="React"
                        onClick={() => setPicker(picker === m.id ? undefined : m.id)}
                        className="grid h-7 w-7 place-items-center rounded-full text-slate-500 hover:bg-white"
                      >
                        <SmilePlus aria-hidden className="h-4 w-4" />
                      </button>
                      {editable(m) ? (
                        <button
                          type="button"
                          aria-label="Edit"
                          title="Edit"
                          onClick={() => {
                            setEditing(m);
                            setReplyTo(undefined);
                            setText(m.body ?? '');
                            box.current?.focus();
                          }}
                          className="grid h-7 w-7 place-items-center rounded-full text-slate-500 hover:bg-white"
                        >
                          <Pencil aria-hidden className="h-4 w-4" />
                        </button>
                      ) : null}
                      {m.mine ? (
                        <button
                          type="button"
                          aria-label="Remove"
                          title="Remove"
                          onClick={() => void remove(m)}
                          className="grid h-7 w-7 place-items-center rounded-full text-slate-500 hover:bg-white"
                        >
                          <Trash2 aria-hidden className="h-4 w-4" />
                        </button>
                      ) : null}
                    </span>
                  ) : null}
                </div>
                {m.reactions && m.reactions.length > 0 ? (
                  <span className={`relative z-10 -mt-1.5 flex gap-1 ${m.mine ? 'mr-2' : 'ml-2'}`}>
                    {m.reactions.map((r) => (
                      <button
                        key={r.emoji}
                        type="button"
                        title={r.names.join(', ')}
                        aria-label={`${r.emoji} ${r.count}${r.mine ? ', including you' : ''}`}
                        onClick={() => void react(m, r.emoji)}
                        className={`rounded-full border px-1.5 py-0.5 text-sm leading-4 shadow-sm ${r.mine ? 'border-brand bg-brand/10' : 'border-border bg-white'}`}
                      >
                        {r.emoji} {r.count > 1 ? r.count : ''}
                      </button>
                    ))}
                  </span>
                ) : null}
                {picker === m.id ? (
                  <span
                    role="group"
                    aria-label="Quick reactions"
                    className="mt-1 flex gap-1 rounded-full bg-white px-2 py-1 shadow"
                  >
                    {QUICK_REACTIONS.map((e) => (
                      <button
                        key={e}
                        type="button"
                        aria-label={`React ${e}`}
                        onClick={() => void react(m, e)}
                        className="text-lg leading-none hover:scale-125"
                      >
                        {e}
                      </button>
                    ))}
                  </span>
                ) : null}
              </li>
            </Fragment>
          );
        })}
        <div ref={end} />
      </ol>

      <form
        onSubmit={(e) => void send(e)}
        className="flex flex-col gap-2 border-t border-border bg-surface p-2"
      >
        {replyTo || editing ? (
          <div className="flex items-start gap-2 rounded-md border-l-4 border-brand bg-background px-2 py-1 text-xs">
            <span className="flex-1">
              <span className="block font-semibold text-brand">
                {editing
                  ? 'Editing your message'
                  : `Replying to ${replyTo?.mine ? 'yourself' : names[replyTo?.author_id ?? '']}`}
              </span>
              <span className="line-clamp-1 text-text-muted">{(editing ?? replyTo)?.body}</span>
            </span>
            <button
              type="button"
              aria-label="Cancel"
              onClick={() => {
                setReplyTo(undefined);
                setEditing(undefined);
                if (editing) setText('');
              }}
            >
              <X aria-hidden className="h-4 w-4" />
            </button>
          </div>
        ) : null}
        <div className="flex items-end gap-2">
          <textarea
            ref={box}
            aria-label="Message"
            placeholder="Write a message"
            rows={1}
            value={text}
            onChange={(e) => setText(e.currentTarget.value)}
            onKeyDown={onKey}
            className="max-h-32 min-h-11 flex-1 resize-none rounded-2xl border border-border bg-surface px-4 py-2.5 text-sm"
          />
          <Button
            type="submit"
            loading={form.busy}
            disabled={!text.trim()}
            aria-label="Send"
            className="h-11 w-11 rounded-full p-0"
          >
            <SendHorizontal aria-hidden className="h-5 w-5" />
          </Button>
        </div>
        <p className="px-2 text-[11px] text-text-muted">
          Enter to send · Shift+Enter for a new line
        </p>
        <FormMessage message={form.message} />
      </form>
    </div>
  );
}

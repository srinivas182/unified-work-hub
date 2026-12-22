import type { ApiClient } from '@uwh/api-client';

export interface Room {
  id: string;
  kind: 'direct' | 'group';
  name: string | null;
  members: { id: string; name: string | null }[];
  unread: number;
  last_message?: { body: string; author: string | null; mine: boolean; at: string | null } | null;
}

export interface Message {
  id: string;
  author_id: string;
  mine: boolean;
  body: string | null;
  deleted: boolean;
  created_at: string | null;
  reply_to?: { id: string; author_id: string; body: string | null } | null;
  reactions?: { emoji: string; count: number; mine: boolean }[];
}

export const QUICK_REACTIONS = ['👍', '❤️', '😂', '🎉', '🙏', '✅'] as const;

/** Seen by everyone else in the chat (two blue ticks). */
export function seenByAll(
  m: Message,
  reads: { user_id: string; last_read_at: string }[],
  others: number,
): boolean {
  if (!m.created_at) return false;
  const at = new Date(m.created_at).getTime();
  return (
    reads.filter((r) => new Date(r.last_read_at).getTime() >= at).length >= Math.max(1, others)
  );
}

export async function rooms(api: ApiClient): Promise<Room[]> {
  const { data } = await api.GET('/chat/rooms').catch(() => ({ data: undefined }));
  return data ? (data as unknown as { data: Room[] }).data : [];
}

export async function messages(
  api: ApiClient,
  roomId: string,
): Promise<{ items: Message[]; reads: { user_id: string; last_read_at: string }[] }> {
  const { data } = await api
    .GET('/chat/rooms/{room}/messages', { params: { path: { room: roomId } } })
    .catch(() => ({ data: undefined }));
  const body = data as unknown as
    { data: Message[]; reads?: { user_id: string; last_read_at: string }[] } | undefined;
  return { items: body?.data ?? [], reads: body?.reads ?? [] };
}

export async function send(
  api: ApiClient,
  roomId: string,
  body: string,
  replyTo?: string,
): Promise<boolean> {
  const { error } = await api.POST('/chat/rooms/{room}/messages', {
    params: { path: { room: roomId } },
    body: { body, ...(replyTo ? { reply_to_id: replyTo } : {}) } as never,
  });
  return error === undefined;
}

/** Puts an emoji on a message, or takes it off again. */
export async function react(api: ApiClient, messageId: string, emoji: string): Promise<boolean> {
  const { error } = await api.POST('/chat/messages/{message}/reactions', {
    params: { path: { message: messageId } },
    body: { emoji } as never,
  });
  return error === undefined;
}

export async function markRead(api: ApiClient, roomId: string): Promise<void> {
  await api
    .POST('/chat/rooms/{room}/read', { params: { path: { room: roomId } } })
    .catch(() => undefined);
}

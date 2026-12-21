import type { ApiClient } from '@uwh/api-client';

export interface Room {
  id: string;
  kind: 'direct' | 'group';
  name: string | null;
  members: { id: string; name: string | null }[];
  unread: number;
}

export interface Message {
  id: string;
  author_id: string;
  mine: boolean;
  body: string | null;
  deleted: boolean;
  created_at: string | null;
}

export async function rooms(api: ApiClient): Promise<Room[]> {
  const { data } = await api.GET('/chat/rooms').catch(() => ({ data: undefined }));
  return data ? (data as unknown as { data: Room[] }).data : [];
}

export async function messages(api: ApiClient, roomId: string): Promise<Message[]> {
  const { data } = await api
    .GET('/chat/rooms/{room}/messages', { params: { path: { room: roomId } } })
    .catch(() => ({ data: undefined }));
  return data ? (data as unknown as { data: Message[] }).data : [];
}

export async function send(api: ApiClient, roomId: string, body: string): Promise<boolean> {
  const { error } = await api.POST('/chat/rooms/{room}/messages', {
    params: { path: { room: roomId } },
    body: { body } as never,
  });
  return error === undefined;
}

export async function markRead(api: ApiClient, roomId: string): Promise<void> {
  await api
    .POST('/chat/rooms/{room}/read', { params: { path: { room: roomId } } })
    .catch(() => undefined);
}

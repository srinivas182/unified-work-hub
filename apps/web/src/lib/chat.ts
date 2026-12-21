export interface ChatRoom {
  id: string;
  kind: 'direct' | 'group';
  name: string | null;
  members: { id: string; name: string | null }[];
  muted: boolean;
  unread: number;
  can_change: boolean;
  last_message_at: string | null;
}

export interface ChatMessage {
  id: string;
  author_id: string;
  mine: boolean;
  body: string | null;
  deleted: boolean;
  edited: boolean;
  created_at: string | null;
}

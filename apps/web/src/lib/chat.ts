export interface ChatRoom {
  id: string;
  kind: 'direct' | 'group';
  name: string | null;
  members: { id: string; name: string | null }[];
  muted: boolean;
  unread: number;
  can_change: boolean;
  last_message_at: string | null;
  last_message?: { body: string; author: string | null; mine: boolean; at: string | null } | null;
}

export interface ChatMessage {
  id: string;
  author_id: string;
  mine: boolean;
  body: string | null;
  deleted: boolean;
  edited: boolean;
  created_at: string | null;
  reply_to?: { id: string; author_id: string; body: string | null } | null;
  reactions?: { emoji: string; count: number; mine: boolean; names: string[] }[];
}

export const QUICK_REACTIONS = ['👍', '❤️', '😂', '🎉', '🙏', '✅'] as const;

/** "Today", "Yesterday" or a date, for the line between days in a chat. */
export function dayLabel(iso: string, now: Date = new Date()): string {
  const d = new Date(iso);
  const start = (x: Date) => new Date(x.getFullYear(), x.getMonth(), x.getDate()).getTime();
  const days = Math.round((start(now) - start(d)) / 86_400_000);
  if (days === 0) return 'Today';
  if (days === 1) return 'Yesterday';
  return d.toLocaleDateString('en-ZA', {
    weekday: days < 7 ? 'long' : undefined,
    day: 'numeric',
    month: 'long',
  });
}

/** Short time for the list of chats: "14:05" today, "Yesterday", or "12 Dec". */
export function listTime(iso: string | null, now: Date = new Date()): string {
  if (!iso) return '';
  const label = dayLabel(iso, now);
  if (label === 'Today')
    return new Date(iso).toLocaleTimeString('en-ZA', { hour: '2-digit', minute: '2-digit' });
  if (label === 'Yesterday') return label;
  return new Date(iso).toLocaleDateString('en-ZA', { day: 'numeric', month: 'short' });
}

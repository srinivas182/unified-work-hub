import { useQuery } from '@tanstack/react-query';
import { getJson } from './jobs';

/** `spam` is Possible spam (Sprint 57G): kept, but out of the normal lists, with no alerts. */
export type ConversationStatus = 'open' | 'waiting' | 'closed' | 'spam';

export interface Mailbox {
  id: string;
  company_id: string | null;
  name: string;
  kind: 'forwarding' | 'microsoft' | 'google' | 'whatsapp';
  address: string;
  public_address: string | null;
  status: 'active' | 'needs_reconnect' | 'paused' | 'disconnected';
  last_synced_at: string | null;
  problem: string | null;
  sends_from: string;
  job_updates: { template: string; language: string; when: 'done' | 'every' } | null;
}

export interface ConversationSummary {
  id: string;
  company_id: string | null;
  mailbox_id: string;
  channel: 'email' | 'whatsapp';
  subject: string;
  status: ConversationStatus;
  contact: { email: string | null; phone?: string | null; name: string | null };
  assignee: { id: string; name: string | null } | null;
  job_id: string | null;
  message_count: number;
  last_message_at: string | null;
  /** First words of the latest message (Sprint 20B). */
  snippet?: string | null;
  last_from_us?: boolean;
}

export interface InboxMessage {
  id: string;
  direction: 'in' | 'out';
  kind?: string;
  from: { email: string | null; phone?: string | null; name: string | null };
  to: { email: string; name?: string | null }[];
  cc: { email: string; name?: string | null }[];
  subject: string;
  text: string | null;
  html: string | null;
  sent_by: { id: string; name: string | null } | null;
  delivery:
    | 'received'
    | 'queued'
    | 'held'
    | 'sending'
    | 'unsure'
    | 'sent'
    | 'delivered'
    | 'read'
    | 'failed';
  sent_at: string;
  attachments: {
    id: string;
    name: string;
    mime: string;
    size: number;
    /** Sprint 54C: the malware check; null for files from before it. */
    scan?: 'clean' | 'infected' | 'pending' | null;
    threat?: string | null;
  }[];
  /** Sprint 54B: phishing warnings in plain words, and whether someone reported it. */
  safety?: { kind: string; text: string }[];
  reported?: boolean;
}

export interface ConversationDetail extends ConversationSummary {
  mailbox: Mailbox | null;
  job: {
    id: string;
    reference: string;
    title: string;
    status_name: string;
    status_category: string;
  } | null;
  /** Sprint 21D: on the sales board as a lead. */
  deal_id?: string | null;
  /** `ticket`: the company's service desk is on (Sprint 25B). */
  can: { reply: boolean; assign: boolean; ticket?: boolean };
  reply_window_closes_at?: string | null;
  messages: InboxMessage[];
}

export interface InboxFilters {
  view: 'all' | 'mine' | 'unassigned';
  status: ConversationStatus | 'any';
  mailbox_id?: string;
  q?: string;
}

export const statusLabel: Record<ConversationStatus, string> = {
  open: 'Open',
  waiting: 'Waiting for them',
  closed: 'Done',
  spam: 'Possible spam',
};

export const kindLabel: Record<Mailbox['kind'], string> = {
  forwarding: 'Forwarding address',
  microsoft: 'Microsoft 365',
  google: 'Google',
  whatsapp: 'WhatsApp',
};

export interface WhatsAppTemplate {
  name: string;
  language: string;
  category: string;
  body: string;
  variables: number;
}

export function inboxQuery(f: InboxFilters): string {
  const params = new URLSearchParams({ view: f.view, status: f.status });
  if (f.mailbox_id) params.set('mailbox_id', f.mailbox_id);
  if (f.q) params.set('q', f.q);
  return params.toString();
}

export function useMailboxes(manage = false) {
  return useQuery({
    queryKey: ['mailboxes', manage],
    queryFn: () =>
      getJson<{
        data: Mailbox[];
        providers: Record<'microsoft' | 'google', boolean>;
        /** Possible spam is deleted after this many days (57H). */
        spam_keep_days?: number;
      }>(`inbox/mailboxes${manage ? '?manage=1' : ''}`),
    staleTime: 30_000,
  });
}

/** "Thandi Mokoena" or the address when there's no name. */
export function who(p: {
  email: string | null;
  phone?: string | null;
  name: string | null;
}): string {
  return p.name ?? p.email ?? p.phone ?? 'Unknown sender';
}

/** Ticks for a WhatsApp reply, in words for screen readers. */
export const deliveryLabel: Record<InboxMessage['delivery'], string> = {
  received: '',
  queued: 'Sending…',
  held: 'Waiting to send',
  sending: 'Sending…',
  unsure: 'Not sure it went: check with them before sending it again',
  sent: 'Sent',
  delivered: 'Delivered',
  read: 'Read',
  failed: 'Not sent',
};

export function when(iso: string | null): string {
  if (!iso) return '';
  const d = new Date(iso);
  const sameDay = d.toDateString() === new Date().toDateString();
  return sameDay
    ? d.toLocaleTimeString('en-ZA', { hour: '2-digit', minute: '2-digit' })
    : d.toLocaleDateString('en-ZA', { day: 'numeric', month: 'short' });
}

/**
 * Email HTML is cleaned by the API; it is still shown in a sandboxed frame
 * (no scripts, no same-origin access) with a strict content policy.
 */
export function emailDocument(html: string): string {
  return `<!doctype html><html><head><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="default-src 'none'; style-src 'unsafe-inline'"><base target="_blank"><style>body{font:14px/1.5 system-ui,sans-serif;margin:0;color:#1a1a1a;word-wrap:break-word}blockquote{border-left:3px solid #ddd;margin:0;padding-left:8px;color:#555}</style></head><body>${html}</body></html>`;
}

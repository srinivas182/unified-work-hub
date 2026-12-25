import { api, unwrap } from './api';
import { getJson } from './jobs';

/** My Buddy (Sprint 47B, ADR-0136). */
export interface BuddyPersona {
  name: string;
  avatar: string;
  tone: string;
  language: string;
  nickname: string | null;
  whatsapp: boolean;
}

export interface BuddyPlan {
  id: string;
  status: 'waiting' | 'running' | 'done' | 'partly' | 'failed' | 'cancelled' | 'expired';
  summary: string;
  expires_at: string;
  results: { action: string; ok: boolean; status: number; message: string }[];
  steps: { label: string; summary: string; details: { name: string; value: string }[] }[];
}

export interface BuddyMessage {
  id: string;
  role: 'person' | 'buddy';
  text: string;
  looked_at: string[];
  at: string;
  plan: BuddyPlan | null;
}

export interface BuddyConversation {
  id: string;
  company_id: string | null;
  channel: string;
  title: string | null;
  messages: BuddyMessage[];
}

export interface BuddyInfo {
  persona: BuddyPersona;
  recent: { id: string; title: string | null; channel: string; updated_at: string }[];
  can_manage: boolean;
  options: { avatars: string[]; tones: string[]; languages: Record<string, string> };
}

export const buddyInfo = (companyId?: string) =>
  getJson<{ data: BuddyInfo }>(`buddy${companyId ? `?company_id=${companyId}` : ''}`).then(
    (r) => r.data,
  );

export const buddyConversation = (id: string) =>
  getJson<{ data: BuddyConversation }>(`buddy/conversations/${id}`).then((r) => r.data);

export async function buddySay(
  text: string,
  conversationId: string | null,
  companyId?: string,
): Promise<BuddyConversation> {
  const r = unwrap(
    await api.POST('/buddy/messages', {
      body: { text, conversation_id: conversationId, company_id: companyId ?? null } as never,
    } as never),
  ) as unknown as { data: BuddyConversation };
  return r.data;
}

export async function buddyVoice(
  audio: Blob,
  conversationId: string | null,
  companyId?: string,
): Promise<BuddyConversation & { heard: string }> {
  const body = new FormData();
  const ext = audio.type.includes('ogg') ? 'ogg' : audio.type.includes('mp4') ? 'm4a' : 'webm';
  body.append('audio', audio, `voice.${ext}`);
  if (conversationId) body.append('conversation_id', conversationId);
  if (companyId) body.append('company_id', companyId);
  const r = unwrap(
    await api.POST('/buddy/voice', {
      body: body as never,
      bodySerializer: (b: unknown) => b as FormData,
    } as never),
  ) as unknown as { data: BuddyConversation & { heard: string } };
  return r.data;
}

export async function buddyDecide(planId: string, yes: boolean): Promise<BuddyConversation> {
  const path = yes ? '/buddy/plans/{plan}/confirm' : '/buddy/plans/{plan}/cancel';
  const r = unwrap(
    await api.POST(path as never, { params: { path: { plan: planId } } } as never),
  ) as unknown as {
    data: BuddyConversation;
  };
  return r.data;
}

export async function buddyNickname(nickname: string | null): Promise<BuddyPersona> {
  const r = unwrap(
    await api.PUT('/buddy/nickname', { body: { nickname } as never } as never),
  ) as unknown as {
    data: BuddyPersona;
  };
  return r.data;
}

export async function buddySettings(input: {
  company_id: string | null;
  name: string;
  avatar: string;
  tone: string;
  language: string;
  whatsapp: boolean;
}): Promise<void> {
  unwrap(await api.PUT('/buddy/settings', { body: input as never } as never));
}

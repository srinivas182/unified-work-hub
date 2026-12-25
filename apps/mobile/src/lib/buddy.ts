import type { ApiClient } from '@uwh/api-client';

/** My Buddy on the phone (Sprint 47B-3, ADR-0138): the same assistant as the web app. */
export interface BuddyPlan {
  id: string;
  status: 'waiting' | 'running' | 'done' | 'partly' | 'failed' | 'cancelled' | 'expired';
  summary: string;
  steps: { label: string; summary: string; details: { name: string; value: string }[] }[];
}

export interface BuddyMessage {
  id: string;
  role: 'person' | 'buddy';
  text: string;
  plan: BuddyPlan | null;
}

export interface BuddyConversation {
  id: string;
  messages: BuddyMessage[];
}

export interface BuddyPersona {
  name: string;
  nickname: string | null;
}

type Result = { conversation: BuddyConversation | null; error: string | null };

function problem(result: { error?: unknown } | null): string {
  return (
    (result?.error as { detail?: string } | undefined)?.detail ??
    'That didn’t go through. Please try again when you have signal.'
  );
}

export async function persona(api: ApiClient): Promise<BuddyPersona | null> {
  const result = await api.GET('/buddy' as never, {} as never).catch(() => null);
  return ((result?.data as { data?: { persona?: BuddyPersona } } | undefined)?.data?.persona ??
    null) as BuddyPersona | null;
}

/** Says something. Returns the conversation, or a plain message when it didn't work. */
export async function say(
  api: ApiClient,
  text: string,
  conversationId: string | null,
): Promise<Result> {
  if (!text.trim()) return { conversation: null, error: 'Type or say something first.' };
  const result = await api
    .POST(
      '/buddy/messages' as never,
      { body: { text: text.trim(), conversation_id: conversationId, channel: 'phone' } } as never,
    )
    .catch(() => null);
  return result?.response.ok
    ? { conversation: (result.data as unknown as { data: BuddyConversation }).data, error: null }
    : { conversation: null, error: problem(result) };
}

/** Yes or no to a drafted change. */
export async function decide(api: ApiClient, planId: string, yes: boolean): Promise<Result> {
  const path = yes ? '/buddy/plans/{plan}/confirm' : '/buddy/plans/{plan}/cancel';
  const result = await api
    .POST(path as never, { params: { path: { plan: planId } } } as never)
    .catch(() => null);
  return result?.response.ok
    ? { conversation: (result.data as unknown as { data: BuddyConversation }).data, error: null }
    : { conversation: null, error: problem(result) };
}

/** The draft still waiting for a yes, if any. */
export function waitingPlan(c: BuddyConversation | null): BuddyPlan | null {
  const last = c?.messages[c.messages.length - 1];
  return last?.plan?.status === 'waiting' ? last.plan : null;
}

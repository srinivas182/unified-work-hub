import type { ApiClient } from '@uwh/api-client';

/** Ideas and issues on the idea board (ADR-0033). */
export interface FeedbackItem {
  id: string;
  kind: 'idea' | 'issue';
  title: string;
  details: string | null;
  status: 'new' | 'planned' | 'working' | 'done' | 'declined';
  reply: string | null;
  votes: number;
  voted: boolean;
}

export const statusName: Record<FeedbackItem['status'], string> = {
  new: 'New',
  planned: 'Planned',
  working: 'Being worked on',
  done: 'Done',
  declined: 'Not planned',
};

export async function listFeedback(
  api: ApiClient,
  kind: FeedbackItem['kind'],
): Promise<FeedbackItem[]> {
  const result = await api
    .GET('/feedback', { params: { query: { kind } as never } })
    .catch(() => null);
  return (result?.data as { data?: FeedbackItem[] } | undefined)?.data ?? [];
}

/** Sends an idea or issue. Returns an error message, or null when it worked. */
export async function sendFeedback(
  api: ApiClient,
  kind: FeedbackItem['kind'],
  title: string,
  details: string,
  page: string,
): Promise<string | null> {
  if (title.trim().length < 4) return 'Give it a short title (at least 4 letters).';
  const result = await api
    .POST('/feedback', {
      body: { kind, title: title.trim(), details: details.trim() || null, page } as never,
    })
    .catch(() => null);
  if (result?.response.ok) return null;
  return (
    (result?.error as { detail?: string } | undefined)?.detail ??
    'That didn’t send. Please try again when you have signal.'
  );
}

/** Adds or takes back my vote. Returns the item as it now is, or null if it didn't work. */
export async function vote(api: ApiClient, id: string): Promise<FeedbackItem | null> {
  const result = await api
    .POST('/feedback/{item}/vote', { params: { path: { item: id } } })
    .catch(() => null);
  return result?.response.ok
    ? ((result.data as { data?: FeedbackItem } | undefined)?.data ?? null)
    : null;
}

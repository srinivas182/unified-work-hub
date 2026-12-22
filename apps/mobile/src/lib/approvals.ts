import type { ApiClient } from '@uwh/api-client';

export interface Waiting {
  id: string;
  title: string;
  amount_text: string;
  subject_type: string;
  requested_by: { name: string | null };
  step_name: string | null;
}

/** Approvals waiting for me. */
export async function waitingForMe(api: ApiClient): Promise<Waiting[]> {
  const { data } = await api
    .GET('/approvals', { params: { query: { show: 'waiting' } as never } })
    .catch(() => ({ data: undefined }));
  return ((data as unknown as { data?: Waiting[] } | undefined)?.data ?? []) as Waiting[];
}

/** Approve, or reject with a reason. Returns an error message, or null when it worked. */
export async function decide(
  api: ApiClient,
  id: string,
  decision: 'approve' | 'reject',
  comment?: string,
): Promise<string | null> {
  const result = await api.POST('/approvals/{approval}/decide', {
    params: { path: { approval: id } },
    body: { decision, comment: comment ?? null } as never,
  });
  if (result.response.ok) return null;
  return (
    (result.error as { detail?: string } | undefined)?.detail ??
    'That didn’t work. Please try again.'
  );
}

/**
 * Approves several at once. Each is checked on its own; returns how many
 * worked and the first reason one didn't.
 */
export async function approveMany(
  api: ApiClient,
  ids: string[],
): Promise<{ approved: number; failed: number; reason: string | null }> {
  const result = await api.POST('/approvals/decide-many', { body: { ids } as never });
  if (!result.response.ok) {
    return { approved: 0, failed: ids.length, reason: 'That didn’t work. Please try again.' };
  }
  const rows = ((result.data as unknown as { data?: { ok: boolean; detail: string | null }[] })
    ?.data ?? []) as { ok: boolean; detail: string | null }[];
  return {
    approved: rows.filter((r) => r.ok).length,
    failed: rows.filter((r) => !r.ok).length,
    reason: rows.find((r) => !r.ok)?.detail ?? null,
  };
}

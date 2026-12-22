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

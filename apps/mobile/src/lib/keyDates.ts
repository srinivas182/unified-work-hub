import type { ApiClient } from '@uwh/api-client';

/** A key date coming up on a job (Sprint 27A). */
export interface KeyDateRow {
  id: string;
  label: string;
  kind: string;
  due_on: string;
  days: number;
  done: boolean;
  job: { id: string; reference: string; title: string } | null;
}

function iso(d: Date): string {
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}

/** My key dates from two weeks ago to a month ahead (overdue ones first). */
export async function myKeyDates(api: ApiClient, today: Date = new Date()): Promise<KeyDateRow[]> {
  const from = new Date(today.getFullYear(), today.getMonth(), today.getDate() - 14);
  const to = new Date(today.getFullYear(), today.getMonth(), today.getDate() + 30);
  const { data } = await api
    .GET(`/key-dates?from=${iso(from)}&to=${iso(to)}&mine=1` as never)
    .catch(() => ({ data: undefined }));
  return (data as unknown as { data?: { dates: KeyDateRow[] } } | undefined)?.data?.dates ?? [];
}

export async function markDone(api: ApiClient, id: string): Promise<boolean> {
  const r = await api
    .PATCH(`/key-dates/${id}` as never, { body: { done: true } } as never)
    .catch(() => ({ error: true }));
  return !(r as { error?: unknown }).error;
}

/** "in 3 days", "tomorrow", "today", "2 days ago". */
export function whenWords(days: number): string {
  if (days === 0) return 'today';
  if (days === 1) return 'tomorrow';
  if (days === -1) return 'yesterday';
  return days > 0 ? `in ${days} days` : `${-days} days ago`;
}

import type { ApiClient } from '@uwh/api-client';

/** One leave balance as the phone shows it (GET /leave/me, Sprint 26A). */
export interface Balance {
  type_id: string;
  kind: string;
  name: string;
  color: string;
  tracked: boolean;
  available?: number;
  entitlement?: number;
  carried?: number;
  carried_use_by?: string | null;
  booked?: number;
  taken: number;
  next_earning?: { date: string; days: number } | null;
  note: string | null;
}

export interface MyLeave {
  record: { id: string; name: string; company_id: string } | null;
  balances: Balance[];
  types: { id: string; name: string; active: boolean }[];
  holidays: { date: string; name: string }[];
}

export interface LeaveCount {
  days: number;
  summary: string;
  enough: boolean;
  note_needed: boolean;
}

export async function myLeave(api: ApiClient): Promise<MyLeave | null> {
  const { data } = await api.GET('/leave/me' as never).catch(() => ({ data: undefined }));
  return (data as unknown as { data?: MyLeave } | undefined)?.data ?? null;
}

export async function countDays(
  api: ApiClient,
  typeId: string,
  from: string,
  to: string,
): Promise<LeaveCount | string> {
  const r = await api
    .POST('/leave/count' as never, { body: { type_id: typeId, from, to } } as never)
    .catch(() => ({ data: undefined, error: { detail: 'No connection. Try again.' } }));
  const e = (r as { error?: { detail?: string; errors?: Record<string, string[]> } }).error;
  if (e) return Object.values(e.errors ?? {})[0]?.[0] ?? e.detail ?? 'That didn’t work. Try again.';
  return (r as { data?: { data: LeaveCount } }).data!.data;
}

/** 13.75 → "13.75", 1 → "1". */
export function num(n: number | undefined): string {
  return String(Math.round((n ?? 0) * 100) / 100);
}

/** "2027-02-05" → "5 Feb". */
export function shortDate(iso: string): string {
  const [y, m, d] = iso.split('-').map(Number);
  return `${d} ${['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'][(m ?? 1) - 1]}${y !== new Date().getFullYear() ? ` ${y}` : ''}`;
}

/** The small line under a balance. */
export function hint(b: Balance): string | null {
  if (!b.tracked || b.note) return b.note;
  const parts: string[] = [];
  if (b.carried && b.carried_use_by)
    parts.push(`${num(b.carried)} from last year, use by ${shortDate(b.carried_use_by)}`);
  if (b.next_earning)
    parts.push(`+${num(b.next_earning.days)} on ${shortDate(b.next_earning.date)}`);
  if (b.booked) parts.push(`${num(b.booked)} waiting for approval`);
  return parts.join(' · ') || null;
}

/** "11/01/2027", "11-01-2027" or "2027-01-11" → "2027-01-11" (typed on the phone). */
export function typedDate(text: string): string | null {
  const t = text.trim();
  if (/^\d{4}-\d{2}-\d{2}$/.test(t)) return t;
  const m = t.match(/^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})$/);
  if (!m) return null;
  return `${m[3]}-${m[2]!.padStart(2, '0')}-${m[1]!.padStart(2, '0')}`;
}

/** One of my leave requests (GET /leave/requests?scope=mine, Sprint 26B). */
export interface LeaveRequestRow {
  id: string;
  type: { name: string; color: string } | null;
  from: string;
  to: string;
  days: number;
  status: 'pending' | 'approved' | 'declined' | 'cancelled';
  can_cancel: boolean;
}

export const statusText: Record<LeaveRequestRow['status'], string> = {
  pending: 'Waiting for approval',
  approved: 'Approved',
  declined: 'Not approved',
  cancelled: 'Cancelled',
};

export async function myRequests(api: ApiClient, companyId: string): Promise<LeaveRequestRow[]> {
  const { data } = await api
    .GET(`/leave/requests?company_id=${companyId}&scope=mine` as never)
    .catch(() => ({ data: undefined }));
  return (
    (data as unknown as { data?: { requests: LeaveRequestRow[] } } | undefined)?.data?.requests ??
    []
  );
}

/** Ask for leave. Returns the request, or what went wrong in plain words. */
export async function askLeave(
  api: ApiClient,
  body: { type_id: string; from: string; to: string; reason?: string },
): Promise<LeaveRequestRow | string> {
  const r = await api
    .POST('/leave/requests' as never, { body } as never)
    .catch(() => ({ data: undefined, error: { detail: 'No connection. Try again.' } }));
  const e = (r as { error?: { detail?: string; errors?: Record<string, string[]> } }).error;
  if (e) return Object.values(e.errors ?? {})[0]?.[0] ?? e.detail ?? 'That didn’t work. Try again.';
  return (r as { data?: { data: LeaveRequestRow } }).data!.data;
}

export async function cancelLeave(api: ApiClient, id: string): Promise<boolean> {
  const r = await api
    .POST(`/leave/requests/${id}/cancel` as never, {} as never)
    .catch(() => ({ error: true }));
  return !(r as { error?: unknown }).error;
}

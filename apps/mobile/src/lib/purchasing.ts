import type { ApiClient } from '@uwh/api-client';

export type RequestStatus =
  'draft' | 'awaiting_approval' | 'approved' | 'declined' | 'ordered' | 'cancelled';

export interface MyRequest {
  id: string;
  number: string;
  status: RequestStatus;
  title: string;
  total_minor: number;
  supplier_name: string | null;
  requested_at: string;
  photo_count: number;
  order_number: string | null;
}

export interface Photo {
  id: string;
  url: string;
  shows_inline: boolean;
}

export interface Suggestion {
  title: string | null;
  supplier_name: string | null;
  prices_include_vat: boolean;
  lines: { description: string; quantity_milli: number; unit_price_minor: number | null }[];
}

export const statusWords: Record<RequestStatus, string> = {
  draft: 'Not sent yet',
  awaiting_approval: 'Waiting for approval',
  approved: 'Approved',
  declined: 'Not approved',
  ordered: 'Ordered',
  cancelled: 'Cancelled',
};

interface MeBody {
  data?: {
    workspace?: { companies?: { id: string; name: string }[] };
    permissions?: { owner?: boolean; companies?: Record<string, string[]> };
  };
}

/** Companies the signed-in person can ask to buy for. */
export function companiesThatCanAsk(me: MeBody['data']): { id: string; name: string }[] {
  const perms = me?.permissions?.companies ?? {};
  return (me?.workspace?.companies ?? []).filter(
    (c) =>
      me?.permissions?.owner ||
      (perms[c.id] ?? []).some((p) => p === '*' || p === 'purchasing.request.create'),
  );
}

export async function askCompanies(api: ApiClient): Promise<{ id: string; name: string }[]> {
  const { data } = await api.GET('/me').catch(() => ({ data: undefined }));
  return companiesThatCanAsk((data as unknown as MeBody | undefined)?.data);
}

export async function myRequests(api: ApiClient, companyId: string): Promise<MyRequest[]> {
  const { data } = await api
    .GET('/purchasing/requests', {
      params: { query: { company_id: companyId, show: 'mine' } },
    } as never)
    .catch(() => ({ data: undefined }));
  return (
    (data as unknown as { data?: { requests: MyRequest[] } } | undefined)?.data?.requests ?? []
  );
}

/** Sends the photo from the camera. */
export async function uploadPhoto(
  api: ApiClient,
  companyId: string,
  photo: { uri: string; mimeType?: string | null; fileName?: string | null },
): Promise<Photo | null> {
  const form = new FormData();
  form.append('company_id', companyId);
  form.append('for', 'request');
  form.append('file', {
    uri: photo.uri,
    name: photo.fileName ?? 'photo.jpg',
    type: photo.mimeType ?? 'image/jpeg',
  } as unknown as Blob);
  const { data } = await api
    .POST('/purchasing/photos', {
      body: form as never,
      bodySerializer: (b: unknown) => b as FormData,
    } as never)
    .catch(() => ({ data: undefined }));
  return (data as unknown as { data?: Photo } | undefined)?.data ?? null;
}

export async function readPhoto(api: ApiClient, photoId: string): Promise<Suggestion | null> {
  const { data } = await api
    .POST('/purchasing/photos/{photo}/read', { params: { path: { photo: photoId } } } as never)
    .catch(() => ({ data: undefined }));
  return (data as unknown as { data?: Suggestion } | undefined)?.data ?? null;
}

/** "1 899,50" or "R1899.5" → cents; nothing sensible → null. */
export function parseRand(typed: string): number | null {
  const clean = typed.replace(/[R\s]/gi, '').replace(/,/g, '.');
  if (clean === '' || !/^\d*\.?\d{0,2}$/.test(clean)) return null;
  return Math.round(Number(clean) * 100);
}

/** The total typed on the phone as one line, or the lines the photo gave with their prices. */
export function linesFor(
  title: string,
  amountMinor: number | null,
  suggested: Suggestion['lines'],
): { description: string; quantity_milli: number; unit_price_minor: number }[] {
  const priced = suggested.filter((l) => l.unit_price_minor !== null);
  if (priced.length === suggested.length && priced.length > 0 && amountMinor === null) {
    return priced.map((l) => ({ ...l, unit_price_minor: l.unit_price_minor ?? 0 }));
  }
  return [{ description: title, quantity_milli: 1000, unit_price_minor: amountMinor ?? 0 }];
}

export function photoTotal(lines: Suggestion['lines']): number | null {
  if (lines.length === 0 || lines.some((l) => l.unit_price_minor === null)) return null;
  return lines.reduce(
    (s, l) => s + Math.round((l.quantity_milli * (l.unit_price_minor ?? 0)) / 1000),
    0,
  );
}

export async function askToBuy(
  api: ApiClient,
  body: {
    company_id: string;
    title: string;
    supplier_name: string | null;
    reason: string | null;
    lines: { description: string; quantity_milli: number; unit_price_minor: number }[];
    photo_ids: string[];
  },
): Promise<string | null> {
  const result = await api.POST('/purchasing/requests', {
    body: { ...body, ask: true, prices_include_vat: true } as never,
  });
  if (result.response.ok) return null;
  return (
    (result.error as { detail?: string } | undefined)?.detail ??
    'That didn’t work. Please try again.'
  );
}

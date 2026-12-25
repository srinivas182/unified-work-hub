import type { ApiClient } from '@uwh/api-client';
import type { PhotoFile } from './offline';

/* My visits on the phone (Sprint 42B, ADR-0119): the day, the steps, and the job card. */

export type VisitStatus = 'planned' | 'on_the_way' | 'on_site' | 'done' | 'not_done';

export interface MyVisit {
  id: string;
  job: { id: string; reference: string; title: string; status: string } | null;
  starts_at: string | null;
  ends_at: string | null;
  minutes: number;
  address: string | null;
  area: string | null;
  contact_name: string | null;
  contact_phone: string | null;
  notes: string | null;
  status: VisitStatus;
  arrived_at: string | null;
  outcome: string | null;
  late: boolean;
  maps_url: string | null;
}

export type CardFieldType =
  'text' | 'longtext' | 'number' | 'yes_no' | 'choice' | 'checklist' | 'photo';

export interface CardField {
  key: string;
  label: string;
  type: CardFieldType;
  required: boolean;
  options?: string[];
}

export interface Card {
  id: string | null;
  name: string;
  signature: 'required' | 'optional' | 'off';
  fields: CardField[];
}

export type Answer = string | boolean | string[] | null;

/** A job card being filled in: answers by question, photos by question, and the sign-off. */
export interface CardDraft {
  answers: Record<string, Answer>;
  photos: { field: string; photo: PhotoFile }[];
  signature: string;
  signed_by: string;
}

export const TZ = 'Africa/Johannesburg';

export function clock(iso: string): string {
  return new Date(iso).toLocaleTimeString('en-ZA', {
    timeZone: TZ,
    hour: '2-digit',
    minute: '2-digit',
    hour12: false,
  });
}

export function todayIso(offsetDays = 0): string {
  return new Date(Date.now() + offsetDays * 86_400_000).toLocaleDateString('en-CA', {
    timeZone: TZ,
  });
}

/** What's missing before the card can be sent, in plain words; empty when it's ready. */
export function missing(card: Card, d: CardDraft): string[] {
  const out: string[] = [];
  for (const f of card.fields) {
    if (!f.required) continue;
    const a = d.answers[f.key];
    if (f.type === 'photo') {
      if (!d.photos.some((p) => p.field === f.key)) out.push(`a photo for “${f.label}”`);
    } else if (f.type === 'checklist') {
      if (!Array.isArray(a) || a.length < (f.options?.length ?? 0))
        out.push(`every item in “${f.label}”`);
    } else if (a === null || a === undefined || (typeof a === 'string' && a.trim() === '')) {
      out.push(`“${f.label}”`);
    } else if (
      f.type === 'number' &&
      typeof a === 'string' &&
      Number.isNaN(Number(a.replace(',', '.')))
    ) {
      out.push(`a number for “${f.label}”`);
    }
  }
  if (card.signature === 'required' && (d.signature === '' || d.signed_by.trim() === ''))
    out.push('the client’s signature and name');
  return out;
}

/** The job card as the multipart form the server takes. */
export function reportForm(clientRef: string, d: CardDraft): FormData {
  const form = new FormData();
  form.append('client_ref', clientRef);
  const answers = Object.fromEntries(
    Object.entries(d.answers).map(([k, v]) => [
      k,
      typeof v === 'string' ? v.trim().replace(/^(-?\d+),(\d+)$/, '$1.$2') : v,
    ]),
  );
  form.append('answers', JSON.stringify(answers));
  for (const p of d.photos) {
    form.append('photos[]', p.photo as unknown as Blob);
    form.append('photo_fields[]', p.field);
  }
  if (d.signature) form.append('signature', d.signature);
  if (d.signed_by.trim()) form.append('signed_by', d.signed_by.trim());
  return form;
}

async function get<T>(api: ApiClient, path: string): Promise<T | null> {
  const { data } = await api.GET(path as never).catch(() => ({ data: undefined }));
  return (data as unknown as { data?: T } | undefined)?.data ?? null;
}

export const myVisits = (api: ApiClient, date: string) =>
  get<MyVisit[]>(api, `/field/my-visits?date=${date}`);
export const visitCard = (api: ApiClient, visitId: string) =>
  get<{ card: Card; report: { submitted_at: string } | null }>(api, `/visits/${visitId}/card`);

export const stepWords: Record<VisitStatus, string> = {
  planned: 'Planned',
  on_the_way: 'On the way',
  on_site: 'On site',
  done: 'Done',
  not_done: 'Couldn’t be done',
};

import { useQuery } from '@tanstack/react-query';
import { getJson } from './jobs';

/* Field service: visits, the dispatch board and my visits (Sprint 42, ADR-0118). */

export type VisitStatus = 'planned' | 'on_the_way' | 'on_site' | 'done' | 'not_done';

export interface Visit {
  id: string;
  company_id: string;
  job: { id: string; reference: string; title: string; status: string } | null;
  technician_id: string | null;
  technician: string | null;
  starts_at: string | null;
  ends_at: string | null;
  minutes: number;
  address: string | null;
  area: string | null;
  contact_name: string | null;
  contact_phone: string | null;
  notes: string | null;
  status: VisitStatus;
  on_way_at: string | null;
  arrived_at: string | null;
  finished_at: string | null;
  outcome: string | null;
  late: boolean;
  maps_url: string | null;
}

export interface Warning {
  kind: 'away' | 'overlap' | 'long';
  text: string;
  visit_ids?: string[];
}

export interface FieldBoard {
  date: string;
  technicians: {
    id: string;
    name: string;
    away: boolean;
    booked_minutes: number;
    visits: Visit[];
    warnings: Warning[];
  }[];
  waiting: Visit[];
  late: Visit[];
  summary: { visits: number; waiting: number; late: number; done: number };
}

export const TZ = 'Africa/Johannesburg';
/** The board's timeline: 07:00 to 19:00. */
export const DAY_FROM = 7;
export const DAY_HOURS = 12;

export function useFieldBoard(companyId: string, date: string) {
  return useQuery({
    enabled: companyId !== '',
    queryKey: ['field', 'board', companyId, date],
    queryFn: async () =>
      (await getJson<{ data: FieldBoard }>(`field/board?company_id=${companyId}&date=${date}`))
        .data,
  });
}

export function useJobVisits(jobId: string) {
  return useQuery({
    queryKey: ['field', 'job', jobId],
    queryFn: async () => (await getJson<{ data: Visit[] }>(`jobs/${jobId}/visits`)).data,
  });
}

/** "09:30" in SA time. */
export function clock(iso: string): string {
  return new Date(iso).toLocaleTimeString('en-ZA', {
    timeZone: TZ,
    hour: '2-digit',
    minute: '2-digit',
    hour12: false,
  });
}

/** The day in SA time, "2027-02-01". */
export function dayOf(iso: string): string {
  return new Date(iso).toLocaleDateString('en-CA', { timeZone: TZ });
}

/** A date and a time in SA (no daylight saving) as an ISO string the API takes. */
export function saIso(date: string, time: string): string {
  return `${date}T${time}:00+02:00`;
}

/** Minutes after the board's 07:00 for a time, for placing a block. */
export function offsetMinutes(iso: string): number {
  const [h, m] = clock(iso).split(':').map(Number);
  return (h! - DAY_FROM) * 60 + m!;
}

/** Where a drop at x (0..1 across the timeline) lands, snapped to 15 minutes: "10:45". */
export function timeAt(fraction: number): string {
  const total = Math.round((Math.min(Math.max(fraction, 0), 0.999) * DAY_HOURS * 60) / 15) * 15;
  const h = DAY_FROM + Math.floor(total / 60);
  return `${String(h).padStart(2, '0')}:${String(total % 60).padStart(2, '0')}`;
}

export function hours(minutes: number): string {
  const h = Math.floor(minutes / 60);
  const m = minutes % 60;
  return h === 0 ? `${m} min` : m === 0 ? `${h}h` : `${h}h${String(m).padStart(2, '0')}`;
}

export const statusWords: Record<VisitStatus, string> = {
  planned: 'Planned',
  on_the_way: 'On the way',
  on_site: 'On site',
  done: 'Done',
  not_done: 'Couldn’t be done',
};

/** Block colours by status (text tokens stay neutral; the colour carries status with the word). */
export const statusTone: Record<VisitStatus, string> = {
  planned: 'border-brand/40 bg-brand/10',
  on_the_way: 'border-sky-300 bg-sky-50',
  on_site: 'border-amber-300 bg-amber-50',
  done: 'border-emerald-300 bg-emerald-50',
  not_done: 'border-red-300 bg-red-50',
};

/**
 * "Find a time": the earliest free gap between 08:00 and 17:00 long enough
 * for the visit, among people not on leave; on a tie, whoever has least booked.
 */
export function suggest(
  board: FieldBoard,
  minutes: number,
  notBefore?: string,
): { technician_id: string; name: string; time: string } | null {
  const from = 8 * 60;
  const until = 17 * 60;
  const earliest = notBefore
    ? Math.max(
        from,
        Math.ceil((Number(notBefore.slice(0, 2)) * 60 + Number(notBefore.slice(3, 5))) / 15) * 15,
      )
    : from;
  let best: { technician_id: string; name: string; start: number; booked: number } | null = null;
  for (const t of board.technicians) {
    if (t.away) continue;
    const busy = t.visits
      .filter((v) => v.starts_at && v.status !== 'not_done')
      .map((v) => {
        const s = offsetMinutes(v.starts_at!) + DAY_FROM * 60;
        return [s, s + v.minutes] as const;
      })
      .sort((a, b) => a[0] - b[0]);
    let start = earliest;
    for (const [s, e] of busy) {
      if (s - start >= minutes) break;
      start = Math.max(start, Math.ceil(e / 15) * 15);
    }
    if (start + minutes > until) continue;
    if (!best || start < best.start || (start === best.start && t.booked_minutes < best.booked))
      best = { technician_id: t.id, name: t.name, start, booked: t.booked_minutes };
  }
  return best
    ? {
        technician_id: best.technician_id,
        name: best.name,
        time: `${String(Math.floor(best.start / 60)).padStart(2, '0')}:${String(best.start % 60).padStart(2, '0')}`,
      }
    : null;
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
  job_type_key: string | null;
  signature: 'required' | 'optional' | 'off';
  fields: CardField[];
}

export interface VisitReport {
  id: string;
  name: string;
  fields: CardField[];
  answers: Record<string, string | number | boolean | string[] | null>;
  photos: { field: string; url: string }[];
  signature: string | null;
  signed_by: string | null;
  by: string;
  submitted_at: string;
  pdf_path: string;
  share_url: string;
}

export const fieldTypeWords: Record<CardFieldType, string> = {
  text: 'Short answer',
  longtext: 'Long answer',
  number: 'Number',
  yes_no: 'Yes or no',
  choice: 'Pick one',
  checklist: 'Checklist',
  photo: 'Photos',
};

export function useCards(companyId: string) {
  return useQuery({
    enabled: companyId !== '',
    queryKey: ['field', 'cards', companyId],
    queryFn: async () =>
      (await getJson<{ data: Card[] }>(`field/cards?company_id=${companyId}`)).data,
  });
}

export function useVisitCard(visitId: string | undefined) {
  return useQuery({
    enabled: !!visitId,
    queryKey: ['field', 'card', visitId],
    queryFn: async () =>
      (
        await getJson<{ data: { card: Card; report: VisitReport | null } }>(
          `visits/${visitId}/card`,
        )
      ).data,
  });
}

/** How an answer reads in a report. */
export function answerWords(v: VisitReport['answers'][string]): string {
  if (v === null || v === undefined || (Array.isArray(v) && v.length === 0)) return '—';
  if (typeof v === 'boolean') return v ? 'Yes' : 'No';
  if (Array.isArray(v)) return v.join(', ');
  return String(v);
}

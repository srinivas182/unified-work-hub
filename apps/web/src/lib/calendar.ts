export interface CalendarEntry {
  id: string;
  kind: 'meeting' | 'site_visit' | 'external' | 'busy' | 'away';
  title: string;
  starts_at: string;
  ends_at: string;
  all_day: boolean;
  location: string | null;
  notes: string | null;
  company_id: string | null;
  job_id: string | null;
  organiser: { id: string; name: string | null };
  attendees: { id: string; name: string | null }[];
  guests: { name: string | null; email: string }[];
  can: { change: boolean; notes: boolean };
}

export interface Deadline {
  id: string;
  reference: string;
  title: string;
  status_name: string;
  due_at: string;
  owner_id: string | null;
}

export const kindLabel: Record<CalendarEntry['kind'], string> = {
  meeting: 'Meeting',
  site_visit: 'Site visit',
  external: 'Your calendar',
  busy: 'Busy',
  away: 'Away',
};

/** Monday 00:00 of the week containing `d`. */
export function startOfWeek(d: Date): Date {
  const x = new Date(d);
  x.setHours(0, 0, 0, 0);
  x.setDate(x.getDate() - ((x.getDay() + 6) % 7));
  return x;
}

export function addDays(d: Date, n: number): Date {
  const x = new Date(d);
  x.setDate(x.getDate() + n);
  return x;
}

export function sameDay(a: Date, b: Date): boolean {
  return a.toDateString() === b.toDateString();
}

export function time(iso: string): string {
  return new Date(iso).toLocaleTimeString('en-ZA', { hour: '2-digit', minute: '2-digit' });
}

/** A value for <input type="datetime-local"> in the browser's time zone. */
export function localInput(d: Date): string {
  const pad = (n: number) => String(n).padStart(2, '0');
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
}

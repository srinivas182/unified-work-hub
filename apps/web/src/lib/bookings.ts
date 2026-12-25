import { useQuery } from '@tanstack/react-query';
import { getJson } from './jobs';

/* Online bookings (Sprint 43A, ADR-0121). */

export const TZ = 'Africa/Johannesburg';

export interface PublicService {
  id: string;
  name: string;
  description: string | null;
  minutes: number;
  price_minor: number | null;
  place: 'ours' | 'theirs';
  staff: { id: string; name: string }[];
}

export interface PublicPage {
  company: { id: string; name: string; color: string; logo: string | null };
  intro: string | null;
  phone_required: boolean;
  choose_staff: boolean;
  days_ahead: number;
  services: PublicService[];
}

export interface Slots {
  days: string[];
  date: string;
  slots: { time: string; at: string }[];
}

export interface ClientBooking {
  service: string;
  service_id: string;
  starts_at: string;
  minutes: number;
  status: 'booked' | 'cancelled';
  with: string | null;
  name: string;
  address: string | null;
  company: { id: string; name: string; color: string };
  can_change: boolean;
  manage_url?: string;
}

export interface Hours {
  [weekday: string]: [string, string][];
}

export interface BookingPageSettings {
  company_id: string;
  enabled: boolean;
  hours: Hours;
  notice_hours: number;
  days_ahead: number;
  choose_staff: boolean;
  phone_required: boolean;
  intro: string | null;
}

export interface ServiceSettings {
  id: string;
  name: string;
  description: string | null;
  minutes: number;
  buffer_minutes: number;
  price_minor: number | null;
  place: 'ours' | 'theirs';
  staff_ids: string[];
  active: boolean;
  staff: { id: string; name: string }[];
}

export interface BookingRow {
  id: string;
  service: string;
  starts_at: string;
  ends_at: string;
  minutes: number;
  staff_id: string;
  staff: string;
  name: string;
  email: string | null;
  phone: string | null;
  address: string | null;
  note: string | null;
  status: 'booked' | 'cancelled';
  cancelled_by: 'client' | 'staff' | null;
  via: 'online' | 'staff';
  job_id: string | null;
}

export function useBookingSetup(companyId: string) {
  return useQuery({
    enabled: companyId !== '',
    queryKey: ['bookings', 'setup', companyId],
    queryFn: async () =>
      (
        await getJson<{
          data: {
            page: BookingPageSettings;
            services: ServiceSettings[];
            staff: { id: string; name: string }[];
            can_manage: boolean;
          };
        }>(`bookings/setup?company_id=${companyId}`)
      ).data,
  });
}

export function useBookingList(companyId: string, from: string) {
  return useQuery({
    enabled: companyId !== '',
    queryKey: ['bookings', 'list', companyId, from],
    queryFn: async () =>
      (
        await getJson<{ data: BookingRow[] }>(
          `bookings?company_id=${companyId}&from=${from}&days=14`,
        )
      ).data,
  });
}

export const WEEKDAYS: [string, string][] = [
  ['1', 'Monday'],
  ['2', 'Tuesday'],
  ['3', 'Wednesday'],
  ['4', 'Thursday'],
  ['5', 'Friday'],
  ['6', 'Saturday'],
  ['7', 'Sunday'],
];

export function rand(minor: number | null): string {
  if (minor === null) return '';
  const whole = Math.floor(Math.abs(minor) / 100)
    .toString()
    .replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
  const cents = Math.abs(minor) % 100;
  return `R ${minor < 0 ? '-' : ''}${whole}${cents === 0 ? '' : `.${String(cents).padStart(2, '0')}`}`;
}

export function length(minutes: number): string {
  const h = Math.floor(minutes / 60);
  const m = minutes % 60;
  return h === 0 ? `${m} min` : m === 0 ? `${h} h` : `${h} h ${m} min`;
}

export function dayLabel(date: string): { dow: string; day: string; month: string } {
  const d = new Date(`${date}T12:00:00+02:00`);
  return {
    dow: d.toLocaleDateString('en-ZA', { weekday: 'short', timeZone: TZ }),
    day: d.toLocaleDateString('en-ZA', { day: 'numeric', timeZone: TZ }),
    month: d.toLocaleDateString('en-ZA', { month: 'short', timeZone: TZ }),
  };
}

export function longWhen(iso: string): string {
  return new Date(iso).toLocaleString('en-ZA', {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
    hour: '2-digit',
    minute: '2-digit',
    hour12: false,
    timeZone: TZ,
  });
}

/** The next 14 days as dates, for the date strip. */
export function nextDays(from: string, count = 14): string[] {
  const out: string[] = [];
  const d = new Date(`${from}T12:00:00+02:00`);
  for (let i = 0; i < count; i++) {
    out.push(new Date(d.getTime() + i * 86_400_000).toLocaleDateString('en-CA', { timeZone: TZ }));
  }
  return out;
}

/** A calendar file the client can add, so the booking is in their own calendar too. */
export function icsFor(b: {
  service: string;
  starts_at: string;
  minutes: number;
  company: { name: string };
  address: string | null;
}): string {
  const fmt = (d: Date) =>
    d
      .toISOString()
      .replace(/[-:]/g, '')
      .replace(/\.\d{3}/, '');
  const start = new Date(b.starts_at);
  const end = new Date(start.getTime() + b.minutes * 60_000);
  const esc = (s: string) => s.replace(/[\\,;]/g, (c) => `\\${c}`).replace(/\n/g, '\\n');
  const lines = [
    'BEGIN:VCALENDAR',
    'VERSION:2.0',
    'PRODID:-//Unified Work Hub//Bookings//EN',
    'BEGIN:VEVENT',
    `UID:${fmt(start)}-${Math.abs([...b.service].reduce((h, c) => (h * 31 + c.charCodeAt(0)) | 0, 7))}@uwh`,
    `DTSTAMP:${fmt(new Date())}`,
    `DTSTART:${fmt(start)}`,
    `DTEND:${fmt(end)}`,
    `SUMMARY:${esc(`${b.service}, ${b.company.name}`)}`,
    ...(b.address ? [`LOCATION:${esc(b.address)}`] : []),
    'END:VEVENT',
    'END:VCALENDAR',
  ];
  return `data:text/calendar;charset=utf-8,${encodeURIComponent(lines.join('\r\n'))}`;
}

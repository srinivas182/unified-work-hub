import { useQuery } from '@tanstack/react-query';
import { getJson } from './jobs';

export interface TimelineJob {
  id: string;
  reference: string;
  title: string;
  status_category: string;
  milestone: boolean;
  owner: string | null;
  starts_at: string | null;
  due_at: string | null;
  tasks: { total: number; done: number };
  critical: boolean;
  slack_days: number | null;
  late: boolean;
  baseline: { starts_at: string | null; due_at: string | null } | null;
  slipped_days: number | null;
  can_edit: boolean;
}

export interface Dependency {
  id: string;
  from: string;
  to: string;
  lag_days: number;
}

export interface TimelineData {
  project: {
    id: string;
    company_id: string;
    reference: string;
    title: string;
    baseline_saved_at: string | null;
    baseline_by: string | null;
  };
  jobs: TimelineJob[];
  dependencies: Dependency[];
  can_edit: boolean;
}

export interface Moved {
  id: string;
  reference: string;
  from: { starts_at: string | null; due_at: string | null };
  to: { starts_at: string | null; due_at: string | null };
}

export interface ProjectRow {
  id: string;
  reference: string;
  title: string;
  status_category: string;
  starts_at: string | null;
  due_at: string | null;
  jobs: number;
  done: number;
  late: boolean;
}

export function useTimeline(projectId: string | undefined) {
  return useQuery({
    queryKey: ['timeline', projectId],
    enabled: Boolean(projectId),
    queryFn: async () => (await getJson<{ data: TimelineData }>(`jobs/${projectId}/timeline`)).data,
  });
}

export function useProjects(companyId: string | undefined) {
  return useQuery({
    queryKey: ['projects', companyId],
    enabled: Boolean(companyId),
    queryFn: async () =>
      (await getJson<{ data: ProjectRow[] }>(`projects?company_id=${companyId}`)).data,
  });
}

const DAY = 86_400_000;
const TZ_OFFSET = 2 * 3_600_000; // dates are planned in South African time

/** Whole days since 1970 in SA time: the grid's unit. */
export function dayOf(iso: string): number {
  return Math.floor((Date.parse(iso) + TZ_OFFSET) / DAY);
}

/** A day number back to a date-time at the given SA hour. */
export function isoAt(day: number, hour: number): string {
  const d = new Date(day * DAY + hour * 3_600_000 - TZ_OFFSET);
  return d.toISOString();
}

/** Keeps the time of day, moves the date by whole days. */
export function shiftIso(iso: string, days: number): string {
  return new Date(Date.parse(iso) + days * DAY).toISOString();
}

export function dayLabel(day: number): { d: number; dow: number; month: string; first: boolean } {
  const date = new Date(day * DAY);
  return {
    d: date.getUTCDate(),
    dow: date.getUTCDay(),
    month: date.toLocaleDateString('en-ZA', { month: 'long', year: 'numeric', timeZone: 'UTC' }),
    first: date.getUTCDate() === 1,
  };
}

export function shortDate(iso: string | null): string {
  if (!iso) return '';
  return new Date(Date.parse(iso) + TZ_OFFSET).toLocaleDateString('en-ZA', {
    day: 'numeric',
    month: 'short',
    timeZone: 'UTC',
  });
}

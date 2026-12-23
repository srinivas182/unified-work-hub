import { useQuery } from '@tanstack/react-query';
import { getJson } from './jobs';

export interface TaskTemplate {
  id: string;
  company_id: string;
  name: string;
  /** who: null = the job's owner; 'person' = the person it's about (a new starter); 'user:<id>' = a named person (Sprint 26-0). */
  tasks: { title: string; due_days: number | null; who?: string | null }[];
}

export interface RecurringJob {
  id: string;
  company_id: string;
  title: string;
  description: string | null;
  job_type_id: string | null;
  priority: 'low' | 'normal' | 'high' | 'urgent';
  owner_id: string | null;
  template_id: string | null;
  every: number;
  unit: 'day' | 'week' | 'month';
  due_after_days: number | null;
  active: boolean;
  next_run_at: string;
  last_run_at: string | null;
  last_job_id: string | null;
}

export function useTaskTemplates(enabled = true) {
  return useQuery({
    queryKey: ['task-templates'],
    queryFn: async () => (await getJson<{ data: TaskTemplate[] }>('task-templates')).data,
    enabled,
    staleTime: 60_000,
  });
}

export function useRecurringJobs() {
  return useQuery({
    queryKey: ['recurring-jobs'],
    queryFn: async () => (await getJson<{ data: RecurringJob[] }>('recurring-jobs')).data,
  });
}

/** "Every 2 weeks", "Every month", in plain words. */
export function everyWords(every: number, unit: RecurringJob['unit']): string {
  const word = { day: 'day', week: 'week', month: 'month' }[unit];
  return every === 1 ? `Every ${word}` : `Every ${every} ${word}s`;
}

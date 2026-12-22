import type { Who } from './approvals';

export interface WorkingHours {
  company_id: string | null;
  inherited: boolean;
  timezone: string;
  week: Record<string, [string, string][]>;
  public_holidays: boolean;
  closed_days: string[];
}

export interface TargetRule {
  id: string;
  company_id: string | null;
  name: string;
  job_type: string | null;
  priority: 'low' | 'normal' | 'high' | 'urgent' | null;
  respond_minutes: number | null;
  resolve_minutes: number;
  pause_statuses: string[];
  remind_at: number;
  warn_at: number;
  escalation: { after_minutes: number; to: Who[] }[];
  active: boolean;
}

export interface Clock {
  id: string;
  kind: 'respond' | 'resolve';
  target_minutes: number;
  used_minutes: number;
  percent: number;
  due_at: string | null;
  paused: boolean;
  stage: 'on_track' | 'warning' | 'over' | 'met' | 'missed';
  escalation_level: number;
  stopped_at: string | null;
}

export const weekdays = [
  'Monday',
  'Tuesday',
  'Wednesday',
  'Thursday',
  'Friday',
  'Saturday',
  'Sunday',
];

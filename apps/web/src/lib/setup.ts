import type { CustomField } from './jobs';

/** Setup from a description (ADR-0032). */
export interface SetupJobType {
  key: string;
  name: string;
  statuses: 'quoted' | null;
  fields: CustomField[];
}

export interface SetupPlan {
  description?: string;
  not_included?: string | null;
  /** Sprint 44C: the ready-made compliance checks the pack adds. */
  checks?: string[];
  pack: string;
  name: string;
  industry: string;
  why: string;
  source: 'ai' | 'words' | 'chosen';
  wording: Record<string, string> | null;
  job_types: SetupJobType[];
  workflows: { key: string; name: string; description: string }[];
  roles: { role: string; why: string }[];
  dashboard: 'company' | 'team' | 'me';
  routing_words: string[];
  alternatives: { key: string; name: string }[];
}

export interface SetupResult {
  part: 'wording' | 'job_type' | 'workflow' | 'routing';
  done: boolean;
  text: string;
  link: string | null;
}

export const roleNames: Record<string, string> = {
  supervisor: 'Supervisors',
  job_lead: 'Job leads',
  staff: 'Staff',
  finance: 'Finance',
  hr: 'HR',
  company_admin: 'Company admins',
};

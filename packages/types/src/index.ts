/**
 * Shared domain types. These mirror the API resources described in
 * docs/architecture/domain-model.md. Generated API types (packages/api-client)
 * are the wire format; these are the stable vocabulary used across apps.
 */

/** UUID v7 string. */
export type Uuid = string & { readonly __brand: 'Uuid' };

/** ISO 8601 timestamp in UTC. */
export type IsoDateTime = string & { readonly __brand: 'IsoDateTime' };

/** Money in integer minor units (cents) with an ISO 4217 currency code. */
export interface Money {
  amount: number;
  currency: 'ZAR' | (string & {});
}

export type GroupStatus = 'trial' | 'active' | 'suspended' | 'quarantined';

export interface Group {
  id: Uuid;
  name: string;
  slug: string;
  status: GroupStatus;
  countryCode: string;
  timezone: string;
}

export interface CompanyBrandingResource {
  primaryColor: string;
  logoUrl: string | null;
  /** Company wording overrides, e.g. { job: 'matter' }. */
  wording: Record<string, string>;
}

export interface Company {
  id: Uuid;
  groupId: Uuid;
  name: string;
  primaryDomain: string | null;
  industryPack: { key: string; version: string } | null;
  branding: CompanyBrandingResource;
}

/** System roles seeded in every cell. Custom roles are composed from permissions. */
export const groupRoles = [
  'group_owner',
  'group_admin',
  'group_finance',
  'group_coordinator',
  'group_executive',
] as const;
export const companyRoles = [
  'company_owner',
  'company_admin',
  'supervisor',
  'job_lead',
  'staff',
  'finance_approver',
  'hr',
  'auditor',
] as const;
export const guestRoles = ['client', 'supplier', 'contributor'] as const;

export type GroupRole = (typeof groupRoles)[number];
export type CompanyRole = (typeof companyRoles)[number];
export type GuestRole = (typeof guestRoles)[number];
export type SystemRole = GroupRole | CompanyRole | GuestRole;

/** Permission strings follow `module.resource.action`, e.g. `work.job.update`. */
export type Permission = `${string}.${string}.${string}`;

export interface Membership {
  id: Uuid;
  userId: Uuid;
  groupId: Uuid;
  companyId: Uuid | null;
  role: SystemRole | string;
  expiresAt: IsoDateTime | null;
}

export type JobStatus = 'new' | 'in_progress' | 'waiting' | 'done' | 'cancelled';
export type JobPriority = 'low' | 'normal' | 'high' | 'urgent';

export interface Job {
  id: Uuid;
  companyId: Uuid;
  type: string;
  title: string;
  status: JobStatus;
  priority: JobPriority;
  ownerUserId: Uuid | null;
  dueAt: IsoDateTime | null;
  customFields: Record<string, unknown>;
}

/** Standard API error envelope (RFC 9457 problem details). */
export interface ApiProblem {
  type: string;
  title: string;
  status: number;
  detail?: string;
  errors?: Record<string, string[]>;
}

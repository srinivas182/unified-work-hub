import { useQuery } from '@tanstack/react-query';
import { api, unwrap } from './api';

export type RoleLevel = 'group' | 'company' | 'guest';

export interface SystemRole {
  key: string;
  name: string;
  description: string;
  level: RoleLevel;
  permissions: string[];
  editable: false;
}

export interface CustomRole {
  id: string;
  key: 'custom';
  name: string;
  description: string | null;
  base: string;
  level: RoleLevel;
  company_id: string | null;
  permissions: string[];
  member_count: number;
  editable: true;
}

export interface PermissionInfo {
  key: string;
  label: string;
  scope: 'group' | 'company';
  sensitive: boolean;
  module: string;
  module_name: string;
}

export interface RolesResponse {
  data: { system: SystemRole[]; custom: CustomRole[] };
  permissions: PermissionInfo[];
  ceilings: Record<RoleLevel, string[]>;
}

/** A role as people pick it: a built-in key, or "custom" with an id. */
export interface RoleChoice {
  value: string; // "staff" or "custom:<id>"
  label: string;
  level: RoleLevel;
  companyId: string | null;
}

export function useRoles() {
  return useQuery({
    queryKey: ['roles'],
    queryFn: async () => unwrap(await api.GET('/roles')) as unknown as RolesResponse,
    staleTime: 30_000,
  });
}

/** Roles that can be given in a company (group-wide roles optional). */
export function roleChoices(
  roles: RolesResponse | undefined,
  companyId: string,
  options: { group?: boolean; guest?: boolean } = {},
): RoleChoice[] {
  if (!roles) return [];
  const allowed = (level: RoleLevel) =>
    level === 'company' ||
    (level === 'group' && options.group) ||
    (level === 'guest' && options.guest);
  const system = roles.data.system
    .filter((r) => r.key !== 'group_owner' && allowed(r.level))
    .map((r) => ({ value: r.key, label: r.name, level: r.level, companyId: null }));
  const custom = roles.data.custom
    .filter((r) => allowed(r.level) && (r.company_id === null || r.company_id === companyId))
    .map((r) => ({
      value: `custom:${r.id}`,
      label: `${r.name} (custom)`,
      level: r.level,
      companyId: r.company_id,
    }));
  return [...system, ...custom];
}

/** Splits a picked value into what the API expects. */
export function roleBody(value: string): { role: string; role_id?: string } {
  return value.startsWith('custom:')
    ? { role: 'custom', role_id: value.slice(7) }
    : { role: value };
}

export const levelLabel: Record<RoleLevel, string> = {
  group: 'Every company',
  company: 'One company',
  guest: 'Guest (free)',
};

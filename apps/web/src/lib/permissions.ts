import { useMe, type Me } from './api';

/**
 * Can the signed-in person do this? With a company, the answer for that
 * company; without one, "in at least one company" (for menus). Mirrors the
 * API's permission engine (ADR-0020) so screens can hide what people can't
 * use. The API still checks every call.
 */
export function can(me: Me | undefined, permission: string, companyId?: string): boolean {
  const p = me?.permissions;
  if (!p) return false;
  if (p.owner || p.group.includes(permission)) return true;
  if (companyId) return p.companies[companyId]?.includes(permission) ?? false;
  return Object.values(p.companies).some((list) => list.includes(permission));
}

/** Companies where the person holds a permission. */
export function companiesWhere(me: Me | undefined, permission: string): string[] {
  const companies = me?.workspace?.companies ?? [];
  return companies.filter((c) => can(me, permission, c.id)).map((c) => c.id);
}

export function useCan(permission: string, companyId?: string): boolean {
  const me = useMe();
  return can(me.data, permission, companyId);
}

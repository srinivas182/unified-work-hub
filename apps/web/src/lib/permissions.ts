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

/**
 * Companies the person works in (Sprint 53G): every company for the owner and
 * group-wide roles, otherwise the companies they're a member of. The workspace
 * lists all the group's companies (for sending work between them), so pages
 * that pick a company start from this instead.
 */
export function memberCompanies(me: Me | undefined): NonNullable<Me['workspace']>['companies'] {
  const all = me?.workspace?.companies ?? [];
  const p = me?.permissions;
  if (!p || p.owner || p.group.length > 0) return all;
  return all.filter((c) => c.id in p.companies);
}

/** Whether the person holds any permission starting with a module's prefix, e.g. `assets.`. */
export function holdsAny(me: Me | undefined, prefix: string, companyId?: string): boolean {
  const p = me?.permissions;
  if (!p) return true; // Unknown: don't hide by mistake; the API still checks.
  if (p.owner || p.group.some((k) => k.startsWith(prefix))) return true;
  const lists = companyId ? [p.companies[companyId] ?? []] : Object.values(p.companies);
  return lists.some((list) => list.some((k) => k.startsWith(prefix)));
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

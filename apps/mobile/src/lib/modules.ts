import type { ApiClient } from '@uwh/api-client';

/**
 * Optional modules switched off in every company the person works in
 * (Sprint 26C, ADR-0065). The menu hides those; the API blocks them anyway.
 */
export function offEverywhere(
  modulesOff: Record<string, string[]> | undefined,
  memberOf?: string[] | null,
): string[] {
  const all = modulesOff ?? {};
  // Only the companies the person works in count (Sprint 53G): another company
  // in the group taking bookings shouldn't put Bookings on a technician's phone.
  const lists = Object.entries(all)
    .filter(([id]) => !memberOf || memberOf.includes(id))
    .map(([, l]) => l);
  if (lists.length === 0) return [];
  return lists[0]!.filter((key) => lists.every((l) => l.includes(key)));
}

export async function modulesOff(api: ApiClient): Promise<string[]> {
  const { data } = await api.GET('/me' as never).catch(() => ({ data: undefined }));
  const me = (data as unknown as { data?: MeModules } | undefined)?.data;
  return offEverywhere(me?.modules_off, memberCompanyIds(me));
}

interface MeModules {
  modules_off?: Record<string, string[]>;
  permissions?: { owner: boolean; group: string[]; companies: Record<string, string[]> };
}

/** Companies the person works in; null means every company (owner and group-wide roles). */
export function memberCompanyIds(me: MeModules | undefined): string[] | null {
  const p = me?.permissions;
  if (!p || p.owner || p.group.length > 0) return null;
  return Object.keys(p.companies);
}

/**
 * What the More menu may show (Sprint 53G): modules on somewhere the person
 * works, and permissions they hold anywhere (null: the owner, everything).
 */
export async function menuAccess(
  api: ApiClient,
): Promise<{ off: string[]; perms: string[] | null }> {
  const { data } = await api.GET('/me' as never).catch(() => ({ data: undefined }));
  const me = (data as unknown as { data?: MeModules } | undefined)?.data;
  const p = me?.permissions;
  const perms =
    !p || p.owner ? null : [...new Set([...p.group, ...Object.values(p.companies).flat()])];
  return { off: offEverywhere(me?.modules_off, memberCompanyIds(me)), perms };
}

import type { ApiClient } from '@uwh/api-client';

/**
 * Optional modules switched off in every company the person works in
 * (Sprint 26C, ADR-0065). The menu hides those; the API blocks them anyway.
 */
export function offEverywhere(modulesOff: Record<string, string[]> | undefined): string[] {
  const lists = Object.values(modulesOff ?? {});
  if (lists.length === 0) return [];
  return lists[0]!.filter((key) => lists.every((l) => l.includes(key)));
}

export async function modulesOff(api: ApiClient): Promise<string[]> {
  const { data } = await api.GET('/me' as never).catch(() => ({ data: undefined }));
  return offEverywhere(
    (data as unknown as { data?: { modules_off?: Record<string, string[]> } } | undefined)?.data
      ?.modules_off,
  );
}

import type { ApiClient } from '@uwh/api-client';
import type { ThemeChoice } from '@/lib/theme';

/** The person's light/dark choice, saved with their account so it follows them between phone and web. */
export async function themeChoice(api: ApiClient): Promise<ThemeChoice> {
  const result = await api.GET('/me/preferences').catch(() => null);
  const theme = (result?.data as { data?: { theme?: string } } | undefined)?.data?.theme;
  return theme === 'light' || theme === 'dark' ? theme : 'system';
}

export async function saveThemeChoice(api: ApiClient, theme: ThemeChoice): Promise<boolean> {
  const result = await api.PUT('/me/preferences', { body: { theme } as never }).catch(() => null);
  return result?.response.ok ?? false;
}

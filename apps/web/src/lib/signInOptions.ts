import { useQuery } from '@tanstack/react-query';
import { api, unwrap } from './api';

export type Provider = 'google' | 'microsoft';

/** The sign-in ways this workspace has switched on (Google, Microsoft, passkeys). */
export function useSignInOptions() {
  return useQuery({
    queryKey: ['auth-options'],
    queryFn: async () =>
      (
        unwrap(await api.GET('/auth/options')) as unknown as {
          data: { providers: Provider[]; passkeys: boolean; sso?: string | null };
        }
      ).data,
    retry: false,
    staleTime: 300_000,
  });
}

export const providerNames: Record<Provider, string> = { google: 'Google', microsoft: 'Microsoft' };

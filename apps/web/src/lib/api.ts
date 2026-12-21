import { createApiClient } from '@uwh/api-client';
import { useQuery } from '@tanstack/react-query';

/**
 * Single API client for the web app. The web app uses same-origin cookie
 * sessions (Sanctum SPA auth), so no bearer token is attached.
 */
export const api = createApiClient({
  baseUrl: `${import.meta.env.VITE_API_URL ?? ''}/api/v1`,
});

/** API health, used by the status indicator. Never throws into the UI. */
export function useApiHealth() {
  return useQuery({
    queryKey: ['health'],
    queryFn: async () => {
      const { data, error } = await api.GET('/health');
      if (error || !data) throw new Error('API unavailable');
      return data;
    },
    retry: false,
    refetchInterval: 60_000,
  });
}
